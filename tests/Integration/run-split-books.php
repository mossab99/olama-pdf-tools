<?php
declare(strict_types=1);

/**
 * Read-only academic + disposable project/queue/QPDF/ZIP integration check.
 * Run with the same PHP binary and php.ini used by the WordPress site.
 */
$wpLoad = dirname( __DIR__, 5 ) . DIRECTORY_SEPARATOR . 'wp-load.php';
if ( ! is_file( $wpLoad ) ) { fwrite( STDERR, "wp-load.php was not found.\n" ); exit( 2 ); }
require $wpLoad;

use Olama\PdfTools\Academic\OlamaAcademicProvider;
use Olama\PdfTools\Application\BookProjectService;
use Olama\PdfTools\Domain\BookMapping;
use Olama\PdfTools\Domain\BookProject;
use Olama\PdfTools\Domain\BookProjectStatus;
use Olama\PdfTools\Domain\FilenameTemplate;
use Olama\PdfTools\Domain\OutputFilenameGenerator;
use Olama\PdfTools\Infrastructure\BookMappingRepository;
use Olama\PdfTools\Infrastructure\BookProjectRepository;
use Olama\PdfTools\Infrastructure\BookStorage;
use Olama\PdfTools\Infrastructure\JobRepository;
use Olama\PdfTools\Infrastructure\TemporaryStorage;
use Olama\PdfTools\Infrastructure\Queue\JobDispatcher;
use Olama\PdfTools\Infrastructure\Queue\SplitBookWorker;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfCapabilities;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfCommandBuilder;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfRunner;

$projects = new BookProjectRepository();
$mappings = new BookMappingRepository();
$jobs = new JobRepository();
$books = new BookStorage();
$temp = new TemporaryStorage();
$project = null;
$job = null;
$report = [];
$failure = null;

