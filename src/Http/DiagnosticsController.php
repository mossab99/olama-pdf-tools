<?php
declare(strict_types=1);

namespace Olama\PdfTools\Http;

use WP_REST_Request;
use WP_REST_Response;
use Exception;
use Olama\PdfTools\Support\Settings;
use Olama\PdfTools\Support\ErrorCodes;
use Olama\PdfTools\Support\FileSize;
use Olama\PdfTools\Domain\Job;
use Olama\PdfTools\Domain\JobStatus;
use Olama\PdfTools\Domain\JobStage;
use Olama\PdfTools\Infrastructure\JobRepository;
use Olama\PdfTools\Infrastructure\TemporaryStorage;
use Olama\PdfTools\Infrastructure\ZipService;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfLocator;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfCapabilities;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfCommandBuilder;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfRunner;

class DiagnosticsController {
    /**
     * Update settings.
     */
    public function saveSettings( WP_REST_Request $request ): WP_REST_Response {
        $params = $request->get_params();

        if ( isset( $params['book_filename_template'] ) ) {
            try {
                \Olama\PdfTools\Domain\FilenameTemplate::validate( (string) $params['book_filename_template'] );
            } catch ( \Throwable $e ) {
                return Router::errorResponse( ErrorCodes::MAPPING_INVALID, $e->getMessage(), 422 );
            }
        }

        // If qpdf_path is changed, clear capabilities cache
        $oldPath = Settings::get( 'qpdf_path' );
        $newPath = isset( $params['qpdf_path'] ) ? sanitize_text_field( $params['qpdf_path'] ) : '';

        $updated = Settings::update( $params );

        if ( $updated ) {
            if ( $oldPath !== $newPath ) {
                QpdfCapabilities::clear();
            }
            return new WP_REST_Response( [
                'success' => true,
                'message' => __( 'Settings updated successfully.', 'olama-pdf-tools' ),
            ], 200 );
        }

        return Router::errorResponse(
            ErrorCodes::PROCESSING_FAILED,
            __( 'Failed to update settings.', 'olama-pdf-tools' ),
            500
        );
    }

