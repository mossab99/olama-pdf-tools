<?php
declare(strict_types=1);

namespace Olama\PdfTools\Tests\Unit;

use Olama\PdfTools\Infrastructure\Qpdf\ProcessResult;
use PHPUnit\Framework\TestCase;

class ProcessResultTest extends TestCase {
    public function testQpdfWarningExitIsSuccessful(): void {
        $result = new ProcessResult( 3, '', 'warning', 1.0, 2.0 );
        $this->assertTrue( $result->isSuccess() );
    }

    public function testTimeoutIsNeverSuccessful(): void {
        $result = new ProcessResult( 0, '', '', 1.0, 2.0, true );
        $this->assertFalse( $result->isSuccess() );
    }
}
