<?php
declare(strict_types=1);

namespace Olama\PdfTools\Tests\Unit;

use Olama\PdfTools\Plugin;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class PluginWorkerCallbackTest extends TestCase {
    public function testWorkerCallbackAcceptsScheduledUuidArgument(): void {
        $method = new ReflectionMethod( Plugin::class, 'runBackgroundWorker' );
        $parameters = $method->getParameters();

        $this->assertCount( 1, $parameters );
        $this->assertSame( 'string', (string) $parameters[0]->getType() );
    }
}
