<?php
declare(strict_types=1);

namespace Olama\PdfTools\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Olama\PdfTools\Infrastructure\TemporaryStorage;

class TemporaryStorageTest extends TestCase {
    private TemporaryStorage $storage;
    private string $uuid;

    protected function setUp(): void {
        parent::setUp();
        $this->storage = new TemporaryStorage();
        $this->uuid = 'test-containment-' . uniqid();
    }

    protected function tearDown(): void {
        $this->storage->deleteJobDirectory( $this->uuid );
        parent::tearDown();
    }

    /**
     * Test path containment validation blocks parent directory traversals.
     */
    public function testVerifyContainment(): void {
        // Initialize folders to make sure containment folders exist
        $dirs = $this->storage->initializeJobDirectory( $this->uuid );
        $jobDir = $this->storage->getJobDirectory( $this->uuid );

        // 1. Valid paths inside job directory
        $validFile = $dirs['source'] . DIRECTORY_SEPARATOR . 'source.pdf';
        $this->assertTrue( $this->storage->verifyContainment( $validFile, $this->uuid ) );

        $validStaging = $dirs['staging'] . DIRECTORY_SEPARATOR . 'pages-001.pdf';
        $this->assertTrue( $this->storage->verifyContainment( $validStaging, $this->uuid ) );

        // 2. Traversal path outside job directory
        $traversalFile = $jobDir . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . 'other_job' . DIRECTORY_SEPARATOR . 'source.pdf';
        $this->assertFalse( $this->storage->verifyContainment( $traversalFile, $this->uuid ) );

        // 3. Absolute path pointing to system folders
        $systemFile = DIRECTORY_SEPARATOR . 'etc' . DIRECTORY_SEPARATOR . 'passwd';
        if ( DIRECTORY_SEPARATOR === '\\' ) {
            $systemFile = 'C:\\Windows\\win.ini';
        }
        $this->assertFalse( $this->storage->verifyContainment( $systemFile, $this->uuid ) );
    }
}
