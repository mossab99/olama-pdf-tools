<?php
declare(strict_types=1);

namespace Olama\PdfTools\Application;

use Exception;
use Olama\PdfTools\Academic\AcademicProviderInterface;
use Olama\PdfTools\Academic\OlamaAcademicProvider;
use Olama\PdfTools\Domain\BookMapping;
use Olama\PdfTools\Domain\BookMappingType;
use Olama\PdfTools\Domain\BookMappingValidator;
use Olama\PdfTools\Domain\BookProject;
use Olama\PdfTools\Domain\BookProjectStatus;
use Olama\PdfTools\Domain\FilenameTemplate;
use Olama\PdfTools\Domain\Job;
use Olama\PdfTools\Domain\JobStage;
use Olama\PdfTools\Domain\JobStatus;
use Olama\PdfTools\Domain\OutputFilenameGenerator;
use Olama\PdfTools\Infrastructure\BookMappingRepository;
use Olama\PdfTools\Infrastructure\BookProjectRepository;
use Olama\PdfTools\Infrastructure\BookStorage;
use Olama\PdfTools\Infrastructure\JobRepository;
use Olama\PdfTools\Infrastructure\TemporaryStorage;
use Olama\PdfTools\Infrastructure\Queue\JobDispatcher;
use Olama\PdfTools\Support\Settings;

class BookProjectService {
    public function __construct(
        private ?BookProjectRepository $projects=null, private ?BookMappingRepository $mappings=null,
        private ?AcademicProviderInterface $academic=null, private ?BookStorage $storage=null,
        private ?JobRepository $jobs=null, private ?JobDispatcher $dispatcher=null
    ){$this->projects=$projects?:new BookProjectRepository();$this->mappings=$mappings?:new BookMappingRepository();$this->academic=$academic?:new OlamaAcademicProvider();$this->storage=$storage?:new BookStorage();$this->jobs=$jobs?:new JobRepository();$this->dispatcher=$dispatcher?:new JobDispatcher();}

    public function academic():AcademicProviderInterface{return $this->academic;}
    public function requireOwned(string $uuid,int $userId,bool $admin=false):BookProject{$project=$this->projects->getByUuid($uuid);if(!$project||BookProjectStatus::DELETED===$project->status)throw new Exception(__('Book project was not found.','olama-pdf-tools'),404);if(!$admin&&$project->userId!==$userId)throw new Exception(__('You do not have access to this book project.','olama-pdf-tools'),403);return $project;}

    public function createFromUpload(array $file,int $userId,array $input=[]):BookProject{
        if(!(bool)Settings::get('enable_split_books'))throw new Exception(__('Split Books is disabled by an administrator.','olama-pdf-tools'),403);
        $upload=(new UploadService())->processUpload($file,$userId);$uploadJob=$this->jobs->getByUuid($upload['job_uuid']);if(!$uploadJob)throw new Exception(__('Uploaded book metadata was not found.','olama-pdf-tools'),500);
        if($uploadJob->isEncrypted){$this->discardUpload($uploadJob);throw new Exception(__('Encrypted books must be decrypted before creating a book project.','olama-pdf-tools'),422);}
        $uuid=wp_generate_uuid4();$project=new BookProject();$project->projectUuid=$uuid;$project->userId=$userId;$project->title=sanitize_text_field((string)($input['title']??pathinfo($uploadJob->sourceFilename,PATHINFO_FILENAME)));$project->sourceFilename=$uploadJob->sourceFilename;$project->sourceSize=$uploadJob->sourceSize;$project->sourceHash=$uploadJob->sourceHash;$project->sourcePageCount=$uploadJob->pageCount;$project->sourceIsEncrypted=$uploadJob->isEncrypted;$project->sourceAvailable=true;$project->editionLabel=sanitize_text_field((string)($input['edition_label']??''));$project->printedPageOffset=(int)Settings::get('book_default_offset');$project->filenameTemplate=(string)Settings::get('book_filename_template');$project->organizeByUnit=(bool)Settings::get('book_organize_by_unit');$project->sourceExpiresAt=gmdate('Y-m-d H:i:s',time()+((int)Settings::get('book_draft_source_retention')*DAY_IN_SECONDS));
        try{$this->storage->moveFromUpload($uploadJob->jobUuid,$uuid);if(!$this->projects->insert($project))throw new Exception(__('Failed to save the book project.','olama-pdf-tools'),500);}
        catch(\Throwable $e){$this->storage->deleteProject($uuid);$this->discardUpload($uploadJob);throw $e;}
        $this->discardUpload($uploadJob,__('Upload adopted by a persistent book project.','olama-pdf-tools'));
        return $project;
    }

