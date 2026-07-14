<?php
declare(strict_types=1);

$wpLoad = dirname( __DIR__, 5 ) . DIRECTORY_SEPARATOR . 'wp-load.php';
if ( ! is_file( $wpLoad ) ) {
    fwrite( STDERR, "wp-load.php missing\n" );
    exit( 2 );
}
require $wpLoad;

use Olama\PdfTools\Application\WatermarkProcessingService;
use Olama\PdfTools\Infrastructure\Qpdf\PageGeometryInspector;
use Olama\PdfTools\Infrastructure\TemporaryStorage;

$uuid = wp_generate_uuid4();
$dirs = ( new TemporaryStorage() )->initializeJobDirectory( $uuid );

try {
    $source = $dirs['source'] . DIRECTORY_SEPARATOR . 'arabic-source.pdf';
    $pdf = new TCPDF( 'P', 'pt', [ 595, 842 ], true, 'UTF-8', false );
    $pdf->setPrintHeader( false );
    $pdf->setPrintFooter( false );
    $pdf->AddPage();
    $pdf->SetFont( 'dejavusans', '', 20 );
    $pdf->Write( 20, 'Arabic watermark runtime fixture' );
    $pdf->Output( $source, 'F' );

    $snapshot = [
        'enabled'                 => true,
        'profile_uuid'            => '',
        'profile_name_snapshot'   => 'Arabic runtime test',
        'watermark_type'          => 'text',
        'application_mode'        => 'overlay',
        'page_scope'              => 'all_pages',
        'text_content'            => 'أكاديمية علماء المستقبل',
        'text_font_family'        => 'dejavusans',
        'text_font_size'          => 44,
        'text_color'              => '#777777',
        'text_opacity'            => 24,
        'text_rotation'           => -30,
        'text_position'           => 'center',
        'text_margin_x'           => 20,
        'text_margin_y'           => 20,
        'image_private_reference' => '',
        'image_hash'              => '',
        'image_mime_type'         => '',
        'image_width'             => 0,
        'image_height'            => 0,
        'image_scale'             => 20,
        'image_opacity'           => 20,
        'image_position'          => 'center',
        'image_margin_x'          => 20,
        'image_margin_y'          => 20,
        'snapshot_created_at'     => gmdate( 'c' ),
    ];
    $snapshot['snapshot_hash'] = hash(
        'sha256',
        wp_json_encode( $snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES )
    );

    $output = $dirs['output'] . DIRECTORY_SEPARATOR . 'arabic-overlay.pdf';
    ( new WatermarkProcessingService() )->apply(
        $source,
        $output,
        $snapshot,
        $uuid,
        $dirs['staging'] . DIRECTORY_SEPARATOR . 'layers'
    );

    echo wp_json_encode( [
        'arabic_text'        => $snapshot['text_content'],
        'pages'              => count( ( new PageGeometryInspector() )->inspect( $output ) ),
        'generated_pdf'      => $output,
        'automated_result'   => 'EXECUTED_AND_PASSED',
        'visual_result'      => 'MANUAL_VISUAL_VERIFICATION_REQUIRED',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) . PHP_EOL;
} catch ( Throwable $e ) {
    fwrite( STDERR, get_class( $e ) . ': ' . $e->getMessage() . PHP_EOL );
    exit( 1 );
}
