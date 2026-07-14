<?php
declare(strict_types=1);

namespace Olama\PdfTools\Application;

use Exception;
use Olama\PdfTools\Domain\Job;
use Olama\PdfTools\Domain\JobStatus;
use Olama\PdfTools\Infrastructure\JobRepository;
use Olama\PdfTools\Infrastructure\TemporaryStorage;
use Olama\PdfTools\Support\Settings;

class DownloadService {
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
     * Download a file securely.
     * Sets headers and streams contents directly, then exits.
     *
     * @param string $jobUuid Job UUID
     * @param string $filename The base file name to download (archive.zip or output-*.pdf)
     * @param int $userId Current user ID
     * @param bool $isAdmin Whether the user is admin (bypass ownership check)
     * @throws Exception
     */
    public function download( string $jobUuid, string $filename, int $userId, bool $isAdmin = false ): void {
        $job = $this->repository->getByUuid( $jobUuid );
        if ( ! $job ) {
            throw new Exception( __( 'Job record not found.', 'olama-pdf-tools' ), 404 );
        }

        // 1. Ownership & Admin Bypass
        if ( $job->userId !== $userId && ! $isAdmin ) {
            throw new Exception( __( 'You do not have permission to download outputs for this job.', 'olama-pdf-tools' ), 403 );
        }

        // 2. Job state check
        if ( $job->status !== JobStatus::COMPLETED ) {
            throw new Exception( __( 'The requested outputs are not ready.', 'olama-pdf-tools' ), 400 );
        }

        // 3. Expiration check
        if ( $job->expiresAt ) {
            $expiry = strtotime( $job->expiresAt );
            if ( $expiry < time() ) {
                throw new Exception( __( 'This job output has expired and was deleted.', 'olama-pdf-tools' ), 410 );
            }
        }

        $jobDir = $this->tempStorage->getJobDirectory( $jobUuid );
        $dirs = [
            'package' => $jobDir . DIRECTORY_SEPARATOR . 'package',
            'output'  => $jobDir . DIRECTORY_SEPARATOR . 'output',
        ];

        // Determine directory based on file requested
        if ( 'archive.zip' === $filename ) {
            $filePath = $dirs['package'] . DIRECTORY_SEPARATOR . 'archive.zip';
            $mimeType = 'application/zip';
            // Custom friendly name
            $downloadName = 'split-' . sanitize_file_name( $job->sourceFilename ) . '.zip';
        } else {
            // Must be a PDF file from output
            $filename = sanitize_file_name( $filename );
            if ( 'pdf' !== strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) ) ) {
                throw new Exception( __( 'Only PDF and ZIP downloads are allowed.', 'olama-pdf-tools' ), 400 );
            }
            $filePath = $dirs['output'] . DIRECTORY_SEPARATOR . $filename;
            $mimeType = 'application/pdf';
            $downloadName = $filename;
        }

        // 4. File existence check
        if ( ! file_exists( $filePath ) ) {
            throw new Exception( __( 'Requested file does not exist on the server.', 'olama-pdf-tools' ), 404 );
        }

        // 5. Path containment check
        if ( ! $this->tempStorage->verifyContainment( $filePath, $jobUuid ) ) {
            throw new Exception( __( 'Security violation: requested file is out of containment bounds.', 'olama-pdf-tools' ), 403 );
        }

        // Clear output buffering to prevent memory exhaustion
        while ( ob_get_level() ) {
            ob_end_clean();
        }

        $fileSize = filesize( $filePath );

        // Headers
        header( "Content-Type: {$mimeType}" );
        header( 'Content-Length: ' . $fileSize );
        
        $encodedName = rawurlencode( $downloadName );
        header( "Content-Disposition: attachment; filename=\"{$downloadName}\"; filename*=UTF-8''{$encodedName}" );
        
        header( 'Cache-Control: private, no-transform, no-store, must-revalidate' );
        header( 'Pragma: no-cache' );
        header( 'Expires: 0' );
        header( 'X-Content-Type-Options: nosniff' );

        // Stream file in chunks
        $handle = fopen( $filePath, 'rb' );
        $downloadCompleted = false;
        if ( $handle ) {
            while ( ! feof( $handle ) ) {
                $buffer = fread( $handle, 8192 );
                if ( false !== $buffer ) {
                    echo $buffer;
                }
                if ( connection_aborted() ) {
                    break;
                }
                flush();
            }
            $downloadCompleted = feof( $handle ) && ! connection_aborted();
            fclose( $handle );
        }

        // If delete immediately setting is active, trigger cleanup
        $deleteOnDownload = (bool) Settings::get( 'delete_immediately_after_zip' );
        if ( $deleteOnDownload && $downloadCompleted && 'archive.zip' === $filename ) {
            $this->tempStorage->deleteJobDirectory( $jobUuid );
            $job->status = JobStatus::DELETED;
            $job->deletedAt = current_time( 'mysql', true );
            $job->progressMessage = __( 'Files deleted immediately after download.', 'olama-pdf-tools' );
            $this->repository->save( $job );
        }

        exit;
    }
}
