<?php
declare(strict_types=1);

namespace Olama\PdfTools\Domain;

final class OutputFilenameGenerator {
    private array $used = [];

    public function generate( string $template, array $values ): string {
        $template = FilenameTemplate::validate( $template );
        $name = preg_replace_callback( '/\{([a-z_]+)\}/', fn( $m ) => (string) ( $values[ $m[1] ] ?? '' ), $template );
        $name = $this->sanitize( (string) $name, 220 );
        if ( '' === $name ) $name = 'document';
        $base = $name;
        $counter = 2;
        while ( isset( $this->used[ mb_strtolower( $name, 'UTF-8' ) ] ) ) $name = $this->truncate( $base, 210 ) . '-' . $counter++;
        $this->used[ mb_strtolower( $name, 'UTF-8' ) ] = true;
        return $name . '.pdf';
    }

    public function sanitize( string $value, int $maxBytes = 220 ): string {
        if ( class_exists( '\\Normalizer' ) ) $value = \Normalizer::normalize( $value, \Normalizer::FORM_C ) ?: $value;
        $value = preg_replace( '/[\x00-\x1F\x7F<>:"\\\\\/|?*]+/u', '-', $value );
        $value = preg_replace( '/\s+/u', ' ', (string) $value );
        $value = preg_replace( '/[-_. ]{2,}/u', '-', (string) $value );
        $value = trim( (string) $value, " .-_\t\n\r\0\x0B" );
        if ( in_array( strtoupper( $value ), [ 'CON','PRN','AUX','NUL','COM1','COM2','COM3','COM4','COM5','COM6','COM7','COM8','COM9','LPT1','LPT2','LPT3','LPT4','LPT5','LPT6','LPT7','LPT8','LPT9' ], true ) ) $value = '_' . $value;
        if ( '' === $value || '.' === $value || '..' === $value ) $value = 'document';
        return $this->truncate( $value, $maxBytes );
    }

    private function truncate( string $value, int $maxBytes ): string {
        while ( strlen( $value ) > $maxBytes ) $value = mb_substr( $value, 0, max( 1, mb_strlen( $value ) - 1 ), 'UTF-8' );
        return rtrim( $value, ' .-_' );
    }
}