    public function replaceSource(BookProject $project,array $file,int $userId,int $expectedVersion):array{
        if(BookProjectStatus::isActive($project->status))throw new Exception(__('The source cannot be replaced while processing is active.','olama-pdf-tools'),409);
        if($expectedVersion!==$project->version)throw new Exception(__('The project changed in another browser tab. Reload it before replacing the source.','olama-pdf-tools'),409);
        $upload=(new UploadService())->processUpload($file,$userId);$uploadJob=$this->jobs->getByUuid($upload['job_uuid']);if(!$uploadJob)throw new Exception(__('Uploaded replacement metadata was not found.','olama-pdf-tools'),500);
        if($uploadJob->isEncrypted){$this->discardUpload($uploadJob);throw new Exception(__('Encrypted books must be decrypted before replacing a project source.','olama-pdf-tools'),422);}
        $changed=$project->sourceHash!==$uploadJob->sourceHash;$pageChanged=$project->sourcePageCount!==$uploadJob->pageCount;$oldVersion=$project->version;
        $backup=$this->storage->backupSource($project->projectUuid);try{$this->storage->moveFromUpload($uploadJob->jobUuid,$project->projectUuid);$project->sourceFilename=$uploadJob->sourceFilename;$project->sourceSize=$uploadJob->sourceSize;$project->sourceHash=$uploadJob->sourceHash;$project->sourcePageCount=$uploadJob->pageCount;$project->sourceIsEncrypted=$uploadJob->isEncrypted;$project->sourceAvailable=true;$project->mappingsRequireReview=$changed;$project->sourceExpiresAt=gmdate('Y-m-d H:i:s',time()+((int)Settings::get('book_draft_source_retention')*DAY_IN_SECONDS));if($changed)$project->status=BookProjectStatus::MAPPING;if(!$this->projects->update($project,$oldVersion,true))throw new Exception(__('The project changed in another browser tab. Reload it before replacing the source.','olama-pdf-tools'),409);$this->storage->deleteBackup($backup);}catch(\Throwable $e){$this->storage->restoreSource($project->projectUuid,$backup);$this->discardUpload($uploadJob);throw $e;}
        $this->discardUpload($uploadJob,__('Replacement upload adopted by the book project.','olama-pdf-tools'));
        return ['project'=>$project,'changed'=>$changed,'page_count_changed'=>$pageChanged];
    }

