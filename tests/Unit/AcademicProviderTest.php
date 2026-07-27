<?php
declare(strict_types=1);

class Olama_School_Academic {public static function get_years(){return[(object)['id'=>1,'year_name'=>'2026','is_active'=>1]];}public static function get_semesters($year){return $year===1?[(object)['id'=>2,'semester_name'=>'Semester 1','academic_year_id'=>1,'is_active'=>1]]:[];}public static function get_year($id){return $id===1?(object)['id'=>1,'year_name'=>'2026']:null;}public static function get_semester($id){return $id===2?(object)['id'=>2,'semester_name'=>'Semester 1','academic_year_id'=>1]:($id===9?(object)['id'=>9,'semester_name'=>'Wrong','academic_year_id'=>8]:null);}}
class Olama_Core_Academic_Calendar_Test_Double {public function years(){return[(object)['id'=>1,'code'=>'2026-2027','year_name'=>'2026-2027']];}public function semesters($year){return $year===1?[(object)['id'=>2,'semester_name'=>'Semester 1','academic_year_id'=>1]]:[];}public function year($id){return $id===1?(object)['id'=>1,'code'=>'2026-2027','year_name'=>'2026-2027']:null;}public function semester($id){return $id===2?(object)['id'=>2,'semester_name'=>'Semester 1','academic_year_id'=>1]:($id===9?(object)['id'=>9,'semester_name'=>'Wrong','academic_year_id'=>8]:null);}}
class Olama_Core_Academic_Context_Test_Double {public function current(){return(object)['academic_year_id'=>1,'semester_id'=>2];}}
class Olama_Core_Test_Double {public function academic_calendar(){return new Olama_Core_Academic_Calendar_Test_Double();}public function academic_context(){return new Olama_Core_Academic_Context_Test_Double();}}
function olama_core(){static $core;return $core?:($core=new Olama_Core_Test_Double());}
class Olama_School_Grade {public static function get_grades(){return[(object)['id'=>3,'grade_name'=>'Grade 4','grade_level'=>'4','is_active'=>1]];}public static function get_grade($id){return $id===3?(object)['id'=>3,'grade_name'=>'Grade 4']:null;}}
class Olama_School_Subject {public static function get_by_grade($id,$active=true){return $id===3?[(object)['id'=>4,'subject_name'=>'Science','grade_id'=>3]]:[];}public static function get_subject($id){return $id===4?(object)['id'=>4,'subject_name'=>'Science','grade_id'=>3]:($id===8?(object)['id'=>8,'subject_name'=>'Wrong','grade_id'=>7]:null);}}
class Olama_School_Unit {public static function get_units($subject,$grade,$semester){return $subject===4&&$grade===3&&$semester===2?[(object)['id'=>5,'unit_name'=>'Matter','unit_number'=>'1']]:[];}public static function get_unit($id){return $id===5?(object)['id'=>5,'semester_id'=>2,'grade_id'=>3,'subject_id'=>4]:null;}}
class Olama_School_Lesson {public static function get_lessons($unit){return $unit===5?[(object)['id'=>6,'unit_id'=>5,'lesson_title'=>'Water','lesson_number'=>'1']]:[];}public static function get_lesson($id){return $id===6?(object)['id'=>6,'unit_id'=>5]:null;}}

use PHPUnit\Framework\TestCase;
use Olama\PdfTools\Academic\OlamaAcademicProvider;

final class AcademicProviderTest extends TestCase {
    public function testValidHierarchyAndCurriculum():void{$provider=new OlamaAcademicProvider();self::assertTrue($provider->isAvailable());$context=$provider->validateContext(1,2,3,4);self::assertSame('Science',$context['subject']['name']);$tree=$provider->curriculum(1,2,3,4);self::assertSame('Matter',$tree['units'][0]['name']);self::assertSame('Water',$tree['units'][0]['lessons'][0]['name']);self::assertTrue($provider->validateMappingRelation(5,6,2,3,4));self::assertFalse($provider->validateMappingRelation(5,99,2,3,4));}
    public function testSemesterOutsideYearFails():void{$this->expectException(Exception::class);(new OlamaAcademicProvider())->validateContext(1,9,3,4);}
    public function testSubjectOutsideGradeFails():void{$this->expectException(Exception::class);(new OlamaAcademicProvider())->validateContext(1,2,3,8);}
    public function testMissingAcademicRecordFails():void{$this->expectException(Exception::class);(new OlamaAcademicProvider())->validateContext(99,2,3,4);}
}
