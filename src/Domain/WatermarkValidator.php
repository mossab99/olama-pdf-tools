<?php
declare(strict_types=1);

namespace Olama\PdfTools\Domain;

use InvalidArgumentException;

final class WatermarkValidator {
    public const TYPES = ['none','text','image','text_and_image'];
    public const MODES = ['overlay','underlay'];
    public const SCOPES = ['all_pages','first_page_only'];
    public const POSITIONS = ['center','top_center','bottom_center','top_left','top_right','bottom_left','bottom_right'];

    public static function sanitize(array $input, int $maxText=150):array {
        $enabled=!empty($input['enabled']);
        if(!$enabled)return self::disabled();
        $type=self::enum((string)($input['watermark_type']??'text'),self::TYPES,'watermark_type');
        if('none'===$type)throw new InvalidArgumentException('watermark_profile_invalid');
        $text=trim(str_replace(["\r\n","\r"],"\n",(string)($input['text_content']??'')));
        if(in_array($type,['text','text_and_image'],true)){
            if(''===$text)throw new InvalidArgumentException('watermark_text_invalid');
            if(mb_strlen($text)>$maxText)throw new InvalidArgumentException('watermark_text_invalid');
        }
        $imageRef=preg_replace('/[^a-zA-Z0-9._\/-]/','',(string)($input['image_private_reference']??''));
        $imageHash=strtolower((string)($input['image_hash']??''));
        if(in_array($type,['image','text_and_image'],true)&&(''===$imageRef||!preg_match('/^[a-f0-9]{64}$/',$imageHash)))throw new InvalidArgumentException('watermark_image_missing');
        $color=strtoupper((string)($input['text_color']??'#777777'));
        if(!preg_match('/^#[0-9A-F]{6}$/',$color))throw new InvalidArgumentException('watermark_color_invalid');
        $snapshot=[
            'enabled'=>true,'profile_uuid'=>self::uuidOrEmpty((string)($input['profile_uuid']??'')),
            'profile_name_snapshot'=>sanitize_text_field((string)($input['profile_name_snapshot']??__('Custom watermark','olama-pdf-tools'))),
            'watermark_type'=>$type,'application_mode'=>self::enum((string)($input['application_mode']??'overlay'),self::MODES,'application_mode'),
            'page_scope'=>self::enum((string)($input['page_scope']??'all_pages'),self::SCOPES,'page_scope'),
            'text_content'=>$text,'text_font_family'=>'dejavusans','text_font_size'=>self::number($input['text_font_size']??42,8,144,'watermark_text_invalid'),
            'text_color'=>$color,'text_opacity'=>self::number($input['text_opacity']??12,1,100,'watermark_text_invalid'),
            'text_rotation'=>self::number($input['text_rotation']??-35,-180,180,'watermark_text_invalid'),
            'text_position'=>self::enum((string)($input['text_position']??'center'),self::POSITIONS,'text_position'),
            'text_margin_x'=>self::number($input['text_margin_x']??20,0,1000,'watermark_text_invalid'),
            'text_margin_y'=>self::number($input['text_margin_y']??20,0,1000,'watermark_text_invalid'),
            'image_private_reference'=>$imageRef,'image_hash'=>$imageHash,
            'image_mime_type'=>in_array((string)($input['image_mime_type']??''),['image/png','image/jpeg'],true)?(string)$input['image_mime_type']:'',
            'image_width'=>(int)($input['image_width']??0),'image_height'=>(int)($input['image_height']??0),
            'image_scale'=>self::number($input['image_scale']??20,1,100,'watermark_image_invalid'),
            'image_opacity'=>self::number($input['image_opacity']??15,1,100,'watermark_image_invalid'),
            'image_position'=>self::enum((string)($input['image_position']??'center'),self::POSITIONS,'image_position'),
            'image_margin_x'=>self::number($input['image_margin_x']??20,0,1000,'watermark_image_invalid'),
            'image_margin_y'=>self::number($input['image_margin_y']??20,0,1000,'watermark_image_invalid'),
            'snapshot_created_at'=>(string)($input['snapshot_created_at']??gmdate('c')),
        ];
        $snapshot['snapshot_hash']=hash('sha256',json_encode($snapshot,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES));
        return $snapshot;
    }
    public static function disabled():array{return['enabled'=>false,'watermark_type'=>'none','application_mode'=>'overlay','page_scope'=>'all_pages','snapshot_created_at'=>gmdate('c'),'snapshot_hash'=>hash('sha256','disabled')];}
    private static function enum(string $v,array $allowed,string $field):string{if(!in_array($v,$allowed,true))throw new InvalidArgumentException('watermark_'.$field.'_invalid');return $v;}
    private static function number($v,float $min,float $max,string $code):float{$v=filter_var($v,FILTER_VALIDATE_FLOAT);if(false===$v||$v<$min||$v>$max)throw new InvalidArgumentException($code);return(float)$v;}
    private static function uuidOrEmpty(string $v):string{if(''===$v)return'';if(!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',$v))throw new InvalidArgumentException('watermark_profile_invalid');return strtolower($v);}
}
