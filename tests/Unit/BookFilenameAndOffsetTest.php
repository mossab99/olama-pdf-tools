<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Olama\PdfTools\Domain\FilenameTemplate;
use Olama\PdfTools\Domain\OutputFilenameGenerator;
use Olama\PdfTools\Domain\PrintedPageOffset;

final class BookFilenameAndOffsetTest extends TestCase {
    public function testOffsetConvertsBothDirections():void{$positive=new PrintedPageOffset(6);self::assertSame(7,$positive->toPdf(1));self::assertSame(1,$positive->toPrinted(7));self::assertSame(12,(new PrintedPageOffset(0))->toPdf(12));self::assertSame(8,(new PrintedPageOffset(-2))->toPdf(10));self::assertSame(10,(new PrintedPageOffset(-2))->toPrinted(8));}
    public function testOffsetBoundsAreEnforced():void{$this->expectException(InvalidArgumentException::class);(new PrintedPageOffset(6))->assertPdfBounds(0,5);}
    public function testTemplateValidationRejectsMissingNumberAndTraversal():void{foreach(['{grade}-{lesson_name}','{number}/../bad','{number}-{unknown}'] as $template){try{FilenameTemplate::validate($template);self::fail('Expected invalid template');}catch(InvalidArgumentException $e){self::assertNotSame('',$e->getMessage());}}}
    public function testArabicUnicodeSanitizationAndDuplicateNames():void{$generator=new OutputFilenameGenerator();$values=['number'=>'001','grade'=>'الصف الرابع','subject'=>'العلوم','unit_name'=>'الوحدة الأولى','lesson_name'=>'الماء والهواء'];$first=$generator->generate(FilenameTemplate::DEFAULT_TEMPLATE,$values);$second=$generator->generate(FilenameTemplate::DEFAULT_TEMPLATE,$values);self::assertSame('001-الصف الرابع-العلوم-الوحدة الأولى-الماء والهواء.pdf',$first);self::assertStringEndsWith('-2.pdf',$second);self::assertSame('001-bad-name.pdf',(new OutputFilenameGenerator())->generate('{number}-{lesson_name}',['number'=>'001','lesson_name'=>'bad/name']));}
    public function testLongAndReservedNamesAreSafe():void{$generator=new OutputFilenameGenerator();$long=$generator->generate('{number}-{lesson_name}',['number'=>'001','lesson_name'=>str_repeat('أ',300)]);self::assertLessThanOrEqual(224,strlen($long));self::assertSame('_CON.pdf',(new OutputFilenameGenerator())->generate('{number}',['number'=>'CON']));}
}