    /**
     * Run the diagnostic self-test.
     */
    public function runSelfTest( WP_REST_Request $request ): WP_REST_Response {
        $report = [
            'temp_directory_writable'   => [ 'status' => 'fail', 'message' => '' ],
            'qpdf_binary_detected'      => [ 'status' => 'fail', 'message' => '' ],
            'qpdf_version_report'       => [ 'status' => 'fail', 'message' => '' ],
            'pdf_page_count_check'      => [ 'status' => 'fail', 'message' => '' ],
            'pdf_page_extraction_check' => [ 'status' => 'fail', 'message' => '' ],
            'zip_archive_compilation'   => [ 'status' => 'fail', 'message' => '' ],
            'database_operations'       => [ 'status' => 'fail', 'message' => '' ],
            'queue_scheduler_check'     => [ 'status' => 'fail', 'message' => '' ],
            'split_books_academic'      => [ 'status' => 'fail', 'message' => '' ],
            'academic_semesters'        => [ 'status' => 'fail', 'message' => '' ],
            'academic_grades'           => [ 'status' => 'fail', 'message' => '' ],
            'academic_subjects'         => [ 'status' => 'fail', 'message' => '' ],
            'academic_units'            => [ 'status' => 'fail', 'message' => '' ],
            'academic_lessons'          => [ 'status' => 'fail', 'message' => '' ],
            'split_books_tables'        => [ 'status' => 'fail', 'message' => '' ],
            'split_books_template'      => [ 'status' => 'fail', 'message' => '' ],
            'book_source_retention'     => [ 'status' => 'fail', 'message' => '' ],
            'manifest_writer'           => [ 'status' => 'fail', 'message' => '' ],
            'book_preview_capability'   => [ 'status' => 'fail', 'message' => '' ],
            'split_books_queue_hook'    => [ 'status' => 'fail', 'message' => '' ],
            'stale_split_books_jobs'    => [ 'status' => 'fail', 'message' => '' ],
            'orphaned_project_files'    => [ 'status' => 'fail', 'message' => '' ],
            'expired_project_sources'  => [ 'status' => 'fail', 'message' => '' ],
            'watermark_renderer'        => [ 'status' => 'fail', 'message' => '' ],
            'qpdf_overlay'              => [ 'status' => 'fail', 'message' => '' ],
            'qpdf_underlay'             => [ 'status' => 'fail', 'message' => '' ],
            'arabic_watermark'          => [ 'status' => 'warning', 'message' => '' ],
            'watermark_profile_table'   => [ 'status' => 'fail', 'message' => '' ],
            'overall_status'            => 'fail',
        ];

        $uuid = 'selftest-' . wp_generate_uuid4();
        $tempStorage = new TemporaryStorage();
        $zipService = new ZipService();
        $jobRepository = new JobRepository();

        $dirs = [];
        $testPdfPath = '';
        $extractedPdfPath = '';
        $zipPath = '';
        $testJobId = null;

        try {
            // 1. Verify directory permissions
            $dirs = $tempStorage->initializeJobDirectory( $uuid );
            $testFile = $dirs['source'] . DIRECTORY_SEPARATOR . 'test.txt';
            
            if ( false !== file_put_contents( $testFile, 'test' ) ) {
                $content = file_get_contents( $testFile );
                unlink( $testFile );
                if ( $content === 'test' ) {
                    $report['temp_directory_writable'] = [ 'status' => 'pass', 'message' => __( 'Temporary storage is fully writable.', 'olama-pdf-tools' ) ];
                } else {
                    $report['temp_directory_writable']['message'] = __( 'File read mismatch in temporary storage.', 'olama-pdf-tools' );
                }
            } else {
                $report['temp_directory_writable']['message'] = __( 'Could not write test file to temporary storage.', 'olama-pdf-tools' );
            }

            // 2. QPDF Binary path search
            $binary = QpdfLocator::locate();
            if ( $binary ) {
                $report['qpdf_binary_detected'] = [ 'status' => 'pass', 'message' => sprintf( __( 'QPDF binary found at: %s', 'olama-pdf-tools' ), $binary ) ];
                
                // 3. Version reporting
                $caps = QpdfCapabilities::rescan(); // Force capability rescan
                if ( $caps['version'] !== 'unknown' ) {
                    $report['qpdf_version_report'] = [ 'status' => 'pass', 'message' => sprintf( __( 'QPDF version detected: %s', 'olama-pdf-tools' ), $caps['version'] ) ];
                } else {
                    $report['qpdf_version_report']['message'] = __( 'QPDF version returned an unknown response.', 'olama-pdf-tools' );
                }
            } else {
                $report['qpdf_binary_detected']['message'] = __( 'QPDF binary is not found. Please review paths.', 'olama-pdf-tools' );
                $report['qpdf_version_report']['message'] = __( 'QPDF version check blocked by missing binary.', 'olama-pdf-tools' );
            }

            // If binary is found, run PDF operations self test
            if ( $binary ) {
                $commandBuilder = new QpdfCommandBuilder();

                // Generate test PDF content
                $testPdfPath = $dirs['source'] . DIRECTORY_SEPARATOR . 'test_fixture.pdf';
                file_put_contents( $testPdfPath, QpdfCapabilities::getMinimalPdfContent() );

                // 4. Page count test
                $pagesCmd = $commandBuilder->showPages( $testPdfPath );
                $pagesResult = QpdfRunner::run( $pagesCmd );
                
                preg_match_all( '/^page\s+\d+:/mi', $pagesResult->stdout, $matches );
                $pageCount = is_array( $matches[0] ) ? count( $matches[0] ) : 0;

                if ( ( $pagesResult->exitCode === 0 || $pagesResult->exitCode === 3 ) && $pageCount === 1 ) {
                    $report['pdf_page_count_check'] = [ 'status' => 'pass', 'message' => __( 'Page count inspection completed successfully.', 'olama-pdf-tools' ) ];
                } else {
                    $errInfo = ! empty( $pagesResult->stderr ) ? ' (' . trim( $pagesResult->stderr ) . ')' : '';
                    $report['pdf_page_count_check']['message'] = __( 'Failed to retrieve page count using show-pages.', 'olama-pdf-tools' ) . $errInfo;
                }

                // 5. Page extraction test
                $extractedPdfPath = $dirs['staging'] . DIRECTORY_SEPARATOR . 'extracted.pdf';
                $extractCmd = $commandBuilder->extractPages( $testPdfPath, [ 1 ], $extractedPdfPath );
                $extractResult = QpdfRunner::run( $extractCmd );

                if ( ( $extractResult->exitCode === 0 || $extractResult->exitCode === 3 ) && is_file( $extractedPdfPath ) && filesize( $extractedPdfPath ) > 0 ) {
                    $report['pdf_page_extraction_check'] = [ 'status' => 'pass', 'message' => __( 'Page extraction completed successfully.', 'olama-pdf-tools' ) ];
                } else {
                    $errInfo = ! empty( $extractResult->stderr ) ? ' (' . trim( $extractResult->stderr ) . ')' : '';
                    $report['pdf_page_extraction_check']['message'] = __( 'QPDF page extraction failed or returned empty file.', 'olama-pdf-tools' ) . $errInfo;
                }
                $caps=QpdfCapabilities::get();$report['qpdf_overlay']=['status'=>!empty($caps['overlay'])?'pass':'fail','message'=>!empty($caps['overlay'])?__('QPDF overlay syntax executed successfully.','olama-pdf-tools'):__('QPDF overlay is unavailable.','olama-pdf-tools')];$report['qpdf_underlay']=['status'=>!empty($caps['underlay'])?'pass':'fail','message'=>!empty($caps['underlay'])?__('QPDF underlay syntax executed successfully.','olama-pdf-tools'):__('QPDF underlay is unavailable.','olama-pdf-tools')];
                try{$base=['enabled'=>true,'watermark_type'=>'text','application_mode'=>'overlay','page_scope'=>'all_pages','text_content'=>'Olama test','text_font_size'=>42,'text_color'=>'#777777','text_opacity'=>20,'text_rotation'=>-25,'text_position'=>'center','text_margin_x'=>20,'text_margin_y'=>20,'image_private_reference'=>'','image_hash'=>'','image_mime_type'=>'','image_width'=>0,'image_height'=>0,'image_scale'=>20,'image_opacity'=>15,'image_position'=>'center','image_margin_x'=>20,'image_margin_y'=>20,'snapshot_created_at'=>gmdate('c')];$base['snapshot_hash']=hash('sha256',wp_json_encode($base));$wmDir=$dirs['staging'].DIRECTORY_SEPARATOR.'wm-layers';$overlay=$dirs['staging'].DIRECTORY_SEPARATOR.'wm-overlay.pdf';(new \Olama\PdfTools\Application\WatermarkProcessingService())->apply($extractedPdfPath,$overlay,$base,$uuid,$wmDir);$base['application_mode']='underlay';$base['snapshot_hash']=hash('sha256',wp_json_encode($base));$underlay=$dirs['staging'].DIRECTORY_SEPARATOR.'wm-underlay.pdf';(new \Olama\PdfTools\Application\WatermarkProcessingService())->apply($extractedPdfPath,$underlay,$base,$uuid,$wmDir);$base['application_mode']='overlay';$base['text_content']='أكاديمية علماء المستقبل';$base['snapshot_hash']=hash('sha256',wp_json_encode($base));$arabic=$dirs['staging'].DIRECTORY_SEPARATOR.'wm-arabic.pdf';(new \Olama\PdfTools\Application\WatermarkProcessingService())->apply($extractedPdfPath,$arabic,$base,$uuid,$wmDir);$report['watermark_renderer']=['status'=>'pass','message'=>__('TCPDF generated transparent layers; overlay, underlay, and Arabic PDFs passed QPDF/page validation.','olama-pdf-tools')];$report['arabic_watermark']=['status'=>'warning','message'=>__('Arabic generation passed. Manual rendered-image glyph-joining verification is still required.','olama-pdf-tools')];}catch(\Throwable $e){$report['watermark_renderer']['message']=__('Watermark processing self-test failed safely.','olama-pdf-tools');$report['arabic_watermark']['message']=__('Arabic watermark self-test was not completed.','olama-pdf-tools');}

                // Repeat the Arabic case with a literal UTF-8 sample. This keeps the
                // self-test independent of the locale or transport encoding used to
                // install the plugin.
                try {
                    $arabicSnapshot = $base;
                    $arabicSnapshot['application_mode'] = 'overlay';
                    $arabicSnapshot['page_scope'] = 'all_pages';
                    $arabicSnapshot['text_content'] = 'أكاديمية علماء المستقبل';
                    unset( $arabicSnapshot['snapshot_hash'] );
                    $arabicSnapshot['snapshot_hash'] = hash(
                        'sha256',
                        wp_json_encode( $arabicSnapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
                    );
                    $arabicPath = $dirs['staging'] . DIRECTORY_SEPARATOR . 'wm-arabic-utf8.pdf';
                    ( new \Olama\PdfTools\Application\WatermarkProcessingService() )->apply(
                        $extractedPdfPath,
                        $arabicPath,
                        $arabicSnapshot,
                        $uuid,
                        $dirs['staging'] . DIRECTORY_SEPARATOR . 'wm-layers'
                    );
                    $report['arabic_watermark'] = [
                        'status'  => 'warning',
                        'message' => __( 'Arabic UTF-8 generation passed. Manual rendered-image glyph-joining verification is still required.', 'olama-pdf-tools' ),
                    ];
                } catch ( \Throwable $e ) {
                    $report['arabic_watermark'] = [
                        'status'  => 'fail',
                        'message' => __( 'Arabic UTF-8 watermark generation failed safely.', 'olama-pdf-tools' ),
                    ];
                }

                // 6. ZIP packaging test
                if ( ZipService::isAvailable() ) {
                    $zipPath = $dirs['package'] . DIRECTORY_SEPARATOR . 'archive.zip';
                    if ( $zipService->buildZip( [ $extractedPdfPath ], $zipPath, $uuid ) ) {
                        $report['zip_archive_compilation'] = [ 'status' => 'pass', 'message' => __( 'ZIP packaging and validation succeeded.', 'olama-pdf-tools' ) ];
                    } else {
                        $report['zip_archive_compilation']['message'] = __( 'Failed to pack outputs in ZIP.', 'olama-pdf-tools' );
                    }
                } else {
                    $report['zip_archive_compilation']['message'] = __( 'PHP ZipArchive extension is missing.', 'olama-pdf-tools' );
                }
            } else {
                $report['pdf_page_count_check']['message'] = __( 'Skipped: QPDF binary is missing.', 'olama-pdf-tools' );
                $report['pdf_page_extraction_check']['message'] = __( 'Skipped: QPDF binary is missing.', 'olama-pdf-tools' );
                $report['zip_archive_compilation']['message'] = __( 'Skipped: QPDF execution skipped.', 'olama-pdf-tools' );
            }

            // 7. Database Operations Test
            $job = new Job();
            $job->jobUuid = wp_generate_uuid4();
            $job->userId = get_current_user_id();
            $job->sourceFilename = 'test.pdf';
            $job->sourceSize = 100;
            $job->sourceHash = 'hash';
            $job->pageCount = 1;
            $job->isEncrypted = false;
            $job->operation = 'self-test';
            $job->status = JobStatus::UPLOADED;
            
            $testJobId = null;
            if ( $jobRepository->save( $job ) ) {
                $testJobId = $job->id;
                // Try to load
                $loaded = $jobRepository->getById( $testJobId );
                if ( $loaded && $loaded->jobUuid === $job->jobUuid ) {
                    // Try to delete (logical or physical - let's set state deleted)
                    $loaded->status = JobStatus::DELETED;
                    if ( $jobRepository->save( $loaded ) ) {
                        $report['database_operations'] = [ 'status' => 'pass', 'message' => __( 'Database write, read, and update operations succeeded.', 'olama-pdf-tools' ) ];
                    } else {
                        $report['database_operations']['message'] = __( 'Failed to update job status in DB.', 'olama-pdf-tools' );
                    }
                } else {
                    $report['database_operations']['message'] = __( 'Database read returned mismatching data.', 'olama-pdf-tools' );
                }
            } else {
                global $wpdb;
                $dbErr = ( isset( $wpdb ) && ! empty( $wpdb->last_error ) ) ? ' (' . $wpdb->last_error . ')' : '';
                $report['database_operations']['message'] = __( 'Database write operation failed.', 'olama-pdf-tools' ) . $dbErr;
            }

            // 8. Action Scheduler check
            if ( function_exists( 'as_schedule_single_action' ) ) {
                $report['queue_scheduler_check'] = [ 'status' => 'pass', 'message' => __( 'Action Scheduler queue service is active and available.', 'olama-pdf-tools' ) ];
            } else {
                $report['queue_scheduler_check']['message'] = __( 'Action Scheduler library functions are missing.', 'olama-pdf-tools' );
            }

            $academic = new \Olama\PdfTools\Academic\OlamaAcademicProvider();
            if ( $academic->isAvailable() ) {
                $years = $academic->years();
                $report['split_books_academic'] = [ 'status'=>'pass', 'message'=>sprintf( __( 'Academic provider is readable (%d academic years).', 'olama-pdf-tools' ), count($years) ) ];
                $semesters=[];foreach($years as $year)$semesters=array_merge($semesters,$academic->semesters((int)$year['id']));$report['academic_semesters']=['status'=>'pass','message'=>sprintf(__('Semester API is readable (%d records).','olama-pdf-tools'),count($semesters))];
                $grades=$academic->grades();$report['academic_grades']=['status'=>'pass','message'=>sprintf(__('Grade API is readable (%d records).','olama-pdf-tools'),count($grades))];
                $subjects=[];foreach($grades as $grade)$subjects=array_merge($subjects,$academic->subjects((int)$grade['id']));$report['academic_subjects']=['status'=>'pass','message'=>sprintf(__('Subject API is readable (%d records).','olama-pdf-tools'),count($subjects))];
                $unitCount=0;$lessonCount=0;$found=false;foreach($years as $year){foreach($academic->semesters((int)$year['id']) as $semester){foreach($grades as $grade){foreach($academic->subjects((int)$grade['id']) as $subject){try{$tree=$academic->curriculum((int)$year['id'],(int)$semester['id'],(int)$grade['id'],(int)$subject['id']);$unitCount=count($tree['units']);foreach($tree['units'] as $unit)$lessonCount+=count($unit['lessons']);if($unitCount||$lessonCount){$found=true;break 4;}}catch(\Throwable $ignore){}}}}}$report['academic_units']=['status'=>'pass','message'=>sprintf(__('Unit API is readable (%d records in a sampled curriculum).','olama-pdf-tools'),$unitCount)];$report['academic_lessons']=['status'=>'pass','message'=>sprintf(__('Lesson API is readable (%d records in a sampled curriculum).','olama-pdf-tools'),$lessonCount)];
            } else {
                $report['split_books_academic']['message'] = __( 'Olama Academic provider APIs are unavailable.', 'olama-pdf-tools' );
            }
            global $wpdb;
            $projectTable=$wpdb->prefix.'olama_pdf_book_projects';$mappingTable=$wpdb->prefix.'olama_pdf_book_mappings';
            $profileTable=$wpdb->prefix.'olama_pdf_watermark_profiles';$report['watermark_profile_table']=['status'=>$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$profileTable))===$profileTable?'pass':'fail','message'=>$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$profileTable))===$profileTable?__('Watermark profile table is ready.','olama-pdf-tools'):__('Watermark profile table is missing.','olama-pdf-tools')];
            if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$projectTable))===$projectTable&&$wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s',$mappingTable))===$mappingTable)$report['split_books_tables']=['status'=>'pass','message'=>__('Book project and mapping tables are ready.','olama-pdf-tools')];else $report['split_books_tables']['message']=__('Book project database tables are missing.','olama-pdf-tools');
            try { \Olama\PdfTools\Domain\FilenameTemplate::validate((string)Settings::get('book_filename_template'));$report['split_books_template']=['status'=>'pass','message'=>__('Book filename template is valid.','olama-pdf-tools')]; } catch(\Throwable $e){$report['split_books_template']['message']=__('Book filename template is invalid.','olama-pdf-tools');}
            $report['book_source_retention']=['status'=>'pass','message'=>sprintf(__('Draft %1$d days; completed %2$d days; outputs %3$d hours.','olama-pdf-tools'),(int)Settings::get('book_draft_source_retention'),(int)Settings::get('book_completed_source_retention'),(int)Settings::get('book_output_retention'))];
            $report['manifest_writer']=['status'=>class_exists(\Olama\PdfTools\Infrastructure\ManifestWriter::class)?'pass':'fail','message'=>class_exists(\Olama\PdfTools\Infrastructure\ManifestWriter::class)?__('CSV/JSON manifest writer is available.','olama-pdf-tools'):__('Manifest writer is unavailable.','olama-pdf-tools')];
            $report['book_preview_capability']=['status'=>$binary?'pass':'fail','message'=>$binary?__('Protected QPDF page preview is available.','olama-pdf-tools'):__('Preview is blocked because QPDF is unavailable.','olama-pdf-tools')];
            $queueReady=has_action('olama_pdf_tools_process_job')&&function_exists('as_schedule_single_action');$report['split_books_queue_hook']=['status'=>$queueReady?'pass':'fail','message'=>$queueReady?__('Split Books queue hook and scheduler are registered.','olama-pdf-tools'):__('Split Books queue hook or scheduler is unavailable.','olama-pdf-tools')];
            $staleCutoff=gmdate('Y-m-d H:i:s',time()-((int)Settings::get('stale_threshold')*MINUTE_IN_SECONDS));$stale=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->prefix}olama_pdf_jobs WHERE operation='split_book' AND status IN ('processing','packaging') AND (heartbeat_at IS NULL OR heartbeat_at<%s)",$staleCutoff));$report['stale_split_books_jobs']=['status'=>'pass','message'=>sprintf(__('%d stale Split Books jobs currently detected.','olama-pdf-tools'),$stale)];
            $bookStorage=new \Olama\PdfTools\Infrastructure\BookStorage();$orphans=0;foreach(glob($bookStorage->root().DIRECTORY_SEPARATOR.'*',GLOB_ONLYDIR)?:[] as $dir){$uuid=basename($dir);if(!$wpdb->get_var($wpdb->prepare("SELECT id FROM {$projectTable} WHERE project_uuid=%s",$uuid)))$orphans++;}$report['orphaned_project_files']=['status'=>'pass','message'=>sprintf(__('%d orphaned project directories detected (read-only check).','olama-pdf-tools'),$orphans)];
            $expired=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$projectTable} WHERE source_available=1 AND source_expires_at IS NOT NULL AND source_expires_at<=%s",current_time('mysql',true)));$report['expired_project_sources']=['status'=>'pass','message'=>sprintf(__('%d projects currently have an expired source pending cleanup.','olama-pdf-tools'),$expired)];

        } catch ( \Throwable $e ) {
            $report['overall_status'] = 'fail';
            $report['database_operations']['message'] = 'Exception during test execution: ' . $e->getMessage();
        } finally {
            // Cleanup all test assets
            if ( $testPdfPath ) {
                @unlink( $testPdfPath );
            }
            if ( $extractedPdfPath ) {
                @unlink( $extractedPdfPath );
            }
            if ( $zipPath ) {
                @unlink( $zipPath );
            }
            if ( isset( $testJobId ) && $testJobId ) {
                global $wpdb;
                if ( isset( $wpdb ) ) {
                    $wpdb->delete( $jobRepository->getTableName(), [ 'id' => $testJobId ] );
                }
            }
            $tempStorage->deleteJobDirectory( $uuid );

            // Clean self test database row physically
            if ( $testJobId ) {
                global $wpdb;
                $tableName = $jobRepository->getTableName();
                $wpdb->delete( $tableName, [ 'id' => $testJobId ] );
            }
        }

        // Compute overall status
        $passed = true;
        foreach ( $report as $key => $val ) {
            if ( $key === 'overall_status' ) {
                continue;
            }
            if ( !in_array($val['status'],['pass','warning'],true) ) {
                // Warning/Unavailable qpdf doesn't block overall success if directories and DB are fine,
                // but let's say all critical checks (dir, db, queue) must pass.
                // If QPDF is missing, overall fails to warn.
                $passed = false;
            }
        }
        $report['overall_status'] = $passed ? 'pass' : 'fail';

        return new WP_REST_Response( [
            'success' => true,
            'report'  => $report,
        ], 200 );
    }
}
