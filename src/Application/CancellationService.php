<?php
declare(strict_types=1);

namespace Olama\PdfTools\Application;

use Exception;
use Olama\PdfTools\Domain\JobStatus;
use Olama\PdfTools\Domain\StatusTransition;
use Olama\PdfTools\Infrastructure\JobRepository;
use Olama\PdfTools\Infrastructure\Queue\JobDispatcher;

class CancellationService {
    private JobRepository $repository;
    private JobDispatcher $dispatcher;

    public function __construct(
        ?JobRepository $repository = null,
        ?JobDispatcher $dispatcher = null
    ) {
        $this->repository = $repository ?: new JobRepository();
        $this->dispatcher = $dispatcher ?: new JobDispatcher();
    }

    /**
     * Cancel a queued job.
     */
    public function cancel( string $jobUuid, int $userId, bool $isAdmin = false ): void {
        $job = $this->repository->getByUuid( $jobUuid );
        if ( ! $job ) {
            throw new Exception( __( 'Job not found.', 'olama-pdf-tools' ), 404 );
        }

        if ( $job->userId !== $userId && ! $isAdmin ) {
            throw new Exception( __( 'Permission denied.', 'olama-pdf-tools' ), 403 );
        }

        if ( ! StatusTransition::isValid( $job->status, JobStatus::CANCELLED ) ) {
            throw new Exception( __( 'Only queued jobs can be cancelled.', 'olama-pdf-tools' ), 400 );
        }

        $message = __( 'Job was cancelled by the user.', 'olama-pdf-tools' );
        $expiresAt = gmdate( 'Y-m-d H:i:s', time() + ( (int) \Olama\PdfTools\Support\Settings::get( 'temp_file_retention' ) * 60 ) );
        if ( ! $this->repository->cancelIfQueued( $job, $message, $expiresAt ) ) {
            throw new Exception( __( 'The job has already started and can no longer be cancelled.', 'olama-pdf-tools' ), 409 );
        }

        $this->dispatcher->cancel( $job );
        if ( 'split_book' === $job->operation && ! empty( $job->operationConfig['project_uuid'] ) ) {
            $projects = new \Olama\PdfTools\Infrastructure\BookProjectRepository();
            $project = $projects->getByUuid( (string) $job->operationConfig['project_uuid'] );
            if ( $project && \Olama\PdfTools\Domain\BookProjectStatus::QUEUED === $project->status ) {
                $projects->updateStatus( $project, $project->status, \Olama\PdfTools\Domain\BookProjectStatus::FAILED );
            }
        }
    }
}
