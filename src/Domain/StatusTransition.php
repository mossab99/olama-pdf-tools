<?php
declare(strict_types=1);

namespace Olama\PdfTools\Domain;

class StatusTransition {
    private static array $validTransitions = [
        JobStatus::UPLOADED => [
            JobStatus::VALIDATING,
            // Configuration is validated synchronously before the job is queued.
            JobStatus::QUEUED,
        ],
        JobStatus::VALIDATING => [
            JobStatus::QUEUED,
            JobStatus::FAILED,
        ],
        JobStatus::QUEUED => [
            JobStatus::PROCESSING,
            JobStatus::CANCELLED,
            JobStatus::FAILED,
        ],
        JobStatus::PROCESSING => [
            JobStatus::PACKAGING,
            JobStatus::FAILED,
        ],
        JobStatus::PACKAGING => [
            JobStatus::COMPLETED,
            JobStatus::FAILED,
        ],
        JobStatus::COMPLETED => [
            JobStatus::EXPIRED,
            JobStatus::DELETED,
        ],
        JobStatus::FAILED => [
            JobStatus::QUEUED, // Retry failed
            JobStatus::DELETED,
        ],
        JobStatus::CANCELLED => [
            JobStatus::DELETED,
        ],
        JobStatus::STALLED => [
            JobStatus::QUEUED, // Retry stalled
            JobStatus::DELETED,
        ],
        JobStatus::EXPIRED => [
            JobStatus::DELETED,
        ],
        JobStatus::DELETED => [], // Terminal, no transitions
    ];

    /**
     * Check if a status transition is allowed.
     */
    public static function isValid( string $from, string $to ): bool {
        if ( $from === $to ) {
            return false;
        }

        if ( ! isset( self::$validTransitions[$from] ) ) {
            return false;
        }

        return in_array( $to, self::$validTransitions[$from], true );
    }
}
