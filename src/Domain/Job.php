<?php
declare(strict_types=1);

namespace Olama\PdfTools\Domain;

class Job {
    public ?int $id = null;
    public string $jobUuid;
    public int $userId;
    public string $sourceFilename;
    public int $sourceSize;
    public string $sourceHash;
    public int $pageCount;
    public bool $isEncrypted;
    public string $operation;
    public array $operationConfig;
    public string $status;
    public string $stage;
    public string $progressMessage = '';
    public int $outputCount = 0;
    public int $outputSize = 0;
    public ?string $schedulerActionId = null;
    public int $attemptCount = 0;
    public int $maxAttempts = 2;
    public ?string $lockToken = null;
    public ?string $lockAcquiredAt = null;
    public ?string $workerIdentifier = null;
    public ?string $workerStartedAt = null;
    public ?string $heartbeatAt = null;
    public int $queueWaitDuration = 0;
    public int $processingDuration = 0;
    public ?string $errorCode = null;
    public ?string $errorMessage = null;
    public string $createdAt;
    public ?string $queuedAt = null;
    public ?string $startedAt = null;
    public ?string $completedAt = null;
    public ?string $expiresAt = null;
    public ?string $stalledAt = null;
    public ?string $deletedAt = null;
    public string $updatedAt;

    public function __construct( array $data = [] ) {
        $this->fromArray( $data );
    }

    public function fromArray( array $data ): void {
        $this->id = isset( $data['id'] ) ? (int) $data['id'] : null;
        $this->jobUuid = $data['job_uuid'] ?? '';
        $this->userId = isset( $data['user_id'] ) ? (int) $data['user_id'] : 0;
        $this->sourceFilename = $data['source_filename'] ?? '';
        $this->sourceSize = isset( $data['source_size'] ) ? (int) $data['source_size'] : 0;
        $this->sourceHash = $data['source_hash'] ?? '';
        $this->pageCount = isset( $data['page_count'] ) ? (int) $data['page_count'] : 0;
        $this->isEncrypted = ! empty( $data['is_encrypted'] );
        $this->operation = $data['operation'] ?? '';
        
        $config = $data['operation_config'] ?? [];
        if ( is_string( $config ) ) {
            $decoded = json_decode( $config, true );
            $this->operationConfig = is_array( $decoded ) ? $decoded : [];
        } else {
            $this->operationConfig = is_array( $config ) ? $config : [];
        }

        $this->status = $data['status'] ?? JobStatus::UPLOADED;
        $this->stage = $data['stage'] ?? JobStage::NONE;
        $this->progressMessage = $data['progress_message'] ?? '';
        $this->outputCount = isset( $data['output_count'] ) ? (int) $data['output_count'] : 0;
        $this->outputSize = isset( $data['output_size'] ) ? (int) $data['output_size'] : 0;
        $this->schedulerActionId = $data['scheduler_action_id'] ?? null;
        $this->attemptCount = isset( $data['attempt_count'] ) ? (int) $data['attempt_count'] : 0;
        $this->maxAttempts = isset( $data['max_attempts'] ) ? (int) $data['max_attempts'] : 2;
        $this->lockToken = $data['lock_token'] ?? null;
        $this->lockAcquiredAt = $data['lock_acquired_at'] ?? null;
        $this->workerIdentifier = $data['worker_identifier'] ?? null;
        $this->workerStartedAt = $data['worker_started_at'] ?? null;
        $this->heartbeatAt = $data['heartbeat_at'] ?? null;
        $this->queueWaitDuration = isset( $data['queue_wait_duration'] ) ? (int) $data['queue_wait_duration'] : 0;
        $this->processingDuration = isset( $data['processing_duration'] ) ? (int) $data['processing_duration'] : 0;
        $this->errorCode = $data['error_code'] ?? null;
        $this->errorMessage = $data['error_message'] ?? null;
        $this->createdAt = $data['created_at'] ?? current_time( 'mysql', true );
        $this->queuedAt = $data['queued_at'] ?? null;
        $this->startedAt = $data['started_at'] ?? null;
        $this->completedAt = $data['completed_at'] ?? null;
        $this->expiresAt = $data['expires_at'] ?? null;
        $this->stalledAt = $data['stalled_at'] ?? null;
        $this->deletedAt = $data['deleted_at'] ?? null;
        $this->updatedAt = $data['updated_at'] ?? current_time( 'mysql', true );
    }

    public function toArray(): array {
        return [
            'id' => $this->id,
            'job_uuid' => $this->jobUuid,
            'user_id' => $this->userId,
            'source_filename' => $this->sourceFilename,
            'source_size' => $this->sourceSize,
            'source_hash' => $this->sourceHash,
            'page_count' => $this->pageCount,
            'is_encrypted' => $this->isEncrypted ? 1 : 0,
            'operation' => $this->operation,
            'operation_config' => json_encode( $this->operationConfig ),
            'status' => $this->status,
            'stage' => $this->stage,
            'progress_message' => $this->progressMessage,
            'output_count' => $this->outputCount,
            'output_size' => $this->outputSize,
            'scheduler_action_id' => $this->schedulerActionId,
            'attempt_count' => $this->attemptCount,
            'max_attempts' => $this->maxAttempts,
            'lock_token' => $this->lockToken,
            'lock_acquired_at' => $this->lockAcquiredAt,
            'worker_identifier' => $this->workerIdentifier,
            'worker_started_at' => $this->workerStartedAt,
            'heartbeat_at' => $this->heartbeatAt,
            'queue_wait_duration' => $this->queueWaitDuration,
            'processing_duration' => $this->processingDuration,
            'error_code' => $this->errorCode,
            'error_message' => $this->errorMessage,
            'created_at' => $this->createdAt,
            'queued_at' => $this->queuedAt,
            'started_at' => $this->startedAt,
            'completed_at' => $this->completedAt,
            'expires_at' => $this->expiresAt,
            'stalled_at' => $this->stalledAt,
            'deleted_at' => $this->deletedAt,
            'updated_at' => $this->updatedAt,
        ];
    }
}
