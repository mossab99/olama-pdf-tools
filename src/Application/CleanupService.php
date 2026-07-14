<?php
declare(strict_types=1);

namespace Olama\PdfTools\Application;

use Exception;
use Olama\PdfTools\Domain\JobStatus;
use Olama\PdfTools\Infrastructure\JobRepository;
use Olama\PdfTools\Infrastructure\TemporaryStorage;
use Olama\PdfTools\Support\Settings;

class CleanupService {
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
     * Run automatic cleanup of expired jobs.
     */
    public function runScheduledCleanup(): int {
        $expiredJobs = $this->repository->findExpiredJobs();
        $cleanedCount = 0;

        foreach ( $expiredJobs as $job ) {
            if ( $this->hasActiveDriveSync( $job->jobUuid ) ) continue;
            // Skip jobs that have active locks or fresh heartbeats (just in case)
            if ( ! empty( $job->lockToken ) ) {
                $staleSeconds = (int) Settings::get( 'stale_threshold' ) * 60;
                if ( $job->heartbeatAt && ( time() - strtotime( $job->heartbeatAt ) ) < $staleSeconds ) {
                    continue; 
                }
            }

            try {
                // Delete job files
                $this->tempStorage->deleteJobDirectory( $job->jobUuid );

                // Transition status
                $job->status = JobStatus::EXPIRED;
                $job->progressMessage = __( 'Temporary files cleaned up after retention expiry.', 'olama-pdf-tools' );
                $this->repository->save( $job );
                
                $cleanedCount++;
            } catch ( \Throwable $e ) {
                // Log warning but continue
            }
        }

        return $cleanedCount;
    }

    /**
     * Delete all job files immediately on user request (user deleting their temporary job files).
     */
    public function forceDeleteJobFiles( string $jobUuid, int $userId, bool $isAdmin = false ): void {
        $job = $this->repository->getByUuid( $jobUuid );
        if ( ! $job ) {
            throw new Exception( __( 'Job not found.', 'olama-pdf-tools' ), 404 );
        }

        if ( $job->userId !== $userId && ! $isAdmin ) {
            throw new Exception( __( 'Permission denied.', 'olama-pdf-tools' ), 403 );
        }

        if ( in_array( $job->status, [ JobStatus::QUEUED, JobStatus::PROCESSING, JobStatus::PACKAGING ], true ) ) {
            throw new Exception( __( 'Active job files cannot be deleted. Cancel the queued job or wait for processing to finish.', 'olama-pdf-tools' ), 409 );
        }
        if ( $this->hasActiveDriveSync( $jobUuid ) ) {
            throw new Exception( __( 'Files cannot be deleted while Google Drive synchronization is active.', 'olama-pdf-tools' ), 409 );
        }

        $this->tempStorage->deleteJobDirectory( $jobUuid );

        $job->status = JobStatus::DELETED;
        $job->deletedAt = current_time( 'mysql', true );
        $job->expiresAt = null;
        $job->progressMessage = __( 'Files deleted manually by user.', 'olama-pdf-tools' );
        
        $this->repository->save( $job );
    }

    /**
     * Scan for orphan directories in the temporary storage root and delete them.
     */
    public function purgeOrphans(): int {
        $tempRoot = $this->tempStorage->getRootPath();
        if ( ! is_dir( $tempRoot ) ) {
            return 0;
        }

        $items = array_diff( scandir( $tempRoot ), [ '.', '..' ] );
        $purgedCount = 0;

        foreach ( $items as $item ) {
            $dirPath = $tempRoot . DIRECTORY_SEPARATOR . $item;
            if ( ! is_dir( $dirPath ) ) {
                continue;
            }

            // Verify UUID pattern for safety
            if ( ! preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $item ) ) {
                continue; // Not a job uuid directory, ignore
            }

            // Preview artifacts use their configured short retention; other fresh directories keep the upload guard.
            $stat = stat( $dirPath );
            $previewMarker=$dirPath.DIRECTORY_SEPARATOR.'.watermark-preview';
            $freshSeconds=is_file($previewMarker)?max(300,(int)Settings::get('watermark_preview_retention')*MINUTE_IN_SECONDS):600;
            if ( $stat && ( time() - $stat['mtime'] ) < $freshSeconds ) {
                continue;
            }

            $job = $this->repository->getByUuid( $item );

            // Purge if:
            // 1. Job record doesn't exist in DB
            // 2. Job is already logically deleted or expired.
            // Failed/stalled sources remain until their explicit retention expiry so retry works.
            if ( ! $job || in_array( $job->status, [ JobStatus::DELETED, JobStatus::EXPIRED ], true ) ) {
                $this->tempStorage->deleteJobDirectory( $item );
                $purgedCount++;
            }
        }

        return $purgedCount;
    }

    /**
     * Purge historical metadata rows from DB that exceed the history retention limit.
     */
    public function purgeOldHistory(): int {
        global $wpdb;
        $historyDays = (int) Settings::get( 'history_retention' );
        $tableName = $this->repository->getTableName();
        $dateLimit = gmdate( 'Y-m-d H:i:s', time() - ( $historyDays * DAY_IN_SECONDS ) );

        // Delete metadata records older than retention
        $sql = "DELETE FROM {$tableName} 
                WHERE created_at <= %s 
                  AND status IN ('expired', 'deleted', 'failed', 'cancelled')";

        return (int) $wpdb->query( $wpdb->prepare( $sql, $dateLimit ) );
    }

    private function hasActiveDriveSync( string $jobUuid ): bool {
        global $wpdb;
        $table=$wpdb->prefix.'olama_pdf_drive_syncs';
        return (bool)$wpdb->get_var($wpdb->prepare("SELECT 1 FROM {$table} WHERE job_uuid=%s AND status IN ('queued','processing','retrying') LIMIT 1",$jobUuid));
    }
}
