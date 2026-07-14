<?php
declare(strict_types=1);

namespace Olama\PdfTools\Infrastructure\Qpdf;

use Exception;
use Olama\PdfTools\Support\ErrorCodes;

class QpdfCommandBuilder {
    private string $binary;
    private array $caps;

    public function __construct( ?string $binaryPath = null, ?array $caps = null ) {
        if ( null !== $binaryPath ) {
            $this->binary = $binaryPath;
            $this->caps = $caps ?: [
                'password_file' => true,
                'split_pages'   => true,
                'split_pages_n' => true,
            ];
            return;
        }
        $binary = QpdfLocator::locate();
        if ( ! $binary ) {
            throw new Exception( __( 'QPDF binary is not available on the server.', 'olama-pdf-tools' ), 500 );
        }
        $this->binary = $binary;
        $this->caps = QpdfCapabilities::get();
    }

    /**
     * Build base arguments including binary and password configuration.
     */
    private function buildBaseArgs( string $sourcePath, ?string $passwordFilePath = null, ?string $passwordDirect = null ): array {
        $args = [ $this->binary ];

        if ( ! empty( $passwordFilePath ) && $this->caps['password_file'] ) {
            $args[] = "--password-file=" . $passwordFilePath;
        } elseif ( ! empty( $passwordDirect ) ) {
            $args[] = "--password=" . $passwordDirect;
        }

        return $args;
    }

    /**
     * Build command to show encryption info.
     */
    public function showEncryption( string $sourcePath ): array {
        return [ $this->binary, '--show-encryption', $sourcePath ];
    }

    /**
     * Build command to show pages (inspect page count).
     */
    public function showPages( string $sourcePath, ?string $passwordFilePath = null, ?string $passwordDirect = null ): array {
        $args = $this->buildBaseArgs( $sourcePath, $passwordFilePath, $passwordDirect );
        $args[] = '--show-pages';
        $args[] = $sourcePath;
        return $args;
    }

    public function check(string $sourcePath):array{return[$this->binary,'--check',$sourcePath];}
    public function overlay(string $sourcePath,string $layerPath,string $outputPath,bool $firstPageOnly=false):array{return$this->watermark('overlay',$sourcePath,$layerPath,$outputPath,$firstPageOnly);}
    public function underlay(string $sourcePath,string $layerPath,string $outputPath,bool $firstPageOnly=false):array{return$this->watermark('underlay',$sourcePath,$layerPath,$outputPath,$firstPageOnly);}
    private function watermark(string $mode,string $source,string $layer,string $output,bool $first):array{$args=[$this->binary,$source,"--{$mode}",$layer];if($first)$args[]='--to=1';$args[]='--';$args[]=$output;return$args;}

    /**
     * Build command to check if password is correct.
     */
    public function checkPassword( string $sourcePath, ?string $passwordFilePath = null, ?string $passwordDirect = null ): array {
        $args = $this->buildBaseArgs( $sourcePath, $passwordFilePath, $passwordDirect );
        $args[] = '--check-password';
        $args[] = $sourcePath;
        return $args;
    }

    /**
     * Build command to split every page.
     * Generates a template command. If split_pages capability is active, we return a single run command.
     * Otherwise, caller will run page extraction for each page individually.
     */
    public function splitEveryPage( string $sourcePath, string $outputPattern, ?string $passwordFilePath = null, ?string $passwordDirect = null ): array {
        $args = $this->buildBaseArgs( $sourcePath, $passwordFilePath, $passwordDirect );
        $args[] = $sourcePath;
        $args[] = '--split-pages';
        $args[] = '--';
        $args[] = $outputPattern;
        return $args;
    }

    /**
     * Build command to extract specific pages into one output file.
     */
    public function extractPages( string $sourcePath, array $pages, string $outputPath, ?string $passwordFilePath = null, ?string $passwordDirect = null ): array {
        $args = $this->buildBaseArgs( $sourcePath, $passwordFilePath, $passwordDirect );
        $args[] = $sourcePath;
        $args[] = '--pages';
        $args[] = '.';
        
        // Format pages array to QPDF ranges string (e.g. [1, 3, 5, 6] -> '1,3,5-6')
        $args[] = $this->formatPageRanges( $pages );
        
        $args[] = '--';
        $args[] = $outputPath;
        return $args;
    }

    /**
     * Build command to split into fixed size chunks using QPDF --split-pages=N.
     */
    public function splitFixedSize( string $sourcePath, int $size, string $outputPattern, ?string $passwordFilePath = null, ?string $passwordDirect = null ): array {
        $args = $this->buildBaseArgs( $sourcePath, $passwordFilePath, $passwordDirect );
        $args[] = $sourcePath;
        $args[] = "--split-pages={$size}";
        $args[] = '--';
        $args[] = $outputPattern;
        return $args;
    }

    /**
     * Formats an array of positive integers into a minimal QPDF ranges string.
     * E.g. [1, 2, 3, 5, 7, 8] -> "1-3,5,7-8"
     */
    private function formatPageRanges( array $pages ): string {
        if ( empty( $pages ) ) {
            return '';
        }

        $ranges = [];
        $start = $pages[0];
        $prev = $pages[0];

        for ( $i = 1; $i < count( $pages ); $i++ ) {
            $curr = $pages[$i];
            if ( $curr === $prev + 1 ) {
                $prev = $curr;
            } else {
                if ( $start === $prev ) {
                    $ranges[] = (string) $start;
                } else {
                    $ranges[] = "{$start}-{$prev}";
                }
                $start = $curr;
                $prev = $curr;
            }
        }

        if ( $start === $prev ) {
            $ranges[] = (string) $start;
        } else {
            $ranges[] = "{$start}-{$prev}";
        }

        return implode( ',', $ranges );
    }
}
