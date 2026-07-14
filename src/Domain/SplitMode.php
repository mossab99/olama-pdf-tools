<?php
declare(strict_types=1);

namespace Olama\PdfTools\Domain;

class SplitMode {
    public const EVERY_PAGE       = 'every_page';
    public const PAGE_GROUPS       = 'page_groups';
    public const EXTRACT_SELECTED = 'extract_selected';
    public const FIXED_SIZE       = 'fixed_size';

    public static function getAll(): array {
        return [
            self::EVERY_PAGE,
            self::PAGE_GROUPS,
            self::EXTRACT_SELECTED,
            self::FIXED_SIZE,
        ];
    }
}
