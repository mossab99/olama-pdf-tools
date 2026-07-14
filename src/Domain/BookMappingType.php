<?php
declare(strict_types=1);

namespace Olama\PdfTools\Domain;

final class BookMappingType {
    public const LESSON = 'lesson';
    public const UNIT_INTRODUCTION = 'unit_introduction';
    public const UNIT_REVIEW = 'unit_review';
    public const SEMESTER_REVIEW = 'semester_review';
    public const EXERCISE = 'exercise';
    public const ANSWER_KEY = 'answer_key';
    public const CUSTOM = 'custom';

    public static function all(): array {
        return [ self::LESSON, self::UNIT_INTRODUCTION, self::UNIT_REVIEW, self::SEMESTER_REVIEW, self::EXERCISE, self::ANSWER_KEY, self::CUSTOM ];
    }
}
