<?php
declare(strict_types=1);

namespace Olama\PdfTools\Http;

use WP_REST_Request;
use WP_REST_Response;
use Exception;
use Olama\PdfTools\Domain\Job;
use Olama\PdfTools\Domain\JobStatus;
use Olama\PdfTools\Application\JobCreationService;
use Olama\PdfTools\Application\RetryService;
use Olama\PdfTools\Application\CancellationService;
use Olama\PdfTools\Application\CleanupService;
use Olama\PdfTools\Infrastructure\JobRepository;
use Olama\PdfTools\Support\ErrorCodes;
use Olama\PdfTools\Support\FileSize;

class JobController {
    private JobRepository $repository;
    private JobCreationService $creationService;
    private RetryService $retryService;
    private CancellationService $cancellationService;
    private CleanupService $cleanupService;

    public function __construct(
        ?JobRepository $repository = null,
        ?JobCreationService $creationService = null,
        ?RetryService $retryService = null,
        ?CancellationService $cancellationService = null,
        ?CleanupService $cleanupService = null
    ) {
        $this->repository = $repository ?: new JobRepository();
        $this->creationService = $creationService ?: new JobCreationService( $this->repository );
        $this->retryService = $retryService ?: new RetryService( $this->repository );
        $this->cancellationService = $cancellationService ?: new CancellationService( $this->repository );
        $this->cleanupService = $cleanupService ?: new CleanupService( $this->repository );
    }

    /**
     * Queue a job for background processing.
     */
    public function create( WP_REST_Request $request ): WP_REST_Response {
        try {
            $uuid = $request->get_param( 'job_uuid' );
            $operation = $request->get_param( 'operation' );
            $config = $request->get_param( 'config' );
            $password = $request->get_param( 'password' );

            if ( empty( $uuid ) || empty( $operation ) ) {
                return Router::errorResponse(
                    ErrorCodes::INVALID_PAGE_RANGE,
                    __( 'Missing required job parameters.', 'olama-pdf-tools' ),
                    400
                );
            }

            if ( is_string( $config ) ) {
                $config = json_decode( $config, true ) ?: [];
            }

            $job = $this->creationService->configureAndQueue(
                (string) $uuid,
                (string) $operation,
                (array) $config,
                $password ? (string) $password : null,
                get_current_user_id(),
                current_user_can( 'manage_options' )
            );

            return new WP_REST_Response( [
                'success' => true,
                'data'    => $this->serializeJob( $job ),
            ], 200 );

        } catch ( \Throwable $e ) {
            $code = ErrorCodes::PROCESSING_FAILED;
            $msg = $e->getMessage();
            $status = Router::statusFromThrowable( $e );

            if ( stripos( $msg, 'password' ) !== false || stripos( $msg, 'incorrect' ) !== false ) {
                $code = ErrorCodes::INCORRECT_PASSWORD;
            } elseif ( stripos( $msg, 'range' ) !== false || stripos( $msg, 'reversed' ) !== false || stripos( $msg, 'overlap' ) !== false || stripos( $msg, 'duplicate' ) !== false ) {
                $code = ErrorCodes::INVALID_PAGE_RANGE;
            } elseif ( stripos( $msg, 'exceeding' ) !== false || stripos( $msg, 'limit' ) !== false ) {
                $code = ErrorCodes::TOO_MANY_OUTPUTS;
            }

            return Router::errorResponse( $code, $msg, $status );
        }
    }

    /**
     * List jobs with filters and pagination.
     */
    public function listJobs( WP_REST_Request $request ): WP_REST_Response {
        $status = $request->get_param( 'status' );
        $operation = $request->get_param( 'operation' );
        $search = $request->get_param( 'search' );
        $limit = $request->get_param( 'limit' ) ? (int) $request->get_param( 'limit' ) : 10;
        $offset = $request->get_param( 'offset' ) ? (int) $request->get_param( 'offset' ) : 0;

        $filters = [];
        if ( ! empty( $status ) ) {
            $filters['status'] = sanitize_text_field( $status );
        }
        if ( ! empty( $operation ) ) {
            $filters['operation'] = sanitize_text_field( $operation );
        }
        if ( ! empty( $search ) ) {
            $filters['search'] = sanitize_text_field( $search );
        }

        // Enforce user scoping for non-administrators
        $userId = get_current_user_id();
        $isAdmin = current_user_can( 'manage_options' );
        if ( ! $isAdmin ) {
            $filters['user_id'] = $userId;
        }

        $jobsList = $this->repository->listJobs( $filters, $limit, $offset );
        $total = $this->repository->countJobs( $filters );

        $serialized = array_map( [ $this, 'serializeJob' ], $jobsList );

        return new WP_REST_Response( [
            'success' => true,
            'jobs'    => $serialized,
            'total'   => $total,
        ], 200 );
    }

