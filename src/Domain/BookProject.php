<?php
declare(strict_types=1);

namespace Olama\PdfTools\Domain;

class BookProject {
    public ?int $id = null;
    public string $projectUuid = '';
    public int $userId = 0;
    public string $title = '';
    public string $status = BookProjectStatus::DRAFT;
    public int $version = 1;
    public int $academicYearId = 0;
    public string $academicYearName = '';
    public int $semesterId = 0;
    public string $semesterName = '';
    public int $gradeId = 0;
    public string $gradeName = '';
    public int $subjectId = 0;
    public string $subjectName = '';
    public string $sourceFilename = '';
    public int $sourceSize = 0;
    public string $sourceHash = '';
    public int $sourcePageCount = 0;
    public bool $sourceIsEncrypted = false;
    public bool $sourceAvailable = false;
    public bool $mappingsRequireReview = false;
    public string $editionLabel = '';
    public int $printedPageOffset = 0;
    public string $filenameTemplate = '{number}-{grade}-{subject}-{unit_name}-{lesson_name}';
    public bool $organizeByUnit = true;
    public array $watermarkConfig = ['choice'=>'none'];
    public int $mappingCount = 0;
    public int $mappedLessonCount = 0;
    public int $excludedLessonCount = 0;
    public int $warningCount = 0;
    public ?string $latestJobUuid = null;
    public string $createdAt = '';
    public string $updatedAt = '';
    public ?string $queuedAt = null;
    public ?string $completedAt = null;
    public ?string $archivedAt = null;
    public ?string $deletedAt = null;
    public ?string $sourceExpiresAt = null;

    public function __construct( array $data = [] ) {
        $numeric = [ 'id', 'userId', 'version', 'academicYearId', 'semesterId', 'gradeId', 'subjectId', 'sourceSize', 'sourcePageCount', 'printedPageOffset', 'mappingCount', 'mappedLessonCount', 'excludedLessonCount', 'warningCount' ];
        foreach ( [
            'id' => 'id', 'project_uuid' => 'projectUuid', 'user_id' => 'userId', 'title' => 'title', 'status' => 'status',
            'version' => 'version', 'academic_year_id' => 'academicYearId', 'academic_year_name' => 'academicYearName',
            'semester_id' => 'semesterId', 'semester_name' => 'semesterName', 'grade_id' => 'gradeId', 'grade_name' => 'gradeName',
            'subject_id' => 'subjectId', 'subject_name' => 'subjectName', 'source_filename' => 'sourceFilename',
            'source_size' => 'sourceSize', 'source_hash' => 'sourceHash', 'source_page_count' => 'sourcePageCount',
            'edition_label' => 'editionLabel', 'printed_page_offset' => 'printedPageOffset', 'filename_template' => 'filenameTemplate',
            'mapping_count' => 'mappingCount', 'mapped_lesson_count' => 'mappedLessonCount', 'excluded_lesson_count' => 'excludedLessonCount',
            'warning_count' => 'warningCount', 'latest_job_uuid' => 'latestJobUuid', 'created_at' => 'createdAt', 'updated_at' => 'updatedAt',
            'queued_at' => 'queuedAt', 'completed_at' => 'completedAt', 'archived_at' => 'archivedAt', 'deleted_at' => 'deletedAt',
            'source_expires_at' => 'sourceExpiresAt',
        ] as $key => $property ) {
            if ( array_key_exists( $key, $data ) && null !== $data[ $key ] ) {
                $this->{$property} = in_array( $property, $numeric, true ) ? (int) $data[ $key ] : $data[ $key ];
            }
        }
        $this->sourceIsEncrypted = ! empty( $data['source_is_encrypted'] );
        $this->sourceAvailable = ! empty( $data['source_available'] );
        $this->mappingsRequireReview = ! empty( $data['mappings_require_review'] );
        $this->organizeByUnit = ! isset( $data['organize_by_unit'] ) || ! empty( $data['organize_by_unit'] );
        if(isset($data['watermark_config'])){$decoded=is_array($data['watermark_config'])?$data['watermark_config']:json_decode((string)$data['watermark_config'],true);if(is_array($decoded))$this->watermarkConfig=$decoded;}
    }

    public function toArray(): array {
        return [
            'project_uuid' => $this->projectUuid, 'user_id' => $this->userId, 'title' => $this->title, 'status' => $this->status,
            'version' => $this->version, 'academic_year_id' => $this->academicYearId, 'academic_year_name' => $this->academicYearName,
            'semester_id' => $this->semesterId, 'semester_name' => $this->semesterName, 'grade_id' => $this->gradeId, 'grade_name' => $this->gradeName,
            'subject_id' => $this->subjectId, 'subject_name' => $this->subjectName, 'source_filename' => $this->sourceFilename,
            'source_size' => $this->sourceSize, 'source_hash' => $this->sourceHash, 'source_page_count' => $this->sourcePageCount,
            'source_is_encrypted' => $this->sourceIsEncrypted ? 1 : 0, 'source_available' => $this->sourceAvailable ? 1 : 0,
            'mappings_require_review' => $this->mappingsRequireReview ? 1 : 0, 'edition_label' => $this->editionLabel,
            'printed_page_offset' => $this->printedPageOffset, 'filename_template' => $this->filenameTemplate,
            'organize_by_unit' => $this->organizeByUnit ? 1 : 0, 'mapping_count' => $this->mappingCount,
            'watermark_config' => wp_json_encode($this->watermarkConfig,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
            'mapped_lesson_count' => $this->mappedLessonCount, 'excluded_lesson_count' => $this->excludedLessonCount,
            'warning_count' => $this->warningCount, 'latest_job_uuid' => $this->latestJobUuid,
            'created_at' => $this->createdAt, 'updated_at' => $this->updatedAt, 'queued_at' => $this->queuedAt,
            'completed_at' => $this->completedAt, 'archived_at' => $this->archivedAt, 'deleted_at' => $this->deletedAt,
            'source_expires_at' => $this->sourceExpiresAt,
        ];
    }
}