    public function save(BookProject $project,array $input,int $expectedVersion,bool $validate=false):array{
        if(BookProjectStatus::isActive($project->status))throw new Exception(__('Queued or processing projects cannot be edited.','olama-pdf-tools'),409);
        $year=(int)($input['academic_year_id']??0);$semester=(int)($input['semester_id']??0);$grade=(int)($input['grade_id']??0);$subject=(int)($input['subject_id']??0);
        $context=$this->academic->validateContext($year,$semester,$grade,$subject);$tree=$this->academic->curriculum($year,$semester,$grade,$subject);$lookup=[];foreach($tree['units'] as $u)foreach($u['lessons'] as $lesson)$lookup[(int)$lesson['id']]=[$u,$lesson];
        $rows=[];$customCount=0;$sequence=0;$seenLessons=[];$generator=new OutputFilenameGenerator();$rawRows=is_array($input['mappings']??null)?$input['mappings']:[];
        if(count($rawRows)>(int)Settings::get('book_max_lessons')+(int)Settings::get('book_max_custom_rows'))throw new Exception(__('The mapping exceeds the project row limit.','olama-pdf-tools'),422);
        foreach($rawRows as $raw){$type=sanitize_key((string)($raw['row_type']??BookMappingType::LESSON));if(!in_array($type,BookMappingType::all(),true))throw new Exception(__('A mapping row has an invalid type.','olama-pdf-tools'),422);$row=new BookMapping();$row->mappingUuid=!empty($raw['mapping_uuid'])&&preg_match('/^[0-9a-f-]{36}$/i',(string)$raw['mapping_uuid'])?(string)$raw['mapping_uuid']:wp_generate_uuid4();$row->globalSequence=++$sequence;$row->rowType=$type;$row->isExcluded=!empty($raw['is_excluded']);$row->includeInOutput=!$row->isExcluded&&(!isset($raw['include_in_output'])||!empty($raw['include_in_output']));$row->exclusionReason=sanitize_text_field((string)($raw['exclusion_reason']??''));$row->startPage=$this->nullableInt($raw['start_page']??null);$row->endPage=$this->nullableInt($raw['end_page']??null);$row->pageCount=$row->startPage&&$row->endPage?max(0,$row->endPage-$row->startPage+1):0;
            if(BookMappingType::LESSON===$type){$lessonId=(int)($raw['lesson_id']??0);if(!isset($lookup[$lessonId]))throw new Exception(__('A selected lesson is outside the current curriculum.','olama-pdf-tools'),422);if(isset($seenLessons[$lessonId]))throw new Exception(__('A lesson may only appear once in a book mapping.','olama-pdf-tools'),422);$seenLessons[$lessonId]=true;[$unit,$lesson]=$lookup[$lessonId];$row->unitId=(int)$unit['id'];$row->unitName=(string)$unit['name'];$row->unitSequence=(string)$unit['sequence'];$row->lessonId=$lessonId;$row->lessonName=(string)$lesson['name'];$row->lessonSequence=(string)$lesson['sequence'];}
            else{if(!(bool)Settings::get('book_allow_custom_rows'))throw new Exception(__('Custom book rows are disabled.','olama-pdf-tools'),403);if(++$customCount>(int)Settings::get('book_max_custom_rows'))throw new Exception(__('The custom row limit was exceeded.','olama-pdf-tools'),422);$row->unitId=(int)($raw['unit_id']??0);$unit=null;foreach($tree['units'] as $u)if((int)$u['id']===$row->unitId)$unit=$u;if($row->unitId&&!$unit)throw new Exception(__('A custom row references an invalid unit.','olama-pdf-tools'),422);$row->unitName=$unit?(string)$unit['name']:__('General','olama-pdf-tools');$row->unitSequence=$unit?(string)$unit['sequence']:'0';$row->lessonName=sanitize_text_field((string)($raw['lesson_name']??__('Custom content','olama-pdf-tools')));}
            $rows[]=$row;
        }
        if(count($seenLessons)>(int)Settings::get('book_max_lessons'))throw new Exception(__('The lesson limit for a book project was exceeded.','olama-pdf-tools'),422);
        if((bool)Settings::get('book_require_all_lessons')&&count($seenLessons)!==count($lookup))throw new Exception(__('Every curriculum lesson must be mapped or explicitly excluded.','olama-pdf-tools'),422);
        $project->watermarkConfig=is_array($input['watermark']??null)?(array)$input['watermark']:$project->watermarkConfig;
        $project->title=sanitize_text_field((string)($input['title']??$project->title));$project->editionLabel=sanitize_text_field((string)($input['edition_label']??$project->editionLabel));$project->academicYearId=$year;$project->academicYearName=$context['academic_year']['name'];$project->semesterId=$semester;$project->semesterName=$context['semester']['name'];$project->gradeId=$grade;$project->gradeName=$context['grade']['name'];$project->subjectId=$subject;$project->subjectName=$context['subject']['name'];$project->printedPageOffset=max(-100000,min(100000,(int)($input['printed_page_offset']??0)));$project->filenameTemplate=FilenameTemplate::validate((string)($input['filename_template']??Settings::get('book_filename_template')));$project->organizeByUnit=isset($input['organize_by_unit'])?(bool)$input['organize_by_unit']:(bool)Settings::get('book_organize_by_unit');
        $outputNumber=0;foreach($rows as $row){$row->printedStartPage=null===$row->startPage?null:$row->startPage-$project->printedPageOffset;$row->printedEndPage=null===$row->endPage?null:$row->endPage-$project->printedPageOffset;if(!$row->includeInOutput)continue;$row->outputFilename=$generator->generate($project->filenameTemplate,['number'=>str_pad((string)(++$outputNumber),3,'0',STR_PAD_LEFT),'academic_year'=>$project->academicYearName,'semester'=>$project->semesterName,'grade'=>$project->gradeName,'subject'=>$project->subjectName,'unit_number'=>$row->unitSequence,'unit_name'=>$row->unitName,'lesson_number'=>$row->lessonSequence,'lesson_name'=>$row->lessonName,'row_type'=>$row->rowType]);}
        if($outputNumber>(int)Settings::get('max_output_files'))throw new Exception(__('The mapping exceeds the administrator output-file limit.','olama-pdf-tools'),422);$result=(new BookMappingValidator())->validate($rows,$project->sourcePageCount,(bool)Settings::get('book_allow_overlap'),(bool)Settings::get('book_allow_duplicates'),(bool)Settings::get('book_require_all_lessons'));
        $project->mappingCount=count($rows);$project->mappedLessonCount=count(array_filter($rows,fn($r)=>BookMappingType::LESSON===$r->rowType&&$r->includeInOutput&&$r->startPage&&$r->endPage));$project->excludedLessonCount=count(array_filter($rows,fn($r)=>$r->isExcluded));$project->warningCount=count($result['warnings']);$project->mappingsRequireReview=false;$project->status=$validate&&$result['valid']?BookProjectStatus::READY:($rows?BookProjectStatus::MAPPING:BookProjectStatus::DRAFT);
        global $wpdb;$wpdb->query('START TRANSACTION');if(!$this->mappings->replaceProjectMappings((int)$project->id,$rows,false)||!$this->projects->update($project,$expectedVersion,true)){$wpdb->query('ROLLBACK');throw new Exception(__('The project changed in another browser tab. Reload before saving.','olama-pdf-tools'),409);}$wpdb->query('COMMIT');return['project'=>$project,'mappings'=>$rows,'validation'=>$result];
    }

