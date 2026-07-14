<?php
declare(strict_types=1);
namespace Olama\PdfTools\Application;
use Exception;
use Olama\PdfTools\Domain\WatermarkValidator;
use Olama\PdfTools\Infrastructure\WatermarkImageStorage;
use Olama\PdfTools\Infrastructure\WatermarkProfileRepository;
use Olama\PdfTools\Support\Settings;
final class WatermarkSnapshotService {
    public function __construct(private ?WatermarkProfileRepository $profiles=null,private ?WatermarkImageStorage $images=null){$this->profiles??=new WatermarkProfileRepository();$this->images??=new WatermarkImageStorage();}
    public function create(array $choice,string $jobUuid):array{
        if(!(bool)Settings::get('watermark_enabled'))return WatermarkValidator::disabled();$mode=sanitize_key((string)($choice['choice']??'none'));
        if('none'===$mode){if(!(bool)Settings::get('watermark_allow_none')){$profile=$this->profiles->globalDefault();if(!$profile)throw new Exception('watermark_profile_not_found',422);$mode='profile';$choice['profile_uuid']=$profile['profile_uuid'];}else return WatermarkValidator::disabled();}
        if('profile'===$mode||'global'===$mode){$profile='global'===$mode?$this->profiles->globalDefault():$this->profiles->get((string)($choice['profile_uuid']??''));if(!$profile)throw new Exception('watermark_profile_not_found',422);$data=$this->profileToConfig($profile);}
        elseif('custom'===$mode){if(!(bool)Settings::get('watermark_allow_custom'))throw new Exception('watermark_disabled',403);$data=(array)($choice['config']??[]);$data['enabled']=true;$data['profile_name_snapshot']=__('Custom watermark','olama-pdf-tools');}
        else throw new Exception('watermark_profile_invalid',422);
        $snapshot=WatermarkValidator::sanitize($data,(int)Settings::get('watermark_max_text_length'));
        if(in_array($snapshot['watermark_type'],['image','text_and_image'],true)){$storageKey=(string)($data['image_storage_key']??$snapshot['image_private_reference']);$hash=(string)($data['image_hash']??$snapshot['image_hash']);$snapshot['image_private_reference']=$this->images->copyToJob($storageKey,$hash,$jobUuid);$snapshot['image_hash']=$hash;$without=$snapshot;unset($without['snapshot_hash']);$snapshot['snapshot_hash']=hash('sha256',json_encode($without,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));}
        return$snapshot;
    }
    private function profileToConfig(array $p):array{return['enabled'=>true,'profile_uuid'=>$p['profile_uuid'],'profile_name_snapshot'=>$p['name'],'watermark_type'=>$p['watermark_type'],'application_mode'=>$p['application_mode'],'page_scope'=>$p['page_scope'],'text_content'=>$p['text_content'],'text_font_family'=>$p['text_font_family'],'text_font_size'=>$p['text_font_size'],'text_color'=>$p['text_color'],'text_opacity'=>$p['text_opacity'],'text_rotation'=>$p['text_rotation'],'text_position'=>$p['text_position'],'text_margin_x'=>$p['text_margin_x'],'text_margin_y'=>$p['text_margin_y'],'image_storage_key'=>$p['image_storage_key'],'image_private_reference'=>$p['image_storage_key'],'image_hash'=>$p['image_hash'],'image_mime_type'=>$p['image_mime_type'],'image_width'=>$p['image_width'],'image_height'=>$p['image_height'],'image_scale'=>$p['image_scale'],'image_opacity'=>$p['image_opacity'],'image_position'=>$p['image_position'],'image_margin_x'=>$p['image_margin_x'],'image_margin_y'=>$p['image_margin_y']];}
}
