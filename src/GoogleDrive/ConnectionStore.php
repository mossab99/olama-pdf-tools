<?php
declare(strict_types=1);

namespace Olama\PdfTools\GoogleDrive;

final class ConnectionStore {
    private const OPTION = 'olama_pdf_tools_drive_connection';
    public function get(): array { $v=get_option(self::OPTION,[]); return is_array($v)?$v:[]; }
    public function publicState(): array { $v=$this->get(); return ['configured'=>!empty($v['client_id'])&&!empty($v['client_secret']),'client_id'=>$v['client_id']??'','status'=>$v['status']??'disconnected','connected_email'=>$v['connected_email']??'','root_folder_id'=>$v['root_folder_id']??'','root_folder_name'=>$v['root_folder_name']??'Olama Books','connected_at'=>$v['connected_at']??null,'last_test_at'=>$v['last_test_at']??null,'last_refresh_at'=>$v['last_refresh_at']??null,'scope'=>'https://www.googleapis.com/auth/drive.file']; }
    public function saveCredentials(string $id,?string $secret): void { $v=$this->get();$v['client_id']=trim($id);if($secret!==null&&$secret!=='')$v['client_secret']=(new EncryptedSecretStore())->encrypt($secret);$v['status']=!empty($v['refresh_token'])?'connected':'disconnected';update_option(self::OPTION,$v,false); }
    public function clientId(): string { return (string)($this->get()['client_id']??''); }
    public function clientSecret(): string { $v=$this->get();return empty($v['client_secret'])?'':(new EncryptedSecretStore())->decrypt((string)$v['client_secret']); }
    public function refreshToken(): string { $v=$this->get();return empty($v['refresh_token'])?'':(new EncryptedSecretStore())->decrypt((string)$v['refresh_token']); }
    public function connected(array $token,string $email): void { $v=$this->get();if(!empty($token['refresh_token']))$v['refresh_token']=(new EncryptedSecretStore())->encrypt((string)$token['refresh_token']);if(empty($v['refresh_token']))throw new \RuntimeException('drive_refresh_token_missing');$v['status']='connected';$v['connected_email']=sanitize_email($email);$v['connected_at']=current_time('mysql',true);$v['last_refresh_at']=current_time('mysql',true);update_option(self::OPTION,$v,false); }
    public function markRefresh(): void { $v=$this->get();$v['status']='connected';$v['last_refresh_at']=current_time('mysql',true);update_option(self::OPTION,$v,false); }
    public function markReconnect(): void { $v=$this->get();$v['status']='reconnect_required';update_option(self::OPTION,$v,false); }
    public function setRoot(string $id,string $name='Olama Books'): void { $v=$this->get();$v['root_folder_id']=$id;$v['root_folder_name']=$name;update_option(self::OPTION,$v,false); }
    public function markTest(): void { $v=$this->get();$v['last_test_at']=current_time('mysql',true);update_option(self::OPTION,$v,false); }
    public function disconnect(): void { $v=$this->get();unset($v['refresh_token'],$v['connected_email'],$v['root_folder_id'],$v['connected_at'],$v['last_refresh_at']);$v['status']='disconnected';update_option(self::OPTION,$v,false); }
    public function purge(): void { delete_option(self::OPTION); }
}
