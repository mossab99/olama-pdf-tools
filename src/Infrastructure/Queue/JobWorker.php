<?php
declare(strict_types=1);

namespace Olama\PdfTools\Infrastructure\Queue;

use Exception;
use Olama\PdfTools\Domain\Job;
use Olama\PdfTools\Domain\JobStatus;
use Olama\PdfTools\Domain\JobStage;
use Olama\PdfTools\Domain\SplitMode;
use Olama\PdfTools\Domain\PageRangeParser;
use Olama\PdfTools\Infrastructure\JobRepository;
use Olama\PdfTools\Infrastructure\JobLock;
use Olama\PdfTools\Infrastructure\TemporaryStorage;
use Olama\PdfTools\Infrastructure\SecretStorage;
use Olama\PdfTools\Infrastructure\ZipService;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfCommandBuilder;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfRunner;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfCapabilities;
use Olama\PdfTools\Support\Settings;
use Olama\PdfTools\Support\ErrorCodes;
use Olama\PdfTools\Application\WatermarkProcessingService;

class JobWorker {
    private JobRepository $repository;
    private JobLock $lock;
    private TemporaryStorage $tempStorage;
    private SecretStorage $secretStorage;
    private ZipService $zipService;

    public function __construct(
        ?JobRepository $repository = null,
        ?JobLock $lock = null,
        ?TemporaryStorage $tempStorage = null,
        ?SecretStorage $secretStorage = null,
        ?ZipService $zipService = null
    ) {
        $this->repository = $repository ?: new JobRepository();
        $this->lock = $lock ?: new JobLock( $this->repository );
        $this->tempStorage = $tempStorage ?: new TemporaryStorage();
        $this->secretStorage = $secretStorage ?: new SecretStorage( $this->tempStorage );
        $this->zipService = $zipService ?: new ZipService();
    }

