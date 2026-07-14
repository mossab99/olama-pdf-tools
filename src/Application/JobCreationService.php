<?php
declare(strict_types=1);

namespace Olama\PdfTools\Application;

use Exception;
use Olama\PdfTools\Domain\Job;
use Olama\PdfTools\Domain\JobStatus;
use Olama\PdfTools\Domain\JobStage;
use Olama\PdfTools\Domain\SplitMode;
use Olama\PdfTools\Domain\PageRangeParser;
use Olama\PdfTools\Domain\StatusTransition;
use Olama\PdfTools\Infrastructure\JobRepository;
use Olama\PdfTools\Infrastructure\TemporaryStorage;
use Olama\PdfTools\Infrastructure\SecretStorage;
use Olama\PdfTools\Infrastructure\Queue\JobDispatcher;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfCommandBuilder;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfRunner;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfCapabilities;
use Olama\PdfTools\Support\Settings;
use Olama\PdfTools\Support\ErrorCodes;

class JobCreationService {
    private JobRepository $repository;
    private TemporaryStorage $tempStorage;
    private SecretStorage $secretStorage;
    private JobDispatcher $dispatcher;

    public function __construct(
        ?JobRepository $repository = null,
        ?TemporaryStorage $tempStorage = null,
        ?SecretStorage $secretStorage = null,
        ?JobDispatcher $dispatcher = null
    ) {
        $this->repository = $repository ?: new JobRepository();
        $this->tempStorage = $tempStorage ?: new TemporaryStorage();
        $this->secretStorage = $secretStorage ?: new SecretStorage( $this->tempStorage );
        $this->dispatcher = $dispatcher ?: new JobDispatcher();
    }