try {
    $academic = new OlamaAcademicProvider();
    if ( ! $academic->isAvailable() ) throw new RuntimeException( 'Academic provider unavailable.' );
    $selected = null;
    foreach ( $academic->years() as $year ) foreach ( $academic->semesters( (int) $year['id'] ) as $semester ) foreach ( $academic->grades() as $grade ) foreach ( $academic->subjects( (int) $grade['id'] ) as $subject ) {
        $tree = $academic->curriculum( (int)$year['id'], (int)$semester['id'], (int)$grade['id'], (int)$subject['id'] );
        $lessons = [];
        foreach ( $tree['units'] as $unit ) foreach ( $unit['lessons'] as $lesson ) $lessons[] = [ $unit, $lesson ];
        if ( $lessons ) { $selected = [ $tree['context'], $lessons ]; break 4; }
    }
    if ( ! $selected ) throw new RuntimeException( 'No readable curriculum with lessons was found.' );
    [ $context, $lessonRows ] = $selected;
    $lessonRows = array_slice( $lessonRows, 0, 50 );
    $pageCount = count( $lessonRows );

    $project = new BookProject();
    $project->projectUuid = wp_generate_uuid4();
    $project->userId = 1;
    $project->title = 'Split Books runtime verification';
    $project->status = BookProjectStatus::READY;
    $project->academicYearId = (int)$context['academic_year']['id']; $project->academicYearName = (string)$context['academic_year']['name'];
    $project->semesterId = (int)$context['semester']['id']; $project->semesterName = (string)$context['semester']['name'];
    $project->gradeId = (int)$context['grade']['id']; $project->gradeName = (string)$context['grade']['name'];
    $project->subjectId = (int)$context['subject']['id']; $project->subjectName = (string)$context['subject']['name'];
    $project->sourceFilename = 'runtime-book.pdf'; $project->sourcePageCount = $pageCount; $project->sourceAvailable = true;
    $project->filenameTemplate = FilenameTemplate::DEFAULT_TEMPLATE; $project->organizeByUnit = true;
    $project->mappingCount = $pageCount; $project->mappedLessonCount = $pageCount;
    $project->sourceExpiresAt = gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS );
    $project->watermarkConfig=['choice'=>'custom','config'=>['watermark_type'=>'text','application_mode'=>'overlay','page_scope'=>'first_page_only','text_content'=>'أكاديمية علماء المستقبل','text_font_size'=>28,'text_color'=>'#777777','text_opacity'=>18,'text_rotation'=>-25,'text_position'=>'center','text_margin_x'=>20,'text_margin_y'=>20,'image_scale'=>20,'image_opacity'=>15,'image_position'=>'center','image_margin_x'=>20,'image_margin_y'=>20]];

    $source = $books->initialize( $project->projectUuid )['source'] . DIRECTORY_SEPARATOR . 'source.pdf';
    $single = $source . '.single';
    file_put_contents( $single, QpdfCapabilities::getMinimalPdfContent() );
    $result = QpdfRunner::run( ( new QpdfCommandBuilder() )->extractPages( $single, array_fill( 0, $pageCount, 1 ), $source ) );
    @unlink( $single );
    if ( ! $result->isSuccess() || ! is_file( $source ) ) throw new RuntimeException( 'Could not generate the disposable source PDF.' );
    $project->sourceSize = (int)filesize( $source ); $project->sourceHash = (string)hash_file( 'sha256', $source );
    if ( ! $projects->insert( $project ) ) throw new RuntimeException( 'Project insert failed.' );

    $generator = new OutputFilenameGenerator(); $rows = [];
    foreach ( $lessonRows as $index => [ $unit, $lesson ] ) {
        $row = new BookMapping(); $row->mappingUuid = wp_generate_uuid4(); $row->unitId = (int)$unit['id']; $row->unitName = (string)$unit['name']; $row->unitSequence = (string)$unit['sequence']; $row->lessonId = (int)$lesson['id']; $row->lessonName = (string)$lesson['name']; $row->lessonSequence = (string)$lesson['sequence']; $row->globalSequence = $index + 1; $row->startPage = $row->endPage = $index + 1; $row->printedStartPage = $row->printedEndPage = $index + 1; $row->pageCount = 1;
        $row->outputFilename = $generator->generate( $project->filenameTemplate, [ 'number'=>str_pad((string)($index+1),3,'0',STR_PAD_LEFT),'grade'=>$project->gradeName,'subject'=>$project->subjectName,'unit_name'=>$row->unitName,'lesson_name'=>$row->lessonName ] );
        $rows[] = $row;
    }
    if ( ! $mappings->replaceProjectMappings( (int)$project->id, $rows ) ) throw new RuntimeException( 'Mapping persistence failed.' );

    $job = ( new BookProjectService() )->queue( $project );
    ( new SplitBookWorker() )->execute( $job->jobUuid );
    $job = $jobs->getByUuid( $job->jobUuid ); $project = $projects->getByUuid( $project->projectUuid );
    if ( ! $job || 'completed' !== $job->status ) throw new RuntimeException( 'Worker did not complete: ' . ( $job->errorCode ?? 'unknown' ) );
    $base = $temp->getJobDirectory( $job->jobUuid );
    $zipPath = $base . DIRECTORY_SEPARATOR . 'package' . DIRECTORY_SEPARATOR . 'book-lessons.zip';
    $csvPath = $base . DIRECTORY_SEPARATOR . 'output' . DIRECTORY_SEPARATOR . 'manifest.csv';
    $jsonPath = $base . DIRECTORY_SEPARATOR . 'output' . DIRECTORY_SEPARATOR . 'manifest.json';
    $zip = new ZipArchive(); if ( true !== $zip->open( $zipPath ) ) throw new RuntimeException( 'ZIP reopen failed.' ); $zipEntries = $zip->numFiles; $zip->close();
    if ( ! is_file($csvPath) || ! is_file($jsonPath) || $zipEntries !== $pageCount + 2 ) throw new RuntimeException( 'Manifest or ZIP entry verification failed.' );
    $json = json_decode( (string)file_get_contents($jsonPath), true );
    if ( count($json['rows'] ?? []) !== $pageCount ) throw new RuntimeException( 'JSON manifest row count mismatch.' );
    if(empty($json['watermark']['applied'])||'first_page_only'!==($json['watermark']['page_scope']??''))throw new RuntimeException('Watermark manifest snapshot mismatch.');
    $report = [ 'academic_context'=>$context, 'lessons'=>$pageCount, 'project_status'=>$project->status, 'job_status'=>$job->status, 'outputs'=>$job->outputCount, 'zip_entries'=>$zipEntries, 'csv_utf8_bom'=>str_starts_with((string)file_get_contents($csvPath),"\xEF\xBB\xBF"), 'json_unicode'=>JSON_ERROR_NONE===json_last_error(), 'qpdf_version'=>QpdfCapabilities::get()['version'], 'browser_independent'=>true ];
} catch ( Throwable $e ) { $failure = $e; }
finally {
    global $wpdb;
    if ( $job ) { ( new JobDispatcher() )->cancel( $job ); $temp->deleteJobDirectory( $job->jobUuid ); $wpdb->delete( $jobs->getTableName(), [ 'job_uuid'=>$job->jobUuid ] ); }
    if ( $project ) { $books->deleteProject( $project->projectUuid ); if ( $project->id ) { $wpdb->delete( $mappings->table(), [ 'project_id'=>$project->id ] ); $wpdb->delete( $projects->table(), [ 'id'=>$project->id ] ); } }
}

if ( $failure ) { fwrite( STDERR, $failure->getMessage() . PHP_EOL ); exit( 1 ); }
echo json_encode( $report, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ) . PHP_EOL;
