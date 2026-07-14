<?php
declare(strict_types=1);

namespace Olama\PdfTools\GoogleDrive;

use Google\Client;
use Google\Service\Drive;
use RuntimeException;

final class GoogleClientFactory {
    public const SCOPE = Drive::DRIVE_FILE;
    public function callbackUri(): string { return admin_url('admin-post.php?action=olama_pdf_drive_callback'); }
    public function base(): Client { $store=new ConnectionStore();$id=$store->clientId();$secret=$store->clientSecret();if($id===''||$secret==='')throw new RuntimeException('drive_oauth_credentials_missing');$c=new Client();$c->setClientId($id);$c->setClientSecret($secret);$c->setRedirectUri($this->callbackUri());$c->setScopes([self::SCOPE]);$c->setAccessType('offline');$c->setPrompt('consent');$c->setIncludeGrantedScopes(true);return $c; }
    public function authorized(): Client { $store=new ConnectionStore();$refresh=$store->refreshToken();if($refresh==='')throw new RuntimeException('drive_refresh_token_missing');$c=$this->base();$token=$c->fetchAccessTokenWithRefreshToken($refresh);if(isset($token['error'])||empty($token['access_token'])){$store->markReconnect();throw new RuntimeException('drive_token_refresh_failed');}$token['refresh_token']=$refresh;$c->setAccessToken($token);$store->markRefresh();return $c; }
    public function service(): Drive { return new Drive($this->authorized()); }
}