    /**
     * Retry a failed or stalled job.
     */
    public function retry( WP_REST_Request $request ): WP_REST_Response {
        try {
            $uuid = $request->get_param( 'uuid' );
            $password = $request->get_param( 'password' );
            $userId = get_current_user_id();
            $isAdmin = current_user_can( 'manage_options' );

            $this->retryService->retry( (string) $uuid, $userId, $isAdmin, $password ? (string) $password : null );

            return new WP_REST_Response( [
                'success' => true,
                'message' => __( 'Job re-queued successfully.', 'olama-pdf-tools' ),
            ], 200 );

        } catch ( \Throwable $e ) {
            return Router::errorResponse(
                ErrorCodes::PROCESSING_FAILED,
                $e->getMessage(),
                Router::statusFromThrowable( $e )
            );
        }
    }

    /**
     * Cancel a queued job.
     */
    public function cancel( WP_REST_Request $request ): WP_REST_Response {
        try {
            $uuid = $request->get_param( 'uuid' );
            $userId = get_current_user_id();
            $isAdmin = current_user_can( 'manage_options' );

            $this->cancellationService->cancel( (string) $uuid, $userId, $isAdmin );

            return new WP_REST_Response( [
                'success' => true,
                'message' => __( 'Job cancelled successfully.', 'olama-pdf-tools' ),
            ], 200 );

        } catch ( \Throwable $e ) {
            return Router::errorResponse(
                ErrorCodes::PROCESSING_FAILED,
                $e->getMessage(),
                Router::statusFromThrowable( $e )
            );
        }
    }

    /**
     * Force delete job files.
     */
    public function deleteFiles( WP_REST_Request $request ): WP_REST_Response {
        try {
            $uuid = $request->get_param( 'uuid' );
            $userId = get_current_user_id();
            $isAdmin = current_user_can( 'manage_options' );

            $this->cleanupService->forceDeleteJobFiles( (string) $uuid, $userId, $isAdmin );

            return new WP_REST_Response( [
                'success' => true,
                'message' => __( 'Temporary files deleted successfully.', 'olama-pdf-tools' ),
            ], 200 );

        } catch ( \Throwable $e ) {
            return Router::errorResponse(
                ErrorCodes::PROCESSING_FAILED,
                $e->getMessage(),
                Router::statusFromThrowable( $e )
            );
        }
    }

    /**
     * Serialize job entity for client side consumption.
     */
    private function serializeJob( Job $job ): array {
        $isAdmin = current_user_can( 'manage_options' );
        $wm=(array)($job->operationConfig['watermark_snapshot']??['enabled'=>false]);$wmPublic=['enabled'=>!empty($wm['enabled']),'profile_uuid'=>$wm['profile_uuid']??'','profile_name_snapshot'=>$wm['profile_name_snapshot']??'','watermark_type'=>$wm['watermark_type']??'none','application_mode'=>$wm['application_mode']??'','page_scope'=>$wm['page_scope']??'','image_applied'=>!empty($wm['enabled'])&&in_array($wm['watermark_type']??'', ['image','text_and_image'],true),'snapshot_hash'=>$wm['snapshot_hash']??''];$publicConfig='split_book'===$job->operation?['project_uuid'=>(string)($job->operationConfig['project_uuid']??''),'project_version'=>(int)($job->operationConfig['project_version']??0),'watermark'=>$wmPublic]:array_merge(array_diff_key($job->operationConfig,['watermark_snapshot'=>true]),['watermark'=>$wmPublic]);

        $data = [
            'job_uuid'            => $job->jobUuid,
            'source_filename'     => $job->sourceFilename,
            'source_size'         => FileSize::format( $job->sourceSize ),
            'page_count'          => $job->pageCount,
            'is_encrypted'        => $job->isEncrypted,
            'operation'           => $job->operation,
            'operationConfig'     => $publicConfig,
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
            $zipPath = $jobDir . DIRECTORY_SEPARATOR . 'package' . DIRECTORY_SEPARATOR . 'archive.zip';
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
}
