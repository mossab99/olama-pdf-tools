<?php
declare(strict_types=1);
namespace Olama\PdfTools\Infrastructure;
use Exception;
use Olama\PdfTools\Support\Settings;
final class WatermarkImageStorage {
    private string $root;
    public function __construct(?TemporaryStorage $temp=null){$this->root=($temp?:new TemporaryStorage())->getRootPath().DIRECTORY_SEPARATOR.'watermark-profiles';}
    public function root():string{return $this->root;}
    public function storeUpload(array $file,string $profileUuid):array{
        if(($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||empty($file['tmp_name'])||!is_uploaded_file($file['tmp_name']))throw new Exception('watermark_image_invalid',422);
        $max=(int)Settings::get('watermark_max_image_size')*1024*1024;if((int)($file['size']??0)<1||(int)$file['size']>$max)throw new Exception('watermark_image_too_large',413);
        $info=@getimagesize($file['tmp_name']);if(!$info||!in_array($info['mime']??'',['image/png','image/jpeg'],true))throw new Exception('watermark_image_invalid',422);
        [$w,$h]=[(int)$info[0],(int)$info[1]];if($w<1||$h<1||$w>(int)Settings::get('watermark_max_image_width')||$h>(int)Settings::get('watermark_max_image_height'))throw new Exception('watermark_image_dimensions_exceeded',422);
        if(!function_exists('imagecreatefrompng')||!function_exists('imagepng'))throw new Exception('watermark_image_invalid',503);
        $image='image/png'===$info['mime']?@imagecreatefrompng($file['tmp_name']):@imagecreatefromjpeg($file['tmp_name']);if(!$image)throw new Exception('watermark_image_invalid',422);
        imagealphablending($image,false);imagesavealpha($image,true);$uuid=$this->uuid($profileUuid);$dir=$this->root.DIRECTORY_SEPARATOR.$uuid.DIRECTORY_SEPARATOR.'versions';if(!is_dir($dir)&&!wp_mkdir_p($dir)){imagedestroy($image);throw new Exception('watermark_image_invalid',500);}@chmod($dir,0700);
        $tmp=$dir.DIRECTORY_SEPARATOR.'.'.bin2hex(random_bytes(12)).'.tmp';if(!imagepng($image,$tmp,9)){imagedestroy($image);throw new Exception('watermark_image_invalid',500);}imagedestroy($image);$hash=hash_file('sha256',$tmp);$path=$dir.DIRECTORY_SEPARATOR.$hash.'.png';if(is_file($path))@unlink($tmp);elseif(!@rename($tmp,$path)){@unlink($tmp);throw new Exception('watermark_image_invalid',500);}@chmod($path,0600);
        return['image_storage_key'=>$uuid.'/versions/'.$hash.'.png','image_original_filename'=>sanitize_file_name((string)($file['name']??'watermark')),'image_mime_type'=>'image/png','image_width'=>$w,'image_height'=>$h,'image_hash'=>$hash];
    }
    public function resolve(string $key,?string $expectedHash=null):string{$key=str_replace('\\','/',$key);if(!preg_match('#^[0-9a-f-]{36}/versions/[a-f0-9]{64}\.png$#i',$key))throw new Exception('watermark_image_invalid',422);$path=$this->root.DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$key);$base=realpath($this->root);$real=realpath($path);if(!$base||!$real||!is_file($real)||!str_starts_with(strtolower($real),strtolower(rtrim($base,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)))throw new Exception('watermark_image_missing',422);if($expectedHash&&!hash_equals(strtolower($expectedHash),hash_file('sha256',$real)))throw new Exception('watermark_image_hash_mismatch',422);return $real;}
    public function copyToJob(string $key,string $hash,string $jobUuid):string{$source=$this->resolve($key,$hash);$temp=new TemporaryStorage();$dirs=$temp->initializeJobDirectory($jobUuid);$name='watermark-'.$hash.'.png';$target=$dirs['secrets'].DIRECTORY_SEPARATOR.$name;if(!is_file($target)&&!@copy($source,$target))throw new Exception('watermark_image_missing',500);@chmod($target,0600);return'secrets/'.$name;}
    public function resolveJobReference(string $reference,string $hash,string $jobUuid):string{if(!preg_match('#^secrets/watermark-[a-f0-9]{64}\.png$#',$reference))throw new Exception('watermark_image_invalid',422);$temp=new TemporaryStorage();$path=$temp->getJobDirectory($jobUuid).DIRECTORY_SEPARATOR.str_replace('/',DIRECTORY_SEPARATOR,$reference);if(!$temp->verifyContainment($path,$jobUuid)||!is_file($path))throw new Exception('watermark_image_missing',422);if(!hash_equals($hash,hash_file('sha256',$path)))throw new Exception('watermark_image_hash_mismatch',422);return $path;}
    private function uuid(string $v):string{if(!preg_match('/^[0-9a-f-]{36}$/i',$v))throw new Exception('watermark_profile_invalid',422);return strtolower($v);}
}
