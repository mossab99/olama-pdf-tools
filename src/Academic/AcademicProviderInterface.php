<?php
declare(strict_types=1);

namespace Olama\PdfTools\Academic;

interface AcademicProviderInterface {
    public function isAvailable(): bool;
    public function years(): array;
    public function semesters( int $yearId ): array;
    public function grades(): array;
    public function subjects( int $gradeId ): array;
    public function curriculum( int $yearId, int $semesterId, int $gradeId, int $subjectId ): array;
    public function validateContext( int $yearId, int $semesterId, int $gradeId, int $subjectId ): array;
    public function validateMappingRelation( int $unitId, int $lessonId, int $semesterId, int $gradeId, int $subjectId ): bool;
}
