<?php
declare(strict_types=1);

namespace Olama\PdfTools\Http;

use WP_REST_Request;
use WP_REST_Response;
use Exception;
use Olama\PdfTools\Domain\Job;
use Olama\PdfTools\Domain\JobStatus;
use Olama\PdfTools\Infrastructure\JobRepository;
use Olama\PdfTools\Support\ErrorCodes;
use Olama\PdfTools\Support\FileSize;

class StatusController {
    private JobRepository $repository;

    public function __construct( ?JobRepository $repository = null ) {
        $this->repository = $repository ?: new JobRepository();
    }

    /**
     * Get details and status of a single job.
     */
    public function getJobDetails( WP_REST_Request $request ): WP_REST_Response {
        try {
            $uuid = $request->get_param( 'uuid' );
            $job = $this->repository->getByUuid( (string) $uuid );

            if ( ! $job ) {
                return Router::errorResponse(
                    ErrorCodes::PROCESSING_FAILED,
                    __( 'Job not found.', 'olama-pdf-tools' ),
                    404
                );
            }

            // Verify ownership
            $userId = get_current_user_id();
            $isAdmin = current_user_can( 'manage_options' );
            if ( $job->userId !== $userId && ! $isAdmin ) {
                return Router::errorResponse(
                    ErrorCodes::PERMISSION_DENIED,
                    __( 'You do not have permission to view this job.', 'olama-pdf-tools' ),
                    403
                );
            }

            return new WP_REST_Response( [
                'success' => true,
                'data'    => $this->serializeJob( $job ),
            ], 200 );

        } catch ( \Throwable $e ) {
            return Router::errorResponse(
                ErrorCodes::PROCESSING_FAILED,
                $e->getMessage(),
                Router::statusFromThrowable( $e )
            );
        }
    }

    private function serializeJob( Job $job ): array {
        $isAdmin = current_user_can( 'manage_options' );

        $data = [
            'job_uuid'            => $job->jobUuid,
            'source_filename'     => $job->sourceFilename,
            'source_size'         => FileSize::format( $job->sourceSize ),
            'page_count'          => $job->pageCount,
            'is_encrypted'        => $job->isEncrypted,
            'operation'           => $job->operation,
            'operationConfig'     => $this->publicConfig( $job ),
            'status'              => $job->status,
            'stage'               => $job->stage,
            'progress_message'    => $job->progressMessage,
            'output_count'        => $job->outputCount,
            'output_size'         => FileSize::format( $job->outputSize ),
            'attempt_count'       => $job->attemptCount,
            'max_attempts'        => $job->maxAttempts,
            'processing_duration' => $job->processingDuration,
            'queue_wait_duration' => $job->queueWaitDuration,
            'error_code'          => $job->errorCode,
            'error_message'       => $job->errorMessage,
            'created_at'          => $job->createdAt,
            'completed_at'        => $job->completedAt,
            'expires_at'          => $job->expiresAt,
            'expires_in'          => $job->expiresAt ? max( 0, strtotime( $job->expiresAt ) - time() ) : null,
            'download_zip_url'    => '',
            'outputs'             => [],
        ];

        if ( $job->status === JobStatus::COMPLETED ) {
            $storage = new \Olama\PdfTools\Infrastructure\TemporaryStorage();
            $jobDir = $storage->getJobDirectory( $job->jobUuid );
            $outputDir = $jobDir . DIRECTORY_SEPARATOR . 'output';
            $zipPath = $jobDir . DIRECTORY_SEPARATOR . 'package' . DIRECTORY_SEPARATOR . ( 'split_book' === $job->operation ? 'book-lessons.zip' : 'archive.zip' );
            if ( 'split_book' === $job->operation ) {
                $this->addBookDownloads( $data, $job, $zipPath );
                return $data;
            }
            if ( is_file( $zipPath ) ) {
                $data['download_zip_url'] = admin_url( 'admin-post.php?action=olama_pdf_download&job_uuid=' . $job->jobUuid . '&filename=archive.zip&nonce=' . wp_create_nonce( 'download_' . $job->jobUuid . '_archive.zip' ) );
            }
            
            if ( is_dir( $outputDir ) ) {
                $files = array_diff( scandir( $outputDir ), [ '.', '..' ] );
                $outputList = [];
                foreach ( $files as $file ) {
                    $path = $outputDir . DIRECTORY_SEPARATOR . $file;
                    if ( ! is_file( $path ) || 'pdf' !== strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) ) {
                        continue;
                    }
                    $outputList[] = [
                        'filename'     => $file,
                        'filesize'     => FileSize::format( filesize( $path ) ),
                        'download_url' => admin_url( 'admin-post.php?action=olama_pdf_download&job_uuid=' . $job->jobUuid . '&filename=' . $file . '&nonce=' . wp_create_nonce( 'download_' . $job->jobUuid . '_' . $file ) ),
                    ];
                }
                $data['outputs'] = $outputList;
            }
        }

        if ( $isAdmin ) {
            $user = get_userdata( $job->userId );
            $data['owner_name'] = $user ? $user->display_name : __( 'Unknown', 'olama-pdf-tools' );
            $data['worker_id'] = $job->workerIdentifier;
        }

        return $data;
    }

    private function publicConfig( Job $job ): array {
        $wm=(array)($job->operationConfig['watermark_snapshot']??['enabled'=>false]);$public=['enabled'=>!empty($wm['enabled']),'profile_uuid'=>$wm['profile_uuid']??'','profile_name_snapshot'=>$wm['profile_name_snapshot']??'','watermark_type'=>$wm['watermark_type']??'none','application_mode'=>$wm['application_mode']??'','page_scope'=>$wm['page_scope']??'','image_applied'=>!empty($wm['enabled'])&&in_array($wm['watermark_type']??'', ['image','text_and_image'],true),'snapshot_hash'=>$wm['snapshot_hash']??''];
        if ( 'split_book' !== $job->operation ) return array_merge(array_diff_key($job->operationConfig,['watermark_snapshot'=>true]),['watermark'=>$public]);
        return [ 'project_uuid'=>(string)($job->operationConfig['project_uuid']??''), 'project_version'=>(int)($job->operationConfig['project_version']??0),'watermark'=>$public ];
    }

    private function addBookDownloads( array &$data, Job $job, string $zipPath ): void {
        $projectUuid=(string)($job->operationConfig['project_uuid']??'');$project=(new \Olama\PdfTools\Infrastructure\BookProjectRepository())->getByUuid($projectUuid);if(!$project)return;$base=admin_url('admin-post.php');
        if(is_file($zipPath))$data['download_zip_url']=add_query_arg(['action'=>'olama_pdf_book_download','project_uuid'=>$projectUuid,'kind'=>'zip','sequence'=>0,'nonce'=>wp_create_nonce('book_download_'.$job->jobUuid.'_zip_0')],$base);
        foreach((array)($job->operationConfig['outputs']??[]) as $output){$sequence=(int)($output['sequence']??0);$data['outputs'][]=['filename'=>(string)($output['filename']??''),'filesize'=>FileSize::format((int)($output['size']??0)),'download_url'=>add_query_arg(['action'=>'olama_pdf_book_download','project_uuid'=>$projectUuid,'kind'=>'output','sequence'=>$sequence,'nonce'=>wp_create_nonce('book_download_'.$job->jobUuid.'_output_'.$sequence)],$base)];}
    }
}
