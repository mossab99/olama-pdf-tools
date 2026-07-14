<?php
declare(strict_types=1);

namespace Olama\PdfTools\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Olama\PdfTools\Infrastructure\TemporaryStorage;
use Olama\PdfTools\Infrastructure\SecretStorage;

class SecretStorageTest extends TestCase {
    private TemporaryStorage $tempStorage;
    private SecretStorage $secretStorage;
    private string $uuid;

    protected function setUp(): void {
        parent::setUp();
        $this->tempStorage = new TemporaryStorage();
        $this->secretStorage = new SecretStorage( $this->tempStorage );
        $this->uuid = 'test-secrets-' . uniqid();
    }

    protected function tearDown(): void {
        $this->secretStorage->deletePassword( $this->uuid );
        $this->tempStorage->deleteJobDirectory( $this->uuid );
        parent::tearDown();
    }

    /**
     * Test storing, retrieving, and deleting secrets.
     */
    public function testSecretLifecycle(): void {
        $password = 'SecretPassword123!';

        // 1. Store
        $path = $this->secretStorage->storePassword( $this->uuid, $password );
        $this->assertFileExists( $path );

        // 2. Retrieve
        $retrieved = $this->secretStorage->retrievePassword( $this->uuid );
        $this->assertEquals( $password, $retrieved );

        // 3. Delete
        $this->secretStorage->deletePassword( $this->uuid );
        $this->assertFileDoesNotExist( $path );
        
        $this->assertNull( $this->secretStorage->retrievePassword( $this->uuid ) );
    }
}
