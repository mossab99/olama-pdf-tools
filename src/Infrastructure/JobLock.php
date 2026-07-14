<?php
declare(strict_types=1);

namespace Olama\PdfTools\Infrastructure;

use Olama\PdfTools\Domain\Job;
use Olama\PdfTools\Domain\JobStatus;
use Olama\PdfTools\Domain\JobStage;

class JobLock {
    private JobRepository $repository;

    public function __construct( ?JobRepository $repository = null ) {
        $this->repository = $repository ?: new JobRepository();
    }

    /**
     * Acquire an atomic lock on a job.
     * Transitions status from queued -> processing.
     *
     * @param Job $job The job entity
     * @param string $workerId Identifier for this worker process
     * @param string $lockToken Random unique token for this specific lock run
     * @param int $staleLockSeconds Duration in seconds after which a lock is considered dead
     * @return bool True if lock acquired successfully
     */
    public function acquire( Job $job, string $workerId, string $lockToken, int $staleLockSeconds = 600 ): bool {
        global $wpdb;

        $tableName = $this->repository->getTableName();
        $now = current_time( 'mysql', true );
        $staleLimit = gmdate( 'Y-m-d H:i:s', time() - $staleLockSeconds );

        // Atomic update query
        $sql = "UPDATE {$tableName} 
                SET status = %s, 
                    stage = %s,
                    lock_token = %s, 
                    lock_acquired_at = %s, 
                    worker_identifier = %s, 
                    worker_started_at = %s, 
                    heartbeat_at = %s,
                    started_at = %s
                WHERE id = %d 
                  AND status = %s 
                  AND (lock_token IS NULL OR lock_acquired_at < %s)";

        $result = $wpdb->query( $wpdb->prepare(
            $sql,
            JobStatus::PROCESSING,
            JobStage::LOCK_ACQUIRED,
            $lockToken,
            $now,
            $workerId,
            $now,
            $now,
            $now,
            $job->id,
            JobStatus::QUEUED,
            $staleLimit
        ) );

        if ( $result === 1 ) {
            // Lock successfully acquired, update local job instance state
            $job->status = JobStatus::PROCESSING;
            $job->stage = JobStage::LOCK_ACQUIRED;
            $job->lockToken = $lockToken;
            $job->lockAcquiredAt = $now;
            $job->workerIdentifier = $workerId;
            $job->workerStartedAt = $now;
            $job->heartbeatAt = $now;
            $job->startedAt = $now;
            return true;
        }

        return false;
    }

    /**
     * Persist a heartbeat only while this worker still owns the lock.
     */
    public function heartbeat(
        Job $job,
        string $lockToken,
        string $stage,
        string $message,
        ?string $newStatus = null
    ): bool {
        global $wpdb;

        $now = current_time( 'mysql', true );
        $status = $newStatus ?: $job->status;
        $result = $wpdb->query( $wpdb->prepare(
            "UPDATE {$this->repository->getTableName()}
             SET status = %s, stage = %s, progress_message = %s, heartbeat_at = %s, updated_at = %s
             WHERE id = %d AND lock_token = %s AND status IN ('processing', 'packaging')",
            $status,
            $stage,
            $message,
            $now,
            $now,
            $job->id,
            $lockToken
        ) );

        if ( 0 === $result ) {
            $stored = $wpdb->get_row( $wpdb->prepare(
                "SELECT lock_token,status FROM {$this->repository->getTableName()} WHERE id = %d",
                $job->id
            ), ARRAY_A );
            if ( ! $stored || ! in_array( $stored['status'], [ JobStatus::PROCESSING, JobStatus::PACKAGING ], true ) || ! hash_equals( $lockToken, (string) $stored['lock_token'] ) ) return false;
        }

        if ( 1 === $result || 0 === $result ) {
            $job->status = $status;
            $job->stage = $stage;
            $job->progressMessage = $message;
            $job->heartbeatAt = $now;
            $job->updatedAt = $now;
            return true;
        }

        return false;
    }

    public function isOwned( Job $job, string $lockToken ): bool {
        global $wpdb;

        $storedToken = $wpdb->get_var( $wpdb->prepare(
            "SELECT lock_token FROM {$this->repository->getTableName()} WHERE id = %d",
            $job->id
        ) );

        return '' !== (string) $storedToken && hash_equals( $lockToken, (string) $storedToken );
    }

    /**
     * Release the lock, transitioning status/stage appropriately.
     */
    public function release( Job $job, string $lockToken, string $newStatus = JobStatus::COMPLETED ): bool {
        global $wpdb;

        $tableName = $this->repository->getTableName();
        $now = current_time( 'mysql', true );

        // Serialize metadata publication and unlock against stale/cancel operations.
        $wpdb->query( 'START TRANSACTION' );
        $storedToken = $wpdb->get_var( $wpdb->prepare(
            "SELECT lock_token FROM {$tableName} WHERE id = %d FOR UPDATE",
            $job->id
        ) );
        if ( ! hash_equals( $lockToken, (string) $storedToken ) ) {
            $wpdb->query( 'ROLLBACK' );
            return false;
        }

        if ( ! $this->repository->save( $job ) ) {
            $wpdb->query( 'ROLLBACK' );
            return false;
        }

        // Update status only if lock token matches
        $sql = "UPDATE {$tableName} 
                SET status = %s, 
                    lock_token = NULL, 
                    lock_acquired_at = NULL,
                    updated_at = %s
                WHERE id = %d AND lock_token = %s";

        $result = $wpdb->query( $wpdb->prepare(
            $sql,
            $newStatus,
            $now,
            $job->id,
            $lockToken
        ) );

        if ( $result === 1 ) {
            $wpdb->query( 'COMMIT' );
            $job->status = $newStatus;
            $job->lockToken = null;
            $job->lockAcquiredAt = null;
            return true;
        }

        $wpdb->query( 'ROLLBACK' );

        return false;
    }
}
