<?php
declare(strict_types=1);

namespace Olama\PdfTools\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfCommandBuilder;

class QpdfCommandBuilderTest extends TestCase {
    private QpdfCommandBuilder $builder;
    private string $qpdfStub = '/usr/bin/qpdf';

    protected function setUp(): void {
        parent::setUp();
        // Inject stub qpdf path for isolated tests
        $this->builder = new QpdfCommandBuilder( $this->qpdfStub );
    }

    /**
     * Test generated check password arguments.
     */
    public function testCheckPasswordCommand(): void {
        $source = '/tmp/source.pdf';
        
        // Direct password
        $cmd = $this->builder->checkPassword( $source, null, 'pwd123' );
        $expected = [ $this->qpdfStub, '--password=pwd123', '--check-password', $source ];
        $this->assertEquals( $expected, $cmd );

        // Password file
        $pwFile = '/tmp/pw.txt';
        $cmd = $this->builder->checkPassword( $source, $pwFile, null );
        $expected = [ $this->qpdfStub, '--password-file=' . $pwFile, '--check-password', $source ];
        $this->assertEquals( $expected, $cmd );
    }

    /**
     * Test split every page command parameters.
     */
    public function testSplitEveryPageCommand(): void {
        $source = '/tmp/source.pdf';
        $pattern = '/tmp/page-%d.pdf';
        
        $cmd = $this->builder->splitEveryPage( $source, $pattern );
        $expected = [ $this->qpdfStub, $source, '--split-pages', '--', $pattern ];
        $this->assertEquals( $expected, $cmd );
    }

    /**
     * Test page range formatting and extraction command parameters.
     */
    public function testExtractPagesCommand(): void {
        $source = '/tmp/source.pdf';
        $output = '/tmp/out.pdf';
        
        // Single pages list: [1, 2, 3, 5, 7, 8] -> range formatted: '1-3,5,7-8'
        $cmd = $this->builder->extractPages( $source, [ 1, 2, 3, 5, 7, 8 ], $output );
        $expected = [ $this->qpdfStub, $source, '--pages', '.', '1-3,5,7-8', '--', $output ];
        $this->assertEquals( $expected, $cmd );

        // User-selected order must be retained.
        $cmd = $this->builder->extractPages( $source, [ 3, 1, 2 ], $output );
        $this->assertSame( '3,1-2', $cmd[4] );
    }

    /**
     * Test fixed size split command parameters.
     */
    public function testSplitFixedSizeCommand(): void {
        $source = '/tmp/source.pdf';
        $pattern = '/tmp/pages-%d.pdf';
        
        $cmd = $this->builder->splitFixedSize( $source, 5, $pattern );
        $expected = [ $this->qpdfStub, $source, '--split-pages=5', '--', $pattern ];
        $this->assertEquals( $expected, $cmd );
    }
    public function testWatermarkCommands():void{$this->assertSame([$this->qpdfStub,'/tmp/source.pdf','--overlay','/tmp/layer.pdf','--','/tmp/out.pdf'],$this->builder->overlay('/tmp/source.pdf','/tmp/layer.pdf','/tmp/out.pdf'));$this->assertSame([$this->qpdfStub,'/tmp/source.pdf','--underlay','/tmp/layer.pdf','--to=1','--','/tmp/out.pdf'],$this->builder->underlay('/tmp/source.pdf','/tmp/layer.pdf','/tmp/out.pdf',true));}
}
