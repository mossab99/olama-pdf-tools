<?php
declare(strict_types=1);

namespace Olama\PdfTools\Application;

use Olama\PdfTools\Domain\JobStatus;
use Olama\PdfTools\Domain\JobStage;
use Olama\PdfTools\Infrastructure\JobRepository;
use Olama\PdfTools\Support\Settings;
use Olama\PdfTools\Infrastructure\Queue\JobDispatcher;

class StaleJobService {
    private JobRepository $repository;
    private JobDispatcher $dispatcher;

    public function __construct( ?JobRepository $repository = null, ?JobDispatcher $dispatcher = null ) {
        $this->repository = $repository ?: new JobRepository();
        $this->dispatcher = $dispatcher ?: new JobDispatcher();
    }

    /**
     * Scan active jobs and mark stale ones as stalled.
     */
    public function detectAndStallJobs(): int {
        $staleMinutes = (int) Settings::get( 'stale_threshold' );
        $thresholdSeconds = max( $staleMinutes * 60, (int) Settings::get( 'worker_timeout' ) + 60 );

        $staleJobs = $this->repository->findStaleJobs( $thresholdSeconds );
        $stalledCount = 0;

        foreach ( $staleJobs as $job ) {
            $message = sprintf( 
                __( 'Job was flagged as stalled because it did not report a heartbeat for more than %d minutes.', 'olama-pdf-tools' ), 
                $staleMinutes 
            );
            $expiresAt = gmdate( 'Y-m-d H:i:s', time() + ( (int) Settings::get( 'temp_file_retention' ) * 60 ) );

            if ( $this->repository->markStalledIfUnchanged( $job, $message, $expiresAt ) ) {
                $this->dispatcher->cancel( $job );
                if ( 'split_book' === $job->operation && ! empty( $job->operationConfig['project_uuid'] ) ) {
                    $projects = new \Olama\PdfTools\Infrastructure\BookProjectRepository();
                    $project = $projects->getByUuid( (string) $job->operationConfig['project_uuid'] );
                    if ( $project && in_array( $project->status, [ \Olama\PdfTools\Domain\BookProjectStatus::QUEUED, \Olama\PdfTools\Domain\BookProjectStatus::PROCESSING ], true ) ) {
                        $projects->updateStatus( $project, $project->status, \Olama\PdfTools\Domain\BookProjectStatus::FAILED );
                    }
                }
                $stalledCount++;
            }
        }

        return $stalledCount;
    }
}
