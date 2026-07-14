<?php
declare(strict_types=1);

namespace Olama\PdfTools\Support;

class FileSize {
    /**
     * Format bytes to a human readable string.
     */
    public static function format( int $bytes, int $decimals = 2 ): string {
        if ( $bytes < 0 ) {
            return '0 B';
        }
        $size = [ 'B', 'KB', 'MB', 'GB', 'TB' ];
        $factor = (int) floor( ( strlen( (string) $bytes ) - 1 ) / 3 );
        if ( $factor >= count( $size ) ) {
            $factor = count( $size ) - 1;
        }
        return sprintf( "%.{$decimals}f %s", $bytes / ( 1024 ** $factor ), $size[$factor] );
    }
}
