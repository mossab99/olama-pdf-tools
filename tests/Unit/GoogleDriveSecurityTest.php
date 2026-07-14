<?php
declare(strict_types=1);
namespace Olama\PdfTools\Tests\Unit;
use Olama\PdfTools\GoogleDrive\{DriveName,EncryptedSecretStore,OAuthStateStore};use PHPUnit\Framework\TestCase;use RuntimeException;
final class GoogleDriveSecurityTest extends TestCase {
    protected function setUp():void{$GLOBALS['olama_test_transients']=[];}
    public function testSecretEncryptionRoundTripAndUniqueNonce():void{$s=new EncryptedSecretStore();$a=$s->encrypt('refresh-token-value');$b=$s->encrypt('refresh-token-value');$this->assertNotSame($a,$b);$this->assertStringNotContainsString('refresh-token-value',$a);$this->assertSame('refresh-token-value',$s->decrypt($a));}
    public function testSecretTamperingIsRejected():void{$s=new EncryptedSecretStore();$v=$s->encrypt('secret');$v[strlen($v)-2]=$v[strlen($v)-2]==='A'?'B':'A';$this->expectException(RuntimeException::class);$s->decrypt($v);}
    public function testOAuthStateIsUserBoundAndSingleUse():void{$s=new OAuthStateStore();$state=$s->create(7);$this->assertFalse($s->consume($state,8));$state=$s->create(7);$this->assertTrue($s->consume($state,7));$this->assertFalse($s->consume($state,7));}
    public function testOAuthStateRejectsInvalidAndExpiredValues():void{$s=new OAuthStateStore();$this->assertFalse($s->consume('invalid',1));$state=$s->create(1);$key='olama_drive_oauth_'.hash('sha256',$state);$GLOBALS['olama_test_transients'][$key]['created']=time()-601;$this->assertFalse($s->consume($state,1));}
    public function testArabicDriveNameAndTraversalSanitization():void{$this->assertSame('اللغة العربية',DriveName::sanitize(' اللغة العربية '));$this->assertSame('a-b-c',DriveName::sanitize('a/b\\c'));$this->assertSame('Untitled',DriveName::sanitize('../..'));}
}
