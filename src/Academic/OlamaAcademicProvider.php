<?php
declare(strict_types=1);

namespace Olama\PdfTools\Academic;

use Exception;

/**
 * Core supplies year/semester definitions; School supplies curriculum content.
 */
final class OlamaAcademicProvider implements AcademicProviderInterface {
    private const REQUIRED_CLASSES = [
        'Olama_School_Grade', 'Olama_School_Subject',
        'Olama_School_Unit', 'Olama_School_Lesson',
    ];

    public function isAvailable(): bool {
        if ( ! \function_exists( 'olama_core' ) || ! \method_exists( \olama_core(), 'academic_calendar' ) ) return false;
        foreach ( self::REQUIRED_CLASSES as $class ) if ( ! class_exists( $class ) ) return false;
        return true;
    }

    private function requireAvailable(): void {
        if ( ! $this->isAvailable() ) throw new Exception( __( 'Split Books requires the Olama Academic curriculum module.', 'olama-pdf-tools' ), 503 );
    }

    public function years(): array {
        $this->requireAvailable();
        $current = \olama_core()->academic_context()->current();
        return array_values( array_filter( array_map( fn( $row ) => [ 'id'=>(int)$row->id, 'name'=>trim((string)($row->code ?: $row->year_name)), 'active'=>$current&&(int)$current->academic_year_id===(int)$row->id ], \olama_core()->academic_calendar()->years() ?: [] ), fn($row)=>$row['id']>0&&''!==$row['name'] ) );
    }

    public function semesters( int $yearId ): array {
        $this->requireAvailable();
        $current = \olama_core()->academic_context()->current();
        return array_values( array_filter( array_map( fn( $row ) => [ 'id'=>(int)$row->id, 'name'=>trim((string)$row->semester_name), 'academic_year_id'=>(int)$row->academic_year_id, 'active'=>$current&&(int)$current->semester_id===(int)$row->id ], \olama_core()->academic_calendar()->semesters( $yearId ) ?: [] ), fn($row)=>$row['id']>0&&''!==$row['name']&&$row['academic_year_id']===$yearId ) );
    }

    public function grades(): array {
        $this->requireAvailable();
        return array_values( array_filter( array_map( fn( $row ) => [ 'id'=>(int)$row->id, 'name'=>trim((string)$row->grade_name), 'level'=>(string)$row->grade_level ], array_filter( \Olama_School_Grade::get_grades() ?: [], fn($row)=>!isset($row->is_active)||!empty($row->is_active) ) ), fn($row)=>$row['id']>0&&''!==$row['name'] ) );
    }

    public function subjects( int $gradeId ): array {
        $this->requireAvailable();
        return array_values( array_filter( array_map( fn( $row ) => [ 'id'=>(int)$row->id, 'name'=>trim((string)$row->subject_name), 'grade_id'=>(int)$row->grade_id ], \Olama_School_Subject::get_by_grade( $gradeId, true ) ?: [] ), fn($row)=>$row['id']>0&&''!==$row['name']&&$row['grade_id']===$gradeId ) );
    }

    public function validateContext( int $yearId, int $semesterId, int $gradeId, int $subjectId ): array {
        $this->requireAvailable();
        $year = \olama_core()->academic_calendar()->year( $yearId );
        if ( ! $year ) throw new Exception( __( 'Academic year was not found.', 'olama-pdf-tools' ), 404 );
        $semester = \olama_core()->academic_calendar()->semester( $semesterId );
        if ( ! $semester || (int)$semester->academic_year_id !== $yearId ) throw new Exception( __( 'Semester does not belong to the selected academic year.', 'olama-pdf-tools' ), 422 );
        $grade = \Olama_School_Grade::get_grade( $gradeId );
        if ( ! $grade ) throw new Exception( __( 'Grade was not found.', 'olama-pdf-tools' ), 404 );
        $subject = \Olama_School_Subject::get_subject( $subjectId );
        if ( ! $subject || (int)$subject->grade_id !== $gradeId ) throw new Exception( __( 'Subject does not belong to the selected grade.', 'olama-pdf-tools' ), 422 );
        return [
            'academic_year'=>[ 'id'=>$yearId, 'name'=>(string)$year->year_name ],
            'semester'=>[ 'id'=>$semesterId, 'name'=>(string)$semester->semester_name ],
            'grade'=>[ 'id'=>$gradeId, 'name'=>(string)$grade->grade_name ],
            'subject'=>[ 'id'=>$subjectId, 'name'=>(string)$subject->subject_name ],
        ];
    }

    public function curriculum( int $yearId, int $semesterId, int $gradeId, int $subjectId ): array {
        $context = $this->validateContext( $yearId, $semesterId, $gradeId, $subjectId );
        $units = [];
        foreach ( \Olama_School_Unit::get_units( $subjectId, $gradeId, $semesterId ) ?: [] as $unitIndex => $unit ) {
            $lessons = [];
            foreach ( \Olama_School_Lesson::get_lessons( (int)$unit->id ) ?: [] as $lessonIndex => $lesson ) {
                $lessons[] = [ 'id'=>(int)$lesson->id, 'unit_id'=>(int)$unit->id, 'name'=>(string)$lesson->lesson_title, 'sequence'=>(string)($lesson->lesson_number ?: ($lessonIndex+1)) ];
            }
            $units[] = [ 'id'=>(int)$unit->id, 'name'=>(string)$unit->unit_name, 'sequence'=>(string)($unit->unit_number ?: ($unitIndex+1)), 'lessons'=>$lessons ];
        }
        $alternatives = [];
        if ( ! $units ) {
            foreach ( $this->semesters( $yearId ) as $semester ) {
                if ( (int) $semester['id'] === $semesterId ) continue;
                $unitCount = 0; $lessonCount = 0;
                foreach ( \Olama_School_Unit::get_units( $subjectId, $gradeId, (int) $semester['id'] ) ?: [] as $unit ) {
                    $unitCount++;
                    $lessonCount += count( \Olama_School_Lesson::get_lessons( (int) $unit->id ) ?: [] );
                }
                if ( $lessonCount > 0 ) $alternatives[] = [ 'semester_id'=>(int)$semester['id'], 'semester_name'=>(string)$semester['name'], 'unit_count'=>$unitCount, 'lesson_count'=>$lessonCount ];
            }
        }
        return [ 'context'=>$context, 'units'=>$units, 'alternatives'=>$alternatives ];
    }

    public function validateMappingRelation( int $unitId, int $lessonId, int $semesterId, int $gradeId, int $subjectId ): bool {
        $this->requireAvailable();
        $unit = \Olama_School_Unit::get_unit( $unitId );
        if ( ! $unit || (int)$unit->semester_id !== $semesterId || (int)$unit->grade_id !== $gradeId || (int)$unit->subject_id !== $subjectId ) return false;
        if ( 0 === $lessonId ) return true;
        $lesson = \Olama_School_Lesson::get_lesson( $lessonId );
        return $lesson && (int)$lesson->unit_id === $unitId;
    }
}
