<?php
declare(strict_types=1);
namespace Olama\PdfTools\GoogleDrive;
final class DriveName {
    public static function sanitize(string $name,string $fallback='Untitled'):string {
        $name=str_replace(['\\','/'],'-',$name);
        $name=preg_replace('/[\x00-\x1F\x7F]/u','-',$name)??'';
        $name=preg_replace('/\.{2,}/','.',trim($name))??'';
        $name=preg_replace('/\s+/u',' ',$name)??'';
        $name=trim($name," .-\t\n\r\0\x0B");
        if($name==='')$name=$fallback;
        if(function_exists('mb_substr'))$name=mb_substr($name,0,180,'UTF-8');else$name=substr($name,0,180);
        return$name;
    }
}
