<?php
declare(strict_types=1);
namespace Olama\PdfTools\Tests\Unit;
use InvalidArgumentException;use PHPUnit\Framework\TestCase;use Olama\PdfTools\Domain\WatermarkValidator;
final class WatermarkValidatorTest extends TestCase {
    private function valid(array $extra=[]):array{return array_merge(['enabled'=>true,'watermark_type'=>'text','application_mode'=>'overlay','page_scope'=>'all_pages','text_content'=>'أكاديمية علماء المستقبل','text_font_size'=>42,'text_color'=>'#777777','text_opacity'=>12,'text_rotation'=>-35,'text_position'=>'center','text_margin_x'=>20,'text_margin_y'=>20,'image_private_reference'=>'','image_hash'=>'','image_mime_type'=>'','image_width'=>0,'image_height'=>0,'image_scale'=>20,'image_opacity'=>15,'image_position'=>'center','image_margin_x'=>20,'image_margin_y'=>20],$extra);}
    public function testDisabledIsStable():void{$s=WatermarkValidator::sanitize(['enabled'=>false]);$this->assertFalse($s['enabled']);$this->assertSame('none',$s['watermark_type']);}
    public function testArabicTextProfile():void{$s=WatermarkValidator::sanitize($this->valid());$this->assertSame('أكاديمية علماء المستقبل',$s['text_content']);$this->assertSame('dejavusans',$s['text_font_family']);$this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/',$s['snapshot_hash']);}
    public function testCombinedProfile():void{$s=WatermarkValidator::sanitize($this->valid(['watermark_type'=>'text_and_image','image_private_reference'=>'abc/versions/'.str_repeat('a',64).'.png','image_hash'=>str_repeat('a',64),'image_mime_type'=>'image/png','image_width'=>100,'image_height'=>50]));$this->assertSame('text_and_image',$s['watermark_type']);}
    /** @dataProvider invalidProvider */
    public function testInvalidConfiguration(array $change):void{$this->expectException(InvalidArgumentException::class);WatermarkValidator::sanitize($this->valid($change));}
    public function invalidProvider():array{return[[['watermark_type'=>'bad']],[['application_mode'=>'sideways']],[['page_scope'=>'last']],[['text_content'=>'']],[['text_color'=>'red']],[['text_opacity'=>0]],[['text_opacity'=>101]],[['text_rotation'=>181]],[['text_font_size'=>7]],[['text_position'=>'outside']],[['watermark_type'=>'image']],[['watermark_type'=>'image','image_private_reference'=>'x','image_hash'=>'bad']],[['image_scale'=>101]]];}
    public function testTextLengthLimit():void{$this->expectException(InvalidArgumentException::class);WatermarkValidator::sanitize($this->valid(['text_content'=>str_repeat('x',151)]),150);}
    public function testFirstPageUnderlay():void{$s=WatermarkValidator::sanitize($this->valid(['application_mode'=>'underlay','page_scope'=>'first_page_only']));$this->assertSame('underlay',$s['application_mode']);$this->assertSame('first_page_only',$s['page_scope']);}
}
