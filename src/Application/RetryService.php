<?php
declare(strict_types=1);

namespace Olama\PdfTools\Application;

use Exception;
use Olama\PdfTools\Domain\JobStatus;
use Olama\PdfTools\Domain\JobStage;
use Olama\PdfTools\Domain\StatusTransition;
use Olama\PdfTools\Infrastructure\JobRepository;
use Olama\PdfTools\Infrastructure\TemporaryStorage;
use Olama\PdfTools\Infrastructure\SecretStorage;
use Olama\PdfTools\Infrastructure\Queue\JobDispatcher;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfCapabilities;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfCommandBuilder;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfRunner;
use Olama\PdfTools\Support\Settings;

class RetryService {
    private JobRepository $repository;
    private TemporaryStorage $tempStorage;
    private JobDispatcher $dispatcher;
    private SecretStorage $secretStorage;

    public function __construct(
        ?JobRepository $repository = null,
        ?TemporaryStorage $tempStorage = null,
        ?JobDispatcher $dispatcher = null,
        ?SecretStorage $secretStorage = null
    ) {
        $this->repository = $repository ?: new JobRepository();
        $this->tempStorage = $tempStorage ?: new TemporaryStorage();
        $this->dispatcher = $dispatcher ?: new JobDispatcher();
        $this->secretStorage = $secretStorage ?: new SecretStorage( $this->tempStorage );
    }

    /**
     * Retry a failed or stalled job.
     */
    public function retry( string $jobUuid, int $userId, bool $isAdmin = false, ?string $password = null ): void {
        $job = $this->repository->getByUuid( $jobUuid );
        if ( ! $job ) {
            throw new Exception( __( 'Job not found.', 'olama-pdf-tools' ), 404 );
        }

        if ( $job->userId !== $userId && ! $isAdmin ) {
            throw new Exception( __( 'Permission denied.', 'olama-pdf-tools' ), 403 );
        }

        // Verify that status allows transitioning to queued
        if ( ! in_array( $job->status, [ JobStatus::FAILED, JobStatus::STALLED ], true ) ) {
            throw new Exception( __( 'Only failed or stalled jobs can be retried.', 'olama-pdf-tools' ), 400 );
        }

        $maxRetries = (int) Settings::get( 'max_retries' );
        if ( $job->attemptCount >= $maxRetries ) {
            throw new Exception( sprintf( __( 'Job has reached the maximum retry limit of %d attempts.', 'olama-pdf-tools' ), $maxRetries ), 400 );
        }

        $dirs = $this->tempStorage->initializeJobDirectory( $jobUuid );
        $bookProject = null;
        if ( 'split_book' === $job->operation ) {
            $projectUuid = (string) ( $job->operationConfig['project_uuid'] ?? '' );
            $projectRepo = new \Olama\PdfTools\Infrastructure\BookProjectRepository();
            $bookProject = $projectRepo->getByUuid( $projectUuid );
            if ( ! $bookProject || $bookProject->version !== (int) ( $job->operationConfig['project_version'] ?? 0 ) ) {
                throw new Exception( __( 'The book project changed after this job was created. Queue a new job from the project.', 'olama-pdf-tools' ), 409 );
            }
            $sourceFile = ( new \Olama\PdfTools\Infrastructure\BookStorage() )->sourcePath( $projectUuid );
        } else {
            $sourceFile = $dirs['source'] . DIRECTORY_SEPARATOR . 'source.pdf';
        }

        // Check if source file exists
        if ( ! file_exists( $sourceFile ) ) {
            throw new Exception( __( 'Source file no longer exists. Stale job cannot be retried.', 'olama-pdf-tools' ), 410 );
        }

        // Check if job expired
        if ( $job->expiresAt && strtotime( $job->expiresAt ) < time() ) {
            throw new Exception( __( 'This job has expired and cannot be retried.', 'olama-pdf-tools' ), 410 );
        }

        if ( $job->isEncrypted ) {
            if ( empty( $password ) ) {
                throw new Exception( __( 'Enter the PDF password to retry this encrypted job.', 'olama-pdf-tools' ), 400 );
            }
            $caps = QpdfCapabilities::get();
            if ( empty( $caps['password_file'] ) ) {
                throw new Exception( __( 'This QPDF installation cannot securely process encrypted PDFs.', 'olama-pdf-tools' ), 500 );
            }
            $passwordFile = $this->secretStorage->storePassword( $jobUuid, $password );
            $check = ( new QpdfCommandBuilder() )->checkPassword( $sourceFile, $passwordFile );
            if ( ! QpdfRunner::run( $check )->isSuccess() ) {
                $this->secretStorage->deletePassword( $jobUuid );
                throw new Exception( __( 'The supplied password could not open this PDF.', 'olama-pdf-tools' ), 400 );
            }
        }

        $originalJob = clone $job;

        // Maintain previous error message in sanitized history summary if desired, or reset it
        $job->errorCode = null;
        $job->errorMessage = null;

        // Reset stage and set status
        $job->status = JobStatus::QUEUED;
        $job->stage = JobStage::NONE;
        $job->lockToken = null;
        $job->lockAcquiredAt = null;
        $job->workerIdentifier = null;
        $job->workerStartedAt = null;
        $job->heartbeatAt = null;
        $job->startedAt = null;
        $job->completedAt = null;
        $job->stalledAt = null;
        $job->expiresAt = null;
        $job->queuedAt = current_time( 'mysql', true );
        $job->outputCount = 0;
        $job->outputSize = 0;
        $job->queueWaitDuration = 0;
        $job->processingDuration = 0;
        $job->progressMessage = __( 'Job retried by user. Re-queueing.', 'olama-pdf-tools' );

        $maxActive = (int) Settings::get( 'max_active_jobs_per_user' );
        $queueSaveResult = $this->repository->saveQueuedWithinLimit( $job, $maxActive );
        if ( 'limit' === $queueSaveResult ) {
            $this->secretStorage->deletePassword( $jobUuid );
            throw new Exception( sprintf( __( 'You have reached the limit of %d concurrent background processing jobs.', 'olama-pdf-tools' ), $maxActive ), 400 );
        }
        if ( 'saved' !== $queueSaveResult ) {
            $this->secretStorage->deletePassword( $jobUuid );
            throw new Exception( __( 'Failed to persist retry state.', 'olama-pdf-tools' ), 500 );
        }

        if ( $bookProject ) {
            $projectRepo = new \Olama\PdfTools\Infrastructure\BookProjectRepository();
            if ( ! \Olama\PdfTools\Domain\BookProjectStatus::canTransition( $bookProject->status, \Olama\PdfTools\Domain\BookProjectStatus::QUEUED ) || ! $projectRepo->updateStatus( $bookProject, $bookProject->status, \Olama\PdfTools\Domain\BookProjectStatus::QUEUED, [ 'latest_job_uuid' => $jobUuid, 'queued_at' => current_time( 'mysql', true ) ] ) ) {
                $this->repository->save( $originalJob );
                throw new Exception( __( 'The book project could not be returned to the queue.', 'olama-pdf-tools' ), 409 );
            }
        }

        try {
            $actionId = $this->dispatcher->dispatch( $job, true );
            $job->schedulerActionId = $actionId;
            $this->repository->updateSchedulerActionId( (int) $job->id, $actionId );
        } catch ( \Throwable $e ) {
            $this->repository->save( $originalJob );
            if ( $bookProject ) {
                $projectRepo->updateStatus( $bookProject, $bookProject->status, \Olama\PdfTools\Domain\BookProjectStatus::FAILED );
            }
            $this->secretStorage->deletePassword( $jobUuid );
            throw $e;
        }
    }
}
