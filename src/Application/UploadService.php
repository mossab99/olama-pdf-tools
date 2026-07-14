<?php
declare(strict_types=1);

namespace Olama\PdfTools\Application;

use Exception;
use Olama\PdfTools\Domain\Job;
use Olama\PdfTools\Domain\JobStatus;
use Olama\PdfTools\Domain\JobStage;
use Olama\PdfTools\Infrastructure\JobRepository;
use Olama\PdfTools\Infrastructure\TemporaryStorage;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfCommandBuilder;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfRunner;
use Olama\PdfTools\Support\Settings;
use Olama\PdfTools\Support\ErrorCodes;

class UploadService {
    private JobRepository $repository;
    private TemporaryStorage $tempStorage;

    public function __construct(
        ?JobRepository $repository = null,
        ?TemporaryStorage $tempStorage = null
    ) {
        $this->repository = $repository ?: new JobRepository();
        $this->tempStorage = $tempStorage ?: new TemporaryStorage();
    }

    /**
     * Inspect and store an uploaded PDF file.
     *
     * @param array $fileData The element from $_FILES (e.g. $_FILES['file'])
     * @param int $userId Current user ID
     * @return array Metadata about the inspected upload
     * @throws Exception
     */
    public function processUpload( array $fileData, int $userId ): array {
        // 1. Basic PHP upload error checks
        if ( ! isset( $fileData['error'] ) || UPLOAD_ERR_OK !== $fileData['error'] ) {
            $error = (int) ( $fileData['error'] ?? UPLOAD_ERR_NO_FILE );
            $message = match ( $error ) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => __( 'The PDF exceeds the web server upload limit. Increase upload_max_filesize and post_max_size, then try again.', 'olama-pdf-tools' ),
                UPLOAD_ERR_PARTIAL => __( 'The PDF upload was interrupted before it completed. Please retry.', 'olama-pdf-tools' ),
                UPLOAD_ERR_NO_TMP_DIR => __( 'The server upload temporary directory is unavailable.', 'olama-pdf-tools' ),
                UPLOAD_ERR_CANT_WRITE => __( 'The server could not write the uploaded PDF to temporary storage.', 'olama-pdf-tools' ),
                UPLOAD_ERR_EXTENSION => __( 'A server extension stopped the PDF upload.', 'olama-pdf-tools' ),
                default => __( 'No PDF was received by the server. Check the PHP and web-server request size limits.', 'olama-pdf-tools' ),
            };
            throw new Exception( $message, in_array( $error, [ UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE ], true ) ? 413 : 400 );
        }

        $tmpPath = $fileData['tmp_name'];
        if ( ! is_uploaded_file( $tmpPath ) ) {
            throw new Exception( __( 'Invalid uploaded file source.', 'olama-pdf-tools' ), 400 );
        }

        // 2. Size limit checks
        $fileSize = (int) $fileData['size'];
        $maxSize = Settings::getEffectiveMaxUploadSizeBytes();
        if ( $fileSize > $maxSize ) {
            throw new Exception( __( 'The uploaded file exceeds the effective plugin or server upload limit.', 'olama-pdf-tools' ), 413 );
        }

        // 3. User active jobs limit checks
        $maxActive = (int) Settings::get( 'max_active_jobs_per_user' );
        $activeJobsCount = $this->repository->countReservedJobsForUser( $userId );

        if ( $activeJobsCount >= $maxActive ) {
            throw new Exception( sprintf( __( 'You have reached the limit of %d concurrent background processing jobs.', 'olama-pdf-tools' ), $maxActive ), 400 );
        }

        // 4. File MIME type verification using finfo
        if ( ! function_exists( 'finfo_open' ) ) {
            // Soft fallback to WP file validation if finfo is missing
            $wpFileType = wp_check_filetype( $fileData['name'] );
            if ( 'pdf' !== $wpFileType['ext'] || 'application/pdf' !== $wpFileType['type'] ) {
                throw new Exception( __( 'The selected file is not a valid PDF document.', 'olama-pdf-tools' ), 400 );
            }
        } else {
            $finfo = finfo_open( FILEINFO_MIME_TYPE );
            $mime = finfo_file( $finfo, $tmpPath );
            finfo_close( $finfo );
            
            if ( 'application/pdf' !== $mime ) {
                throw new Exception( __( 'The selected file is not a valid PDF document.', 'olama-pdf-tools' ), 400 );
            }
        }

        // 5. Verify PDF magic signature (%PDF)
        $handle = fopen( $tmpPath, 'rb' );
        if ( ! $handle ) {
            throw new Exception( __( 'Failed to read uploaded file contents.', 'olama-pdf-tools' ), 500 );
        }
        $header = fread( $handle, 4 );
        fclose( $handle );