    public function queue(BookProject $project):Job{
        $rows=$this->mappings->forProject((int)$project->id);if(count(array_filter($rows,fn($r)=>$r->includeInOutput&&!$r->isExcluded))>(int)Settings::get('max_output_files'))throw new Exception(__('The mapping exceeds the administrator output-file limit.','olama-pdf-tools'),422);$validation=(new BookMappingValidator())->validate($rows,$project->sourcePageCount,(bool)Settings::get('book_allow_overlap'),(bool)Settings::get('book_allow_duplicates'),(bool)Settings::get('book_require_all_lessons'));if(!$validation['valid'])throw new Exception(__('Book mapping is incomplete or invalid.','olama-pdf-tools'),422);if(!$project->sourceAvailable||!is_file($this->storage->sourcePath($project->projectUuid)))throw new Exception(__('The project source book is missing or expired.','olama-pdf-tools'),410);if(hash_file('sha256',$this->storage->sourcePath($project->projectUuid))!==$project->sourceHash)throw new Exception(__('The stored source book no longer matches the project.','olama-pdf-tools'),409);
        if(!in_array($project->status,[BookProjectStatus::READY,BookProjectStatus::FAILED,BookProjectStatus::COMPLETED,BookProjectStatus::COMPLETED_WARNINGS],true))throw new Exception(__('This project is not ready to queue.','olama-pdf-tools'),409);
        $job=new Job();$job->jobUuid=wp_generate_uuid4();$job->userId=$project->userId;$job->sourceFilename=$project->sourceFilename;$job->sourceSize=$project->sourceSize;$job->sourceHash=$project->sourceHash;$job->pageCount=$project->sourcePageCount;$job->isEncrypted=false;$job->operation='split_book';
        (new TemporaryStorage())->initializeJobDirectory($job->jobUuid);
        $watermark=(new WatermarkSnapshotService())->create($project->watermarkConfig,$job->jobUuid);
        $job->operationConfig=['project_uuid'=>$project->projectUuid,'project_version'=>$project->version,'source_hash'=>$project->sourceHash,'mapping_snapshot'=>array_map(fn($r)=>$r->toArray(),$rows),'watermark_snapshot'=>$watermark];$job->status=JobStatus::QUEUED;$job->stage=JobStage::NONE;$job->progressMessage=__('Book split queued.','olama-pdf-tools');$job->queuedAt=current_time('mysql',true);$job->maxAttempts=(int)Settings::get('max_retries');$save=$this->jobs->saveQueuedWithinLimit($job,(int)Settings::get('max_active_jobs_per_user'));if('saved'!==$save)throw new Exception('limit'===$save?__('Active job limit reached.','olama-pdf-tools'):__('Failed to create the book processing job.','olama-pdf-tools'),409);
        $from=$project->status;if(!BookProjectStatus::canTransition($from,BookProjectStatus::QUEUED)||!$this->projects->updateStatus($project,$from,BookProjectStatus::QUEUED,['latest_job_uuid'=>$job->jobUuid,'queued_at'=>current_time('mysql',true)])){$job->status=JobStatus::FAILED;$job->errorCode='project_queue_conflict';$job->errorMessage=__('The project changed before it could be queued.','olama-pdf-tools');$job->expiresAt=current_time('mysql',true);$this->jobs->save($job);(new TemporaryStorage())->deleteJobDirectory($job->jobUuid);throw new Exception($job->errorMessage,409);}
        try{$id=$this->dispatcher->dispatch($job);$job->schedulerActionId=$id;$this->jobs->updateSchedulerActionId((int)$job->id,$id);}catch(\Throwable $e){$project->status=$from;$this->projects->update($project);$job->status=JobStatus::FAILED;$job->errorCode='queue_dispatch_failed';$this->jobs->save($job);throw $e;}return $job;
    }