    /**
     * Entry point for Action Scheduler worker execution.
     */
    public function execute( string $jobUuid ): void {
        $startTime = microtime( true );
        $job = $this->repository->getByUuid( $jobUuid );
        if ( ! $job ) {
            return;
        }

        // 1. Check if job is already in a terminal/deleted/expired state
        if ( in_array( $job->status, [ JobStatus::COMPLETED, JobStatus::CANCELLED, JobStatus::EXPIRED, JobStatus::DELETED ], true ) ) {
            return;
        }

        $workerId = 'worker_' . getmypid() . '_' . uniqid();
        $lockToken = wp_generate_password( 32, false );

        // 2. Acquire Atomic Lock
        $staleLimit = max(
            (int) Settings::get( 'stale_threshold' ) * 60,
            (int) Settings::get( 'worker_timeout' ) + 60
        );
        if ( ! $this->lock->acquire( $job, $workerId, $lockToken, $staleLimit ) ) {
            // Lock failed, another worker is running this job
            return;
        }

        // Increment attempts count
        $job->attemptCount++;
        $job->workerStartedAt = current_time( 'mysql', true );
        $this->updateHeartbeat( $job, $lockToken, JobStage::LOCK_ACQUIRED, 'Worker acquired lock.' );

        try {
            $dirs = $this->tempStorage->initializeJobDirectory( $jobUuid );
            $sourceFile = $dirs['source'] . DIRECTORY_SEPARATOR . 'source.pdf';

            // Clean artifacts from a previous failed attempt only after this worker owns the lock.
            $this->deleteDirectoryContents( $dirs['staging'] );
            $this->deleteDirectoryContents( $dirs['output'] );
            $this->deleteDirectoryContents( $dirs['package'] );

            $stagingRoot=$dirs['staging'];
            $rawDir=$stagingRoot.DIRECTORY_SEPARATOR.'raw';
            $watermarkedDir=$stagingRoot.DIRECTORY_SEPARATOR.'watermarked';
            $layerDir=$stagingRoot.DIRECTORY_SEPARATOR.'layers';
            foreach([$rawDir,$watermarkedDir,$layerDir] as $dir)if(!is_dir($dir)&&!wp_mkdir_p($dir))throw new Exception(__('Failed to create private watermark staging.','olama-pdf-tools'),500);
            $processDirs=$dirs;$processDirs['staging']=$rawDir;

            // 3. Confirm source file exists
            if ( ! file_exists( $sourceFile ) ) {
                throw new Exception( __( 'Source PDF file has been deleted or is missing.', 'olama-pdf-tools' ), 404 );
            }

            // Retrieve temporary password if encrypted
            $password = $this->secretStorage->retrievePassword( $jobUuid );
            $passwordFilePath = null;

            if ( $job->isEncrypted && ! empty( $password ) ) {
                // If QPDF supports password-file, write it to a secret file
                $caps = QpdfCapabilities::get();
                if ( $caps['password_file'] ) {
                    $passwordFilePath = $this->secretStorage->getSecretFilePath( $jobUuid );
                }
            }

            // 4. Run QPDF processing
            $this->updateHeartbeat( $job, $lockToken, JobStage::QPDF_EXECUTING, 'Running QPDF command.' );

            $commandBuilder = new QpdfCommandBuilder();
            $generatedFiles = [];

            // Perform different operations
            switch ( $job->operation ) {
                case SplitMode::EVERY_PAGE:
                    $generatedFiles = $this->processEveryPage( $commandBuilder, $sourceFile, $job, $processDirs, $passwordFilePath, $password, $lockToken );
                    break;

                case SplitMode::PAGE_GROUPS:
                    $generatedFiles = $this->processPageGroups( $commandBuilder, $sourceFile, $job, $processDirs, $passwordFilePath, $password, $lockToken );
                    break;

                case SplitMode::EXTRACT_SELECTED:
                    $generatedFiles = $this->processExtractSelected( $commandBuilder, $sourceFile, $job, $processDirs, $passwordFilePath, $password, $lockToken );
                    break;

                case SplitMode::FIXED_SIZE:
                    $generatedFiles = $this->processFixedSize( $commandBuilder, $sourceFile, $job, $processDirs, $passwordFilePath, $password, $lockToken );
                    break;

                default:
                    throw new Exception( __( 'Unsupported PDF splitting operation.', 'olama-pdf-tools' ), 400 );
            }

            $expectedOutputCount = 1;
            if ( SplitMode::EVERY_PAGE === $job->operation ) {
                $expectedOutputCount = $job->pageCount;
            } elseif ( SplitMode::PAGE_GROUPS === $job->operation ) {
                $expectedOutputCount = count( PageRangeParser::parseGroups(
                    (string) ( $job->operationConfig['range'] ?? '' ),
                    $job->pageCount,
                    (int) Settings::get( 'max_output_files' )
                ) );
            } elseif ( SplitMode::FIXED_SIZE === $job->operation ) {
                $expectedOutputCount = (int) ceil( $job->pageCount / (int) ( $job->operationConfig['size'] ?? 1 ) );
            }

            if ( count( $generatedFiles ) !== $expectedOutputCount ) {
                throw new Exception( sprintf(
                    __( 'Output count mismatch. Expected %d files but generated %d.', 'olama-pdf-tools' ),
                    $expectedOutputCount,
                    count( $generatedFiles )
                ), 500 );
            }

            // 5. Verify outputs
            $this->updateHeartbeat( $job, $lockToken, JobStage::OUTPUTS_VERIFYING, 'Verifying outputs.' );
            if ( empty( $generatedFiles ) ) {
                throw new Exception( __( 'QPDF completed but no output files were generated.', 'olama-pdf-tools' ), 500 );
            }

            $totalOutputSize = 0;
            foreach ( $generatedFiles as $filePath ) {
                if ( ! file_exists( $filePath ) || filesize( $filePath ) === 0 ) {
                    throw new Exception( sprintf( __( 'Output file validation failed: %s is missing or empty.', 'olama-pdf-tools' ), basename( $filePath ) ), 500 );
                }
                $totalOutputSize += filesize( $filePath );
            }

            $snapshot=(array)($job->operationConfig['watermark_snapshot']??['enabled'=>false]);
            if(!empty($snapshot['enabled'])){
                $this->updateHeartbeat($job,$lockToken,JobStage::GENERATING_WATERMARK_LAYERS,__('Generating geometry-matched watermark layers.','olama-pdf-tools'));
                $final=[];$service=new WatermarkProcessingService();$count=count($generatedFiles);
                foreach($generatedFiles as $index=>$raw){$destination=$watermarkedDir.DIRECTORY_SEPARATOR.basename($raw);$this->updateHeartbeat($job,$lockToken,JobStage::APPLYING_WATERMARKS,sprintf(__('Watermarked %1$d of %2$d output files.','olama-pdf-tools'),$index,$count));$service->apply($raw,$destination,$snapshot,$jobUuid,$layerDir);$final[]=$destination;}
                $generatedFiles=$final;$this->updateHeartbeat($job,$lockToken,JobStage::VALIDATING_WATERMARKED_OUTPUTS,__('All watermarked outputs passed validation.','olama-pdf-tools'));
                $totalOutputSize=array_sum(array_map('filesize',$generatedFiles));
            }

            // 6. Build and validate ZIP package
            $this->updateHeartbeat( $job, $lockToken, JobStage::ZIP_PACKAGING, 'Packaging output ZIP.', JobStatus::PACKAGING );
            $zipPath = $dirs['package'] . DIRECTORY_SEPARATOR . 'archive.zip';
            $this->zipService->buildZip( $generatedFiles, $zipPath, $jobUuid );

            // 7. Atomic Publication: Move outputs to output folder and zip to package folder
            $this->updateHeartbeat( $job, $lockToken, JobStage::COMPLETING, 'Publishing final outputs.' );
            
            $publishedFiles = [];
            try {
                foreach ( $generatedFiles as $stagingPath ) {
                    $outputPath = $dirs['output'] . DIRECTORY_SEPARATOR . basename( $stagingPath );
                    if ( ! rename( $stagingPath, $outputPath ) ) {
                        throw new Exception( sprintf( __( 'Failed to publish output file: %s', 'olama-pdf-tools' ), basename( $stagingPath ) ), 500 );
                    }
                    $publishedFiles[] = $outputPath;
                }
            } catch ( \Throwable $publishError ) {
                foreach ( $publishedFiles as $publishedPath ) {
                    $stagingPath = $dirs['staging'] . DIRECTORY_SEPARATOR . basename( $publishedPath );
                    if ( is_file( $publishedPath ) ) {
                        @rename( $publishedPath, $stagingPath );
                    }
                }
                throw $publishError;
            }

            // Clean staging artifacts
            $this->deleteDirectoryContents( $dirs['staging'] );

            // Delete temporary secrets immediately
            $this->secretStorage->deletePassword( $jobUuid );

            // Update job details
            $job->outputCount = count( $publishedFiles );
            $job->outputSize = (int) $totalOutputSize;
            $job->completedAt = current_time( 'mysql', true );
            
            $nowTime = time();
            $retentionMinutes = (int) Settings::get( 'temp_file_retention' );
            $job->expiresAt = gmdate( 'Y-m-d H:i:s', $nowTime + ( $retentionMinutes * 60 ) );

            $elapsed = microtime( true ) - $startTime;
            $job->processingDuration = (int) ceil( $elapsed );
            
            if ( $job->queuedAt ) {
                $queueWait = strtotime( $job->startedAt ) - strtotime( $job->queuedAt );
                $job->queueWaitDuration = max( 0, (int) $queueWait );
            }

            $job->stage = JobStage::COMPLETED;
            $job->progressMessage = __( 'Job completed successfully.', 'olama-pdf-tools' );

            $this->lock->release( $job, $lockToken, JobStatus::COMPLETED );

        } catch ( \Throwable $e ) {
            if ( ! $this->lock->isOwned( $job, $lockToken ) ) {
                return;
            }
            // Handle failure path
            $this->secretStorage->deletePassword( $jobUuid );
            
            // Log details
            $job->errorCode = $e->getCode() === 400 || $e->getCode() === 404 || $e->getCode() === 403 ? ErrorCodes::INVALID_PAGE_RANGE : ErrorCodes::PROCESSING_FAILED;
            
            // Map incorrect password code specifically
            if ( stripos( $e->getMessage(), 'password' ) !== false || stripos( $e->getMessage(), 'incorrect' ) !== false ) {
                $job->errorCode = ErrorCodes::INCORRECT_PASSWORD;
                $job->errorMessage = __( 'The supplied password could not open this PDF.', 'olama-pdf-tools' );
            } else {
                $job->errorMessage = $e->getMessage();
            }

            $job->progressMessage = sprintf( __( 'Job failed: %s', 'olama-pdf-tools' ), $job->errorMessage );
            $job->expiresAt = gmdate( 'Y-m-d H:i:s', time() + ( (int) Settings::get( 'temp_file_retention' ) * 60 ) );

            // Staging cleanup
            if ( isset( $dirs['staging'] ) && is_dir( $dirs['staging'] ) ) {
                $this->deleteDirectoryContents( $dirs['staging'] );
            }
            if ( isset( $dirs['output'] ) && is_dir( $dirs['output'] ) ) {
                $this->deleteDirectoryContents( $dirs['output'] );
            }
            if ( isset( $dirs['package'] ) && is_dir( $dirs['package'] ) ) {
                $this->deleteDirectoryContents( $dirs['package'] );
            }

            $this->lock->release( $job, $lockToken, JobStatus::FAILED );
        }
    }