        if ( '%PDF' !== $header ) {
            throw new Exception( __( 'The selected file is not a valid PDF document.', 'olama-pdf-tools' ), 400 );
        }

        // Generate job UUID
        $jobUuid = wp_generate_uuid4();
        if ( ! $jobUuid ) {
            $jobUuid = md5( uniqid( (string) rand(), true ) );
        }

        // Initialize temporary storage folders
        $dirs = $this->tempStorage->initializeJobDirectory( $jobUuid );
        $destPath = $dirs['source'] . DIRECTORY_SEPARATOR . 'source.pdf';

        if ( ! move_uploaded_file( $tmpPath, $destPath ) ) {
            throw new Exception( __( 'Failed to save PDF to secure temporary storage.', 'olama-pdf-tools' ), 500 );
        }

        // Generate SHA-256 hash of the file
        $sha256 = hash_file( 'sha256', $destPath );
        if ( false === $sha256 ) {
            $sha256 = '';
        }

        // 6. QPDF PDF Validation & Inspection
        $commandBuilder = new QpdfCommandBuilder();
        
        // 6.1 Check Encryption Status first
        $encCmd = $commandBuilder->showEncryption( $destPath );
        $encResult = QpdfRunner::run( $encCmd );

        if ( ! $encResult->isSuccess() ) {
            $this->tempStorage->deleteJobDirectory( $jobUuid );
            throw new Exception( __( 'The PDF could not be inspected by the processing engine.', 'olama-pdf-tools' ), 400 );
        }
        
        $isEncrypted = false;
        if ( $encResult->isSuccess() && stripos( $encResult->stdout, 'not encrypted' ) === false ) {
            $isEncrypted = true;
        }

        $pageCount = 0;
        if ( ! $isEncrypted ) {
            // 6.2 Get page count if not encrypted
            $pageCmd = $commandBuilder->showPages( $destPath );
            $pageResult = QpdfRunner::run( $pageCmd );
            
            if ( ! $pageResult->isSuccess() ) {
                @unlink( $destPath );
                $this->tempStorage->deleteJobDirectory( $jobUuid );
                throw new Exception( __( 'The PDF is corrupt or rejected by the processing engine.', 'olama-pdf-tools' ), 400 );
            }

            // Count occurrences of "page X:" in stdout
            preg_match_all( '/^page\s+\d+:/mi', $pageResult->stdout, $matches );
            $pageCount = is_array( $matches[0] ) ? count( $matches[0] ) : 0;

            if ( $pageCount === 0 ) {
                @unlink( $destPath );
                $this->tempStorage->deleteJobDirectory( $jobUuid );
                throw new Exception( __( 'Could not determine page count. The PDF may be empty.', 'olama-pdf-tools' ), 400 );
            }

            // Verify max page count
            $maxPages = (int) Settings::get( 'max_pages' );
            if ( $pageCount > $maxPages ) {
                @unlink( $destPath );
                $this->tempStorage->deleteJobDirectory( $jobUuid );
                throw new Exception( sprintf( __( 'The PDF exceeds the maximum allowed page count of %d pages.', 'olama-pdf-tools' ), $maxPages ), 400 );
            }
        }

        // Create initial UPLOADED job record in db
        $job = new Job();
        $job->jobUuid = $jobUuid;
        $job->userId = $userId;
        $job->sourceFilename = sanitize_file_name( $fileData['name'] );
        $job->sourceSize = $fileSize;
        $job->sourceHash = $sha256;
        $job->pageCount = $pageCount;
        $job->isEncrypted = $isEncrypted;
        $job->status = JobStatus::UPLOADED;
        $job->stage = JobStage::NONE;
        $job->progressMessage = __( 'PDF uploaded and inspected.', 'olama-pdf-tools' );
        $retentionMinutes = (int) Settings::get( 'temp_file_retention' );
        $job->expiresAt = gmdate( 'Y-m-d H:i:s', time() + ( $retentionMinutes * 60 ) );
        
        if ( ! $this->repository->save( $job ) ) {
            @unlink( $destPath );
            $this->tempStorage->deleteJobDirectory( $jobUuid );
            throw new Exception( __( 'Failed to save job metadata to the database.', 'olama-pdf-tools' ), 500 );
        }

        return [
            'job_uuid'     => $jobUuid,
            'page_count'   => $pageCount,
            'is_encrypted' => $isEncrypted,
            'filename'     => $job->sourceFilename,
            'filesize'     => $job->sourceSize,
        ];
    }
}
