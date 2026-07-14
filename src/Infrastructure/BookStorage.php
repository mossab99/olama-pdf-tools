<?php
declare(strict_types=1);

namespace Olama\PdfTools\Infrastructure;

use Exception;

final class BookStorage {
    private string $root;
    public function __construct(?TemporaryStorage $storage=null){$storage=$storage?:new TemporaryStorage();$this->root=$storage->getRootPath().DIRECTORY_SEPARATOR.'books';}
    public function root():string{return $this->root;}
    public function projectDirectory(string $uuid):string{return $this->root.DIRECTORY_SEPARATOR.$this->validUuid($uuid);}
    public function sourcePath(string $uuid):string{return $this->projectDirectory($uuid).DIRECTORY_SEPARATOR.'source'.DIRECTORY_SEPARATOR.'source.pdf';}
    public function initialize(string $uuid):array{$base=$this->projectDirectory($uuid);$dirs=['source'=>$base.DIRECTORY_SEPARATOR.'source','preview'=>$base.DIRECTORY_SEPARATOR.'preview'];foreach($dirs as $dir){if(!is_dir($dir)&&!wp_mkdir_p($dir))throw new Exception(__('Failed to create private book project storage.','olama-pdf-tools'),500);@chmod($dir,0700);}return $dirs;}
    public function moveFromUpload(string $uploadUuid,string $projectUuid):void{$tmp=new TemporaryStorage();$from=$tmp->getJobDirectory($uploadUuid).DIRECTORY_SEPARATOR.'source'.DIRECTORY_SEPARATOR.'source.pdf';$to=$this->initialize($projectUuid)['source'].DIRECTORY_SEPARATOR.'source.pdf';$pending=$to.'.new';if(is_file($pending)&&!@unlink($pending))throw new Exception(__('A stale source replacement file could not be cleared.','olama-pdf-tools'),500);if(!$tmp->verifyContainment($from,$uploadUuid)||!is_file($from)||!@rename($from,$pending))throw new Exception(__('Failed to move the uploaded book into project storage.','olama-pdf-tools'),500);if(is_file($to)&&!@unlink($to)){@unlink($pending);throw new Exception(__('Failed to replace the prior project source.','olama-pdf-tools'),500);}if(!@rename($pending,$to)){@unlink($pending);throw new Exception(__('Failed to publish the project source.','olama-pdf-tools'),500);}}
    public function backupSource(string $uuid):?string{$source=$this->sourcePath($uuid);if(!is_file($source))return null;$backup=$source.'.backup';@unlink($backup);if(!@rename($source,$backup))throw new Exception(__('Failed to prepare the existing project source for replacement.','olama-pdf-tools'),500);return $backup;}
    public function restoreSource(string $uuid,?string $backup):void{$source=$this->sourcePath($uuid);if(is_file($source))@unlink($source);if(!$backup)return;if(!is_file($backup)||!@rename($backup,$source))throw new Exception(__('Failed to restore the prior project source.','olama-pdf-tools'),500);}
    public function deleteBackup(?string $backup):void{if($backup&&is_file($backup))@unlink($backup);}
    public function contains(string $path,string $uuid):bool{$base=realpath($this->projectDirectory($uuid));$target=is_file($path)?realpath(dirname($path)):realpath($path);if(!$base||!$target)return false;$base=rtrim($base,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;$target=rtrim($target,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;return str_starts_with(strtolower($target),strtolower($base));}
    public function deleteSource(string $uuid):void{$path=$this->sourcePath($uuid);if(is_file($path)&&$this->contains($path,$uuid))@unlink($path);}
    public function deleteProject(string $uuid):void{$dir=$this->projectDirectory($uuid);if(!is_dir($dir)||!$this->contains($dir,$uuid))return;$this->deleteRecursive($dir,$dir);}
    private function deleteRecursive(string $dir,string $root):void{$realRoot=realpath($root);$real=realpath($dir);if(!$realRoot||!$real||!str_starts_with(strtolower(rtrim($real,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR),strtolower(rtrim($realRoot,DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR)))return;foreach(array_diff(scandir($dir)?:[],['.','..']) as $item){$path=$dir.DIRECTORY_SEPARATOR.$item;if(is_link($path)||is_file($path))@unlink($path);elseif(is_dir($path))$this->deleteRecursive($path,$root);}@rmdir($dir);}
    private function validUuid(string $uuid):string{if(!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',$uuid))throw new Exception(__('Invalid book project identifier.','olama-pdf-tools'),400);return strtolower($uuid);}
}
