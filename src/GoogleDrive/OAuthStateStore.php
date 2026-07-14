<?php
declare(strict_types=1);

namespace Olama\PdfTools\GoogleDrive;

final class OAuthStateStore {
    public function create(int $userId): string { $state=bin2hex(random_bytes(32));set_transient('olama_drive_oauth_'.hash('sha256',$state),['user_id'=>$userId,'session'=>hash('sha256',(string)wp_get_session_token()),'created'=>time()],10*MINUTE_IN_SECONDS);return $state; }
    public function consume(string $state,int $userId): bool { if(!preg_match('/^[a-f0-9]{64}$/',$state))return false;$key='olama_drive_oauth_'.hash('sha256',$state);$v=get_transient($key);delete_transient($key);return is_array($v)&&(int)($v['user_id']??0)===$userId&&hash_equals((string)($v['session']??''),hash('sha256',(string)wp_get_session_token()))&&time()-(int)($v['created']??0)<=600; }
}
