<?php
declare(strict_types=1);

namespace Olama\PdfTools\Domain;

final class BookProjectStatus {
    public const DRAFT = 'draft';
    public const MAPPING = 'mapping_in_progress';
    public const READY = 'ready';
    public const QUEUED = 'queued';
    public const PROCESSING = 'processing';
    public const COMPLETED = 'completed';
    public const COMPLETED_WARNINGS = 'completed_with_warnings';
    public const FAILED = 'failed';
    public const ARCHIVED = 'archived';
    public const DELETED = 'deleted';

    private const TRANSITIONS = [
        self::DRAFT => [ self::MAPPING, self::READY, self::ARCHIVED, self::DELETED ],
        self::MAPPING => [ self::DRAFT, self::READY, self::ARCHIVED, self::DELETED ],
        self::READY => [ self::DRAFT, self::MAPPING, self::QUEUED, self::ARCHIVED, self::DELETED ],
        self::QUEUED => [ self::PROCESSING, self::FAILED ],
        self::PROCESSING => [ self::COMPLETED, self::COMPLETED_WARNINGS, self::FAILED ],
        self::COMPLETED => [ self::MAPPING, self::READY, self::QUEUED, self::ARCHIVED, self::DELETED ],
        self::COMPLETED_WARNINGS => [ self::MAPPING, self::READY, self::QUEUED, self::ARCHIVED, self::DELETED ],
        self::FAILED => [ self::MAPPING, self::READY, self::QUEUED, self::ARCHIVED, self::DELETED ],
        self::ARCHIVED => [ self::DRAFT, self::MAPPING, self::READY, self::DELETED ],
        self::DELETED => [],
    ];

    public static function canTransition( string $from, string $to ): bool {
        return $from !== $to && in_array( $to, self::TRANSITIONS[ $from ] ?? [], true );
    }

    public static function isActive( string $status ): bool {
        return in_array( $status, [ self::QUEUED, self::PROCESSING ], true );
    }
}
