<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Olama\PdfTools\Domain\BookMapping;
use Olama\PdfTools\Domain\BookMappingValidator;

final class BookMappingValidatorTest extends TestCase {
    private function row(int $lesson,int $sequence,?int $start,?int $end,array $extra=[]):BookMapping{return new BookMapping(array_merge(['lesson_id'=>$lesson,'lesson_name'=>'Lesson '.$lesson,'global_sequence'=>$sequence,'row_type'=>'lesson','start_page'=>$start,'end_page'=>$end,'page_count'=>$start&&$end?$end-$start+1:0,'include_in_output'=>true],$extra));}
    private function codes(array $entries):array{return array_column($entries,'code');}

    public function testSequentialMappingsAreValid():void{$result=(new BookMappingValidator())->validate([$this->row(1,1,1,3),$this->row(2,2,4,7)],7);self::assertTrue($result['valid']);self::assertSame(2,$result['included_count']);}
    public function testIncompleteReversedZeroAndOutOfBoundsRangesFail():void{$validator=new BookMappingValidator();self::assertContains('mapping_incomplete',$this->codes($validator->validate([$this->row(1,1,null,2)],10)['errors']));self::assertContains('mapping_incomplete',$this->codes($validator->validate([$this->row(1,1,2,null)],10)['errors']));self::assertContains('mapping_invalid',$this->codes($validator->validate([$this->row(1,1,5,3)],10)['errors']));self::assertContains('mapping_invalid',$this->codes($validator->validate([$this->row(1,1,0,3)],10)['errors']));self::assertContains('mapping_out_of_bounds',$this->codes($validator->validate([$this->row(1,1,8,11)],10)['errors']));}
    public function testOverlapDuplicateAndGapPolicies():void{$validator=new BookMappingValidator();$overlap=$validator->validate([$this->row(1,1,1,5),$this->row(2,2,5,8)],8);self::assertContains('mapping_overlap',$this->codes($overlap['errors']));$allowed=$validator->validate([$this->row(1,1,1,5),$this->row(2,2,5,8)],8,true);self::assertTrue($allowed['valid']);self::assertContains('mapping_overlap',$this->codes($allowed['warnings']));$duplicate=$validator->validate([$this->row(1,1,1,2),$this->row(2,2,1,2)],2,true,false);self::assertContains('mapping_duplicate',$this->codes($duplicate['errors']));$gap=$validator->validate([$this->row(1,1,1,2),$this->row(2,2,5,6)],6);self::assertContains('mapping_gap',$this->codes($gap['warnings']));}
    public function testExcludedLessonAndCustomRows():void{$excluded=$this->row(1,1,null,null,['is_excluded'=>true,'include_in_output'=>false]);$custom=new BookMapping(['lesson_name'=>'Introduction','global_sequence'=>2,'row_type'=>'custom','start_page'=>1,'end_page'=>2,'page_count'=>2,'include_in_output'=>true]);$result=(new BookMappingValidator())->validate([$excluded,$custom],2);self::assertTrue($result['valid']);self::assertSame(1,$result['included_count']);}
    public function testSequenceWarningIsReported():void{$result=(new BookMappingValidator())->validate([$this->row(1,2,1,2),$this->row(2,1,3,4)],4);self::assertContains('mapping_sequence',$this->codes($result['warnings']));}
    public function testNestedOverlapUsesFurthestCoveredPage():void{$result=(new BookMappingValidator())->validate([$this->row(1,1,1,10),$this->row(2,2,2,3),$this->row(3,3,4,5)],10);self::assertCount(2,array_values(array_filter($result['errors'],fn($e)=>'mapping_overlap'===$e['code'])));self::assertNotContains('mapping_gap',$this->codes($result['warnings']));}
}
