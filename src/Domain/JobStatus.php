<?php
declare(strict_types=1);

namespace Olama\PdfTools\Domain;

class JobStatus {
    public const UPLOADED   = 'uploaded';
    public const VALIDATING = 'validating';
    public const QUEUED     = 'queued';
    public const PROCESSING = 'processing';
    public const PACKAGING  = 'packaging';
    public const COMPLETED  = 'completed';
    
    // Failure & Terminal states
    public const FAILED     = 'failed';
    public const CANCELLED  = 'cancelled';
    public const EXPIRED    = 'expired';
    public const DELETED    = 'deleted';
    public const STALLED    = 'stalled';

    /**
     * Get all valid statuses.
     */
    public static function getAll(): array {
        return [
            self::UPLOADED,
            self::VALIDATING,
            self::QUEUED,
            self::PROCESSING,
            self::PACKAGING,
            self::COMPLETED,
            self::FAILED,
            self::CANCELLED,
            self::EXPIRED,
            self::DELETED,
            self::STALLED,
        ];
    }
}