    /**
     * Update heartbeat and save job stage.
     */
    private function updateHeartbeat( Job $job, string $lockToken, string $stage, string $message, ?string $status = null ): void {
        if ( ! $this->lock->heartbeat( $job, $lockToken, $stage, $message, $status ) ) {
            throw new \RuntimeException( __( 'Worker lock was lost; processing was stopped.', 'olama-pdf-tools' ) );
        }
    }

    /**
     * Process Split Every Page.
     */
    private function processEveryPage( QpdfCommandBuilder $builder, string $sourceFile, Job $job, array $dirs, ?string $passwordFilePath, ?string $password, string $lockToken ): array {
        $caps = QpdfCapabilities::get();
        $generated = [];

        if ( $caps['split_pages'] ) {
            // Use QPDF native split pages: generates page-1.pdf, page-2.pdf, etc.
            $outPattern = $dirs['staging'] . DIRECTORY_SEPARATOR . 'page-%d.pdf';
            $cmd = $builder->splitEveryPage( $sourceFile, $outPattern, $passwordFilePath, $password );
            
            $result = QpdfRunner::run( $cmd, $password );
            if ( ! $result->isSuccess() ) {
                throw new Exception( $result->stderr ?: __( 'QPDF split execution failed.', 'olama-pdf-tools' ) );
            }

            // Rename to 3-digit padding (page-001.pdf)
            for ( $i = 1; $i <= $job->pageCount; $i++ ) {
                $origFile = $dirs['staging'] . DIRECTORY_SEPARATOR . "page-{$i}.pdf";
                $paddedFile = $dirs['staging'] . DIRECTORY_SEPARATOR . sprintf( 'page-%03d.pdf', $i );
                
                if ( file_exists( $origFile ) ) {
                    rename( $origFile, $paddedFile );
                    $generated[] = $paddedFile;
                }
            }
        } else {
            // Fallback loop extraction
            for ( $i = 1; $i <= $job->pageCount; $i++ ) {
                $outFile = $dirs['staging'] . DIRECTORY_SEPARATOR . sprintf( 'page-%03d.pdf', $i );
                $cmd = $builder->extractPages( $sourceFile, [ $i ], $outFile, $passwordFilePath, $password );
                
                $result = QpdfRunner::run( $cmd, $password );
                if ( ! $result->isSuccess() ) {
                    throw new Exception( sprintf( __( 'QPDF failed extracting page %d.', 'olama-pdf-tools' ), $i ) );
                }
                $generated[] = $outFile;
                $this->updateHeartbeat( $job, $lockToken, JobStage::QPDF_EXECUTING, sprintf( __( 'Processed page %d of %d.', 'olama-pdf-tools' ), $i, $job->pageCount ) );
            }
        }

        return $generated;
    }