    /**
     * Configure and queue a job for background processing.
     *
     * @param string $jobUuid Job UUID
     * @param string $operation Split mode constant
     * @param array $config Configuration parameters (e.g. ['range' => '...', 'size' => 5])
     * @param string|null $password User provided password
     * @return Job The queued job instance
     * @throws Exception
     */
    public function configureAndQueue(
        string $jobUuid,
        string $operation,
        array $config,
        ?string $password = null,
        ?int $userId = null,
        bool $isAdmin = false
    ): Job {
        $job = $this->repository->getByUuid( $jobUuid );
        if ( ! $job ) {
            throw new Exception( __( 'Job record not found.', 'olama-pdf-tools' ), 404 );
        }

        if ( null !== $userId && $job->userId !== $userId && ! $isAdmin ) {
            throw new Exception( __( 'You do not have permission to queue this job.', 'olama-pdf-tools' ), 403 );
        }

        // A queued job is immutable; retries have their own controlled workflow.
        if ( JobStatus::UPLOADED !== $job->status ) {
            throw new Exception( __( 'Job is not in a customizable state.', 'olama-pdf-tools' ), 400 );
        }

        if ( $job->expiresAt && strtotime( $job->expiresAt ) <= time() ) {
            throw new Exception( __( 'This upload has expired. Upload the PDF again.', 'olama-pdf-tools' ), 410 );
        }

        $maxActive = (int) Settings::get( 'max_active_jobs_per_user' );
        $activeJobsCount = $this->repository->countActiveJobsForUser( $job->userId );
        if ( $activeJobsCount >= $maxActive ) {
            throw new Exception( sprintf( __( 'You have reached the limit of %d concurrent background processing jobs.', 'olama-pdf-tools' ), $maxActive ), 400 );
        }

        $dirs = $this->tempStorage->initializeJobDirectory( $jobUuid );
        $sourceFile = $dirs['source'] . DIRECTORY_SEPARATOR . 'source.pdf';

        if ( ! file_exists( $sourceFile ) ) {
            throw new Exception( __( 'Uploaded PDF file is missing.', 'olama-pdf-tools' ), 404 );
        }

        // Handle password checking and page count for encrypted PDFs
        if ( $job->isEncrypted ) {
            if ( empty( $password ) ) {
                throw new Exception( __( 'This PDF is encrypted. Enter its password before queueing the job.', 'olama-pdf-tools' ), 400 );
            }

            $commandBuilder = new QpdfCommandBuilder();
            $caps = QpdfCapabilities::get();
            if ( empty( $caps['password_file'] ) ) {
                throw new Exception( __( 'This QPDF installation cannot securely process encrypted PDFs.', 'olama-pdf-tools' ), 500 );
            }

            $passwordFile = $this->secretStorage->storePassword( $jobUuid, $password );
            
            // Validate password
            $checkCmd = $commandBuilder->checkPassword( $sourceFile, $passwordFile );
            $checkResult = QpdfRunner::run( $checkCmd );
            
            if ( ! $checkResult->isSuccess() ) {
                $this->secretStorage->deletePassword( $jobUuid );
                throw new Exception( __( 'The supplied password could not open this PDF.', 'olama-pdf-tools' ), 400 );
            }

            // Inspect page count now that we have the password
            $pageCmd = $commandBuilder->showPages( $sourceFile, $passwordFile );
            $pageResult = QpdfRunner::run( $pageCmd );
            
            if ( ! $pageResult->isSuccess() ) {
                $this->secretStorage->deletePassword( $jobUuid );
                throw new Exception( __( 'Corrupt encrypted PDF document.', 'olama-pdf-tools' ), 400 );
            }

            preg_match_all( '/^page\s+\d+:/mi', $pageResult->stdout, $matches );
            $pageCount = is_array( $matches[0] ) ? count( $matches[0] ) : 0;

            if ( $pageCount === 0 ) {
                $this->secretStorage->deletePassword( $jobUuid );
                throw new Exception( __( 'Could not determine page count for encrypted PDF.', 'olama-pdf-tools' ), 400 );
            }

            // Verify max page count
            $maxPages = (int) Settings::get( 'max_pages' );
            if ( $pageCount > $maxPages ) {
                $this->secretStorage->deletePassword( $jobUuid );
                throw new Exception( sprintf( __( 'The PDF exceeds the maximum allowed page count of %d pages.', 'olama-pdf-tools' ), $maxPages ), 400 );
            }

            $job->pageCount = $pageCount;
        }

        // Validate range configuration
        $maxOutputs = (int) Settings::get( 'max_output_files' );
        try {
            switch ( $operation ) {
            case SplitMode::EVERY_PAGE:
                if ( $job->pageCount > $maxOutputs ) {
                    throw new Exception( sprintf( __( 'This operation would create %d output files, exceeding the configured limit of %d.', 'olama-pdf-tools' ), $job->pageCount, $maxOutputs ), 400 );
                }
                break;

            case SplitMode::PAGE_GROUPS:
                $range = $config['range'] ?? '';
                PageRangeParser::parseGroups( $range, $job->pageCount, $maxOutputs );
                break;

            case SplitMode::EXTRACT_SELECTED:
                $range = $config['range'] ?? '';
                PageRangeParser::parseSingle( $range, $job->pageCount );
                break;

            case SplitMode::FIXED_SIZE:
                $chunkSize = isset( $config['size'] ) ? (int) $config['size'] : 0;
                if ( $chunkSize < 1 || $chunkSize > $job->pageCount ) {
                    throw new Exception( sprintf( __( 'Fixed split size must be between 1 and %d.', 'olama-pdf-tools' ), $job->pageCount ), 400 );
                }
                $expectedOutputs = (int) ceil( $job->pageCount / $chunkSize );
                if ( $expectedOutputs > $maxOutputs ) {
                    throw new Exception( sprintf( __( 'This operation would create %d output files, exceeding the configured limit of %d.', 'olama-pdf-tools' ), $expectedOutputs, $maxOutputs ), 400 );
                }
                break;

                default:
                    throw new Exception( __( 'Invalid PDF splitting operation.', 'olama-pdf-tools' ), 400 );
            }
        } catch ( \Throwable $e ) {
            if ( $job->isEncrypted ) {
                $this->secretStorage->deletePassword( $jobUuid );
            }
            throw $e;
        }

        // Update Job configuration
        $watermarkChoice=is_array($config['watermark']??null)?$config['watermark']:['choice'=>'none'];
        unset($config['watermark']);
        $config['watermark_snapshot']=(new WatermarkSnapshotService())->create($watermarkChoice,$jobUuid);
        $job->operation = $operation;
        $job->operationConfig = $config;
        $job->status = JobStatus::QUEUED;
        $job->stage = JobStage::NONE;
        $job->queuedAt = current_time( 'mysql', true );
        $job->expiresAt = null;
        $job->progressMessage = __( 'Job queued. Dispatching worker.', 'olama-pdf-tools' );

        // Publish the validated configuration before exposing the scheduler action.
        $queueSaveResult = $this->repository->saveQueuedWithinLimit( $job, $maxActive );
        if ( 'limit' === $queueSaveResult ) {
            $this->secretStorage->deletePassword( $jobUuid );
            throw new Exception( sprintf( __( 'You have reached the limit of %d concurrent background processing jobs.', 'olama-pdf-tools' ), $maxActive ), 400 );
        }
        if ( 'saved' !== $queueSaveResult ) {
            $this->secretStorage->deletePassword( $jobUuid );
            throw new Exception( __( 'Failed to queue PDF job in database.', 'olama-pdf-tools' ), 500 );
        }

        try {
            $actionId = $this->dispatcher->dispatch( $job );
            $job->schedulerActionId = $actionId;
            $this->repository->updateSchedulerActionId( (int) $job->id, $actionId );
        } catch ( \Throwable $e ) {
            $job->status = JobStatus::UPLOADED;
            $job->stage = JobStage::NONE;
            $job->queuedAt = null;
            $job->schedulerActionId = null;
            $job->progressMessage = __( 'Queue dispatch failed; the upload remains available.', 'olama-pdf-tools' );
            $job->expiresAt = gmdate( 'Y-m-d H:i:s', time() + ( (int) Settings::get( 'temp_file_retention' ) * 60 ) );
            $this->repository->save( $job );
            $this->secretStorage->deletePassword( $jobUuid );
            throw $e;
        }

        return $job;
    }
}
