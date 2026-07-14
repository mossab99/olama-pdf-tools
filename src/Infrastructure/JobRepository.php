<?php
declare(strict_types=1);

namespace Olama\PdfTools\Infrastructure;

use Olama\PdfTools\Domain\Job;

class JobRepository {
    private string $tableName;

    public function __construct() {
        global $wpdb;
        $this->tableName = $wpdb->prefix . 'olama_pdf_jobs';
    }

    /**
     * Get job table name.
     */
    public function getTableName(): string {
        return $this->tableName;
    }

    /**
     * Find job by ID.
     */
    public function getById( int $id ): ?Job {
        global $wpdb;
        $row = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM {$this->tableName} WHERE id = %d", $id ),
            ARRAY_A
        );
        return $row ? new Job( $row ) : null;
    }

    /**
     * Find job by UUID.
     */
    public function getByUuid( string $uuid ): ?Job {
        global $wpdb;
        $row = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM {$this->tableName} WHERE job_uuid = %s", $uuid ),
            ARRAY_A
        );
        return $row ? new Job( $row ) : null;
    }

    /**
     * Find job by Scheduler Action ID.
     */
    public function getByActionId( int $actionId ): ?Job {
        global $wpdb;
        $row = $wpdb->get_row(
            $wpdb->prepare( "SELECT * FROM {$this->tableName} WHERE scheduler_action_id = %d", $actionId ),
            ARRAY_A
        );
        return $row ? new Job( $row ) : null;
    }

    /**
     * Save a job entity (handles insert or update).
     */
    public function save( Job $job ): bool {
        if ( null === $job->id ) {
            return $this->insert( $job );
        }
        return $this->update( $job );
    }

    /**
     * Count jobs that currently consume a processing slot.
     */
    public function countActiveJobsForUser( int $userId ): int {
        global $wpdb;

        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->tableName} WHERE user_id = %d AND status IN ('queued', 'processing', 'packaging')",
            $userId
        ) );
    }

    /**
     * Count active jobs plus unexpired uploads that reserve temporary storage.
     */
    public function countReservedJobsForUser( int $userId ): int {
        global $wpdb;

        $now = current_time( 'mysql', true );
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$this->tableName}
             WHERE user_id = %d
               AND (status IN ('queued', 'processing', 'packaging')
                    OR (status = 'uploaded' AND (expires_at IS NULL OR expires_at > %s)))",
            $userId,
            $now
        ) );
    }

    /**
     * Atomically save a queued job while enforcing the per-user processing limit.
     *
     * @return string One of: saved, limit, error.
     */
    public function saveQueuedWithinLimit( Job $job, int $maxActive ): string {
        global $wpdb;

        $wpdb->query( 'START TRANSACTION' );
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT id, status FROM {$this->tableName} WHERE user_id = %d FOR UPDATE",
            $job->userId
        ), ARRAY_A );

        $activeCount = 0;
        foreach ( is_array( $rows ) ? $rows : [] as $row ) {
            if ( in_array( $row['status'], [ 'queued', 'processing', 'packaging' ], true ) ) {
                $activeCount++;
            }
        }

        if ( $activeCount >= $maxActive ) {
            $wpdb->query( 'ROLLBACK' );
            return 'limit';
        }

        if ( ! $this->save( $job ) ) {
            $wpdb->query( 'ROLLBACK' );
            return 'error';
        }

        $wpdb->query( 'COMMIT' );
        return 'saved';
    }

    /**
     * Store the scheduler ID without overwriting status changes made by a fast worker.
     */
    public function updateSchedulerActionId( int $jobId, ?string $actionId ): bool {
        global $wpdb;

        return false !== $wpdb->update(
            $this->tableName,
            [ 'scheduler_action_id' => $actionId, 'updated_at' => current_time( 'mysql', true ) ],
            [ 'id' => $jobId ]
        );
    }

    /**
     * Cancel only if the worker has not atomically claimed the queued job.
     */
    public function cancelIfQueued( Job $job, string $message, string $expiresAt ): bool {
        global $wpdb;

        $now = current_time( 'mysql', true );
        $result = $wpdb->query( $wpdb->prepare(
            "UPDATE {$this->tableName}
             SET status = 'cancelled', progress_message = %s, expires_at = %s,
                 lock_token = NULL, lock_acquired_at = NULL, updated_at = %s
             WHERE id = %d AND status = 'queued' AND lock_token IS NULL",
            $message,
            $expiresAt,
            $now,
            $job->id
        ) );

        return 1 === $result;
    }

    /**
     * Mark a stale job only if it has not changed since it was selected.
     */
    public function markStalledIfUnchanged( Job $job, string $message, string $expiresAt ): bool {
        global $wpdb;

        $now = current_time( 'mysql', true );
        $result = $wpdb->query( $wpdb->prepare(
            "UPDATE {$this->tableName}
             SET status = 'stalled', progress_message = %s, stalled_at = %s,
                 expires_at = %s, lock_token = NULL, lock_acquired_at = NULL, updated_at = %s
             WHERE id = %d AND status = %s AND updated_at = %s",
            $message,
            $now,
            $expiresAt,
            $now,
            $job->id,
            $job->status,
            $job->updatedAt
        ) );

        return 1 === $result;
    }

    /**
     * Insert a new job.
     */
    private function insert( Job $job ): bool {
        global $wpdb;
        $job->createdAt = current_time( 'mysql', true );
        $job->updatedAt = current_time( 'mysql', true );
        
        $data = $job->toArray();
        unset( $data['id'] );
        foreach ( $data as $key => $val ) {
            if ( null === $val ) {
                unset( $data[ $key ] );
            }
        }

        $inserted = $wpdb->insert( $this->tableName, $data );
        if ( $inserted ) {
            $job->id = (int) $wpdb->insert_id;
            return true;
        }
        return false;
    }

    /**
     * Update an existing job.
     */
    private function update( Job $job ): bool {
        global $wpdb;
        $job->updatedAt = current_time( 'mysql', true );

        $data = $job->toArray();
        $id = $job->id;
        unset( $data['id'] );
        foreach ( $data as $key => $val ) {
            if ( null === $val ) {
                unset( $data[ $key ] );
            }
        }

        $updated = $wpdb->update(
            $this->tableName,
            $data,
            [ 'id' => $id ]
        );

        return false !== $updated;
    }

    /**
     * Get list of jobs matching filters.
     */
    public function listJobs( array $filters = [], int $limit = 10, int $offset = 0 ): array {
        global $wpdb;
        
        list( $whereClause, $params ) = $this->buildWhereClause( $filters );
        
        $sql = "SELECT * FROM {$this->tableName} {$whereClause} ORDER BY created_at DESC LIMIT %d OFFSET %d";
        $params[] = $limit;
        $params[] = $offset;

        $preparedSql = $wpdb->prepare( $sql, ...$params );
        $rows = $wpdb->get_results( $preparedSql, ARRAY_A );

        $jobs = [];
        if ( is_array( $rows ) ) {
            foreach ( $rows as $row ) {
                $jobs[] = new Job( $row );
            }
        }
        return $jobs;
    }

    /**
     * Count total jobs matching filters.
     */
    public function countJobs( array $filters = [] ): int {
        global $wpdb;

        list( $whereClause, $params ) = $this->buildWhereClause( $filters );

        $sql = "SELECT COUNT(*) FROM {$this->tableName} {$whereClause}";
        
        if ( ! empty( $params ) ) {
            $preparedSql = $wpdb->prepare( $sql, ...$params );
            return (int) $wpdb->get_var( $preparedSql );
        }

        return (int) $wpdb->get_var( $sql );
    }

    /**
     * Find jobs stuck in active states (queued, processing, packaging) past the stale threshold.
     */
    public function findStaleJobs( int $thresholdSeconds ): array {
        global $wpdb;
        $thresholdTime = gmdate( 'Y-m-d H:i:s', time() - $thresholdSeconds );

        $sql = "SELECT * FROM {$this->tableName} 
                WHERE status IN ('queued', 'processing', 'packaging') 
                  AND (heartbeat_at < %s OR (heartbeat_at IS NULL AND worker_started_at < %s) OR (worker_started_at IS NULL AND queued_at < %s))
                  AND status != 'stalled'";

        $rows = $wpdb->get_results(
            $wpdb->prepare( $sql, $thresholdTime, $thresholdTime, $thresholdTime ),
            ARRAY_A
        );

        $jobs = [];
        if ( is_array( $rows ) ) {
            foreach ( $rows as $row ) {
                $jobs[] = new Job( $row );
            }
        }
        return $jobs;
    }

    /**
     * Find completed or failed/stalled/cancelled jobs whose retention periods have expired.
     */
    public function findExpiredJobs(): array {
        global $wpdb;
        $now = current_time( 'mysql', true );

        $sql = "SELECT * FROM {$this->tableName} 
                WHERE expires_at IS NOT NULL 
                  AND expires_at <= %s 
                  AND status NOT IN ('expired', 'deleted')";

        $rows = $wpdb->get_results(
            $wpdb->prepare( $sql, $now ),
            ARRAY_A
        );

        $jobs = [];
        if ( is_array( $rows ) ) {
            foreach ( $rows as $row ) {
                $jobs[] = new Job( $row );
            }
        }
        return $jobs;
    }

    /**
     * Helper to build WHERE clause from filter keys.
     */
    private function buildWhereClause( array $filters ): array {
        global $wpdb;
        $conditions = [];
        $params = [];

        // Exclude logically deleted jobs by default, unless explicitly requested
        if ( ! isset( $filters['include_deleted'] ) || ! $filters['include_deleted'] ) {
            $conditions[] = "status != 'deleted'";
        }

        if ( isset( $filters['user_id'] ) ) {
            $conditions[] = "user_id = %d";
            $params[] = (int) $filters['user_id'];
        }

        if ( ! empty( $filters['status'] ) ) {
            $conditions[] = "status = %s";
            $params[] = $filters['status'];
        }

        if ( ! empty( $filters['operation'] ) ) {
            $conditions[] = "operation = %s";
            $params[] = $filters['operation'];
        }

        if ( ! empty( $filters['search'] ) ) {
            $conditions[] = "source_filename LIKE %s";
            $params[] = '%' . $wpdb->esc_like( $filters['search'] ) . '%';
        }

        $whereClause = '';
        if ( ! empty( $conditions ) ) {
            $whereClause = 'WHERE ' . implode( ' AND ', $conditions );
        }

        return [ $whereClause, $params ];
    }
}