    /**
     * Process custom Page Groups.
     */
    private function processPageGroups( QpdfCommandBuilder $builder, string $sourceFile, Job $job, array $dirs, ?string $passwordFilePath, ?string $password, string $lockToken ): array {
        $rangeInput = $job->operationConfig['range'] ?? '';
        $maxOutputs = (int) Settings::get( 'max_output_files' );
        
        $groups = PageRangeParser::parseGroups( $rangeInput, $job->pageCount, $maxOutputs );
        $generated = [];

        foreach ( $groups as $idx => $pages ) {
            $groupIndex = $idx + 1;
            
            // Name format: pages-001-003.pdf or pages-005.pdf
            if ( count( $pages ) === 1 ) {
                $filename = sprintf( 'pages-%03d.pdf', $pages[0] );
            } else {
                $filename = sprintf( 'pages-%03d-%03d.pdf', $pages[0], $pages[count( $pages ) - 1] );
            }

            $outputPath = $dirs['staging'] . DIRECTORY_SEPARATOR . $filename;
            $cmd = $builder->extractPages( $sourceFile, $pages, $outputPath, $passwordFilePath, $password );
            
            $result = QpdfRunner::run( $cmd, $password );
            if ( ! $result->isSuccess() ) {
                throw new Exception( sprintf( __( 'QPDF failed extracting group %d (%s).', 'olama-pdf-tools' ), $groupIndex, $filename ) );
            }
            $generated[] = $outputPath;
            $this->updateHeartbeat( $job, $lockToken, JobStage::QPDF_EXECUTING, sprintf( __( 'Processed group %d of %d.', 'olama-pdf-tools' ), $groupIndex, count( $groups ) ) );
        }

        return $generated;
    }

