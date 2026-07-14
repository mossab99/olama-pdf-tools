<?php
declare(strict_types=1);

namespace Olama\PdfTools\Infrastructure\Qpdf;

class QpdfCapabilities {
    private const TRANSIENT_NAME = 'olama_pdf_capabilities';

    private static ?array $cached = null;

    /**
     * Get the detected capabilities.
     */
    public static function get(): array {
        if ( null !== self::$cached ) {
            return self::$cached;
        }

        $cached = get_transient( self::TRANSIENT_NAME );
        if ( is_array( $cached ) ) {
            self::$cached = $cached;
            return $cached;
        }

        $scanned = self::scan();
        set_transient( self::TRANSIENT_NAME, $scanned, DAY_IN_SECONDS );
        self::$cached = $scanned;
        return $scanned;
    }

    /**
     * Clear cached capabilities.
     */
    public static function clear(): void {
        delete_transient( self::TRANSIENT_NAME );
        self::$cached = null;
    }

    /**
     * Force rescan and return results.
     */
    public static function rescan(): array {
        self::clear();
        return self::get();
    }

    /**
     * Generate a minimal valid PDF string for testing.
     */
    public static function getMinimalPdfContent(): string {
        return "%PDF-1.4\n" .
               "1 0 obj <</Type /Catalog /Pages 2 0 R>> endobj\n" .
               "2 0 obj <</Type /Pages /Kids [3 0 R] /Count 1>> endobj\n" .
               "3 0 obj <</Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources <<>> /Contents 4 0 R>> endobj\n" .
               "4 0 obj <</Length 24>> stream\n" .
               "BT /F1 12 Tf ET\n" .
               "endstream\n" .
               "endobj\n" .
               "xref\n" .
               "0 5\n" .
               "0000000000 65535 f \n" .
               "0000000009 00000 n \n" .
               "0000000056 00000 n \n" .
               "0000000111 00000 n \n" .
               "0000000212 00000 n \n" .
               "trailer <</Size 5 /Root 1 0 R>>\n" .
               "startxref\n" .
               "284\n" .
               "%%EOF";
    }

    /**
     * Perform the actual capability scan.
     */
    private static function scan(): array {
        $binary = QpdfLocator::locate();

        $caps = [
            'binary_found'        => ! empty( $binary ),
            'binary_path'         => $binary ?: '',
            'version'             => 'unknown',
            'pdf_validation'      => false,
            'page_count'          => false,
            'encryption_check'    => false,
            'split_pages'         => false,
            'split_pages_n'       => false,
            'password_file'       => false,
            'json_output'         => false,
            'page_selection'      => false,
            'overlay'             => false,
            'underlay'            => false,
        ];

        if ( ! $binary ) {
            return $caps;
        }

        // 1. Get QPDF Version
        $result = self::runCmd( [ $binary, '--version' ] );
        if ( 0 === $result['exit_code'] ) {
            // e.g. "qpdf version 11.1.1" or similar
            if ( preg_match( '/version\s+([0-9.]+)/i', $result['stdout'], $matches ) ) {
                $caps['version'] = $matches[1];
            } else {
                $caps['version'] = trim( $result['stdout'] );
            }
        }

        // Create a temporary test PDF
        $tempFile = tempnam( sys_get_temp_dir(), 'qpdf_cap_' ) . '.pdf';
        file_put_contents( $tempFile, self::getMinimalPdfContent() );

        try {
            // 2. Test PDF Validation
            $result = self::runCmd( [ $binary, '--check', $tempFile ] );
            $caps['pdf_validation'] = ( 0 === $result['exit_code'] || 3 === $result['exit_code'] ); // qpdf returns 3 for warnings

            // 3. Test Page Count Inspection
            $result = self::runCmd( [ $binary, '--show-pages', $tempFile ] );
            $caps['page_count'] = ( ( 0 === $result['exit_code'] || 3 === $result['exit_code'] ) && stripos( $result['stdout'], 'page 1' ) !== false );

            // 4. Test Encryption Inspection
            $result = self::runCmd( [ $binary, '--show-encryption', $tempFile ] );
            $caps['encryption_check'] = ( ( 0 === $result['exit_code'] || 3 === $result['exit_code'] ) && stripos( $result['stdout'], 'not encrypted' ) !== false );

            // 5. Test JSON Output support
            $result = self::runCmd( [ $binary, '--json', '--show-pages', $tempFile ] );
            $caps['json_output'] = ( 0 === $result['exit_code'] || 3 === $result['exit_code'] );

            // 6. Test Password File support
            $pwFile = tempnam( sys_get_temp_dir(), 'qpdf_pw_' );
            file_put_contents( $pwFile, "testpassword" );
            $result = self::runCmd( [ $binary, "--password-file={$pwFile}", '--check', $tempFile ] );
            $caps['password_file'] = ( 0 === $result['exit_code'] || 3 === $result['exit_code'] );
            @unlink( $pwFile );

            // 7. Test page selection & extraction
            $outFile = tempnam( sys_get_temp_dir(), 'qpdf_out_' ) . '.pdf';
            $result = self::runCmd( [ $binary, $tempFile, '--pages', '.', '1', '--', $outFile ] );
            $caps['page_selection'] = ( ( 0 === $result['exit_code'] || 3 === $result['exit_code'] ) && is_file( $outFile ) && filesize( $outFile ) > 0 );
            @unlink( $outFile );

            // 8. Test split-pages
            $outPattern = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qpdf_split_' . uniqid() . '_%d.pdf';
            $result = self::runCmd( [ $binary, $tempFile, '--split-pages', '--', $outPattern ] );
            $expectedSplit = str_replace( '%d', '1', $outPattern );
            if ( is_file( $expectedSplit ) ) {
                $caps['split_pages'] = true;
                @unlink( $expectedSplit );
            }

            // 9. Test split-pages=N
            $outPatternN = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qpdf_split_n_' . uniqid() . '_%d.pdf';
            $result = self::runCmd( [ $binary, $tempFile, '--split-pages=1', '--', $outPatternN ] );
            $expectedSplitN = str_replace( '%d', '1', $outPatternN );
            if ( is_file( $expectedSplitN ) ) {
                $caps['split_pages_n'] = true;
                @unlink( $expectedSplitN );
            }

            foreach(['overlay','underlay'] as $mode){$layer=tempnam(sys_get_temp_dir(),'qpdf_wm_').'.pdf';file_put_contents($layer,self::getMinimalPdfContent());$wmOut=tempnam(sys_get_temp_dir(),'qpdf_wm_out_').'.pdf';$result=self::runCmd([$binary,$tempFile,"--{$mode}",$layer,'--',$wmOut]);$caps[$mode]=(0===$result['exit_code']||3===$result['exit_code'])&&is_file($wmOut)&&filesize($wmOut)>0;@unlink($layer);@unlink($wmOut);}

        } catch ( \Throwable $e ) {
            // Failures caught gracefully
        } finally {
            @unlink( $tempFile );
        }

        return $caps;
    }

    /**
     * Run a basic process execution synchronously for testing capabilities.
     */
    private static function runCmd( array $cmd ): array {
        $result = QpdfRunner::run( $cmd, null, 10 );
        return [
            'exit_code' => $result->exitCode,
            'stdout'    => $result->stdout,
            'stderr'    => $result->stderr,
        ];
    }
}