    public function duplicate(BookProject $source,int $userId,bool $copySource=false):BookProject{$copy=new BookProject($source->toArray());$copy->id=null;$copy->projectUuid=wp_generate_uuid4();$copy->userId=$userId;$copy->title=sprintf(__('%s (Copy)','olama-pdf-tools'),$source->title);$copy->status=BookProjectStatus::DRAFT;$copy->version=1;$copy->latestJobUuid=null;$copy->queuedAt=$copy->completedAt=$copy->archivedAt=$copy->deletedAt=null;$copy->sourceAvailable=false;$copy->mappingsRequireReview=true;try{if($copySource&&$source->sourceAvailable&&is_file($this->storage->sourcePath($source->projectUuid))){$to=$this->storage->initialize($copy->projectUuid)['source'].DIRECTORY_SEPARATOR.'source.pdf';if(!copy($this->storage->sourcePath($source->projectUuid),$to))throw new Exception(__('Failed to copy the source book.','olama-pdf-tools'),500);$copy->sourceAvailable=true;$copy->mappingsRequireReview=false;}$copy->sourceExpiresAt=$copy->sourceAvailable?gmdate('Y-m-d H:i:s',time()+((int)Settings::get('book_draft_source_retention')*DAY_IN_SECONDS)):null;if(!$this->projects->insert($copy))throw new Exception(__('Failed to duplicate the project.','olama-pdf-tools'),500);$rows=$this->mappings->forProject((int)$source->id);foreach($rows as $r){$r->id=null;$r->mappingUuid=wp_generate_uuid4();}if(!$this->mappings->replaceProjectMappings((int)$copy->id,$rows))throw new Exception(__('Failed to duplicate project mappings.','olama-pdf-tools'),500);return $copy;}catch(\Throwable $e){$this->storage->deleteProject($copy->projectUuid);if($copy->id){global $wpdb;$wpdb->delete($this->mappings->table(),['project_id'=>$copy->id]);$wpdb->delete($this->projects->table(),['id'=>$copy->id]);}throw $e;}}
    private function discardUpload(Job $job,string $message=''):void{$job->status=JobStatus::DELETED;$job->deletedAt=current_time('mysql',true);$job->expiresAt=null;if($message)$job->progressMessage=$message;$this->jobs->save($job);(new TemporaryStorage())->deleteJobDirectory($job->jobUuid);}
    private function nullableInt($value):?int{return ''===$value||null===$value?null:(int)$value;}
}