    /**
     * Process Extract Selected Pages into one PDF.
     */
    private function processExtractSelected( QpdfCommandBuilder $builder, string $sourceFile, Job $job, array $dirs, ?string $passwordFilePath, ?string $password, string $lockToken ): array {
        $rangeInput = $job->operationConfig['range'] ?? '';
        $pages = PageRangeParser::parseSingle( $rangeInput, $job->pageCount );
        
        $outputPath = $dirs['staging'] . DIRECTORY_SEPARATOR . 'extracted-pages.pdf';
        $cmd = $builder->extractPages( $sourceFile, $pages, $outputPath, $passwordFilePath, $password );
        
        $result = QpdfRunner::run( $cmd, $password );
        if ( ! $result->isSuccess() ) {
            throw new Exception( $result->stderr ?: __( 'QPDF extraction failed.', 'olama-pdf-tools' ) );
        }

        return [ $outputPath ];
    }

    /**
     * Process Split into Fixed-Size chunks.
     */
    private function processFixedSize( QpdfCommandBuilder $builder, string $sourceFile, Job $job, array $dirs, ?string $passwordFilePath, ?string $password, string $lockToken ): array {
        $chunkSize = (int) ( $job->operationConfig['size'] ?? 1 );
        if ( $chunkSize < 1 || $chunkSize > $job->pageCount ) {
            throw new Exception( __( 'Invalid fixed split size config.', 'olama-pdf-tools' ), 400 );
        }

        $caps = QpdfCapabilities::get();
        $generated = [];

        // Calculate chunk groups first for validation and naming consistency
        $groups = [];
        for ( $i = 1; $i <= $job->pageCount; $i += $chunkSize ) {
            $group = [];
            for ( $j = 0; $j < $chunkSize; $j++ ) {
                $page = $i + $j;
                if ( $page <= $job->pageCount ) {
                    $group[] = $page;
                }
            }
            $groups[] = $group;
        }

        if ( $caps['split_pages_n'] ) {
            // Use native QPDF split size: generates pages-1.pdf, pages-2.pdf, etc.
            $outPattern = $dirs['staging'] . DIRECTORY_SEPARATOR . 'pages-%d.pdf';
            $cmd = $builder->splitFixedSize( $sourceFile, $chunkSize, $outPattern, $passwordFilePath, $password );
            
            $result = QpdfRunner::run( $cmd, $password );
            if ( ! $result->isSuccess() ) {
                throw new Exception( $result->stderr ?: __( 'QPDF split fixed execution failed.', 'olama-pdf-tools' ) );
            }

            // Rename based on computed groups to expected pattern
            foreach ( $groups as $idx => $pages ) {
                $fileIndex = $idx + 1;
                $origFile = $dirs['staging'] . DIRECTORY_SEPARATOR . "pages-{$fileIndex}.pdf";
                
                if ( count( $pages ) === 1 ) {
                    $filename = sprintf( 'pages-%03d.pdf', $pages[0] );
                } else {
                    $filename = sprintf( 'pages-%03d-%03d.pdf', $pages[0], $pages[count( $pages ) - 1] );
                }
                
                $paddedFile = $dirs['staging'] . DIRECTORY_SEPARATOR . $filename;
                if ( file_exists( $origFile ) ) {
                    rename( $origFile, $paddedFile );
                    $generated[] = $paddedFile;
                }
            }
        } else {
            // Fallback loop extraction
            foreach ( $groups as $idx => $pages ) {
                if ( count( $pages ) === 1 ) {
                    $filename = sprintf( 'pages-%03d.pdf', $pages[0] );
                } else {
                    $filename = sprintf( 'pages-%03d-%03d.pdf', $pages[0], $pages[count( $pages ) - 1] );
                }

                $outputPath = $dirs['staging'] . DIRECTORY_SEPARATOR . $filename;
                $cmd = $builder->extractPages( $sourceFile, $pages, $outputPath, $passwordFilePath, $password );
                
                $result = QpdfRunner::run( $cmd, $password );
                if ( ! $result->isSuccess() ) {
                    throw new Exception( sprintf( __( 'QPDF failed extracting chunk %d (%s).', 'olama-pdf-tools' ), $idx + 1, $filename ) );
                }
                $generated[] = $outputPath;
                $this->updateHeartbeat( $job, $lockToken, JobStage::QPDF_EXECUTING, sprintf( __( 'Processed chunk %d of %d.', 'olama-pdf-tools' ), $idx + 1, count( $groups ) ) );
            }
        }

        return $generated;
    }

    /**
     * Delete all contents of a directory without removing the directory itself.
     */
    private function deleteDirectoryContents( string $dir ): void {
        if ( ! is_dir( $dir ) ) {
            return;
        }
        $files = array_diff( scandir( $dir ), [ '.', '..' ] );
        foreach ( $files as $file ) {
            $path = $dir . DIRECTORY_SEPARATOR . $file;
            if ( ! is_dir( $path ) ) {
                @unlink( $path );
            }
        }
    }
}
