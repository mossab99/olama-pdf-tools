<?php
declare(strict_types=1);

namespace Olama\PdfTools\Domain;

use InvalidArgumentException;

final class FilenameTemplate {
    public const DEFAULT_TEMPLATE = '{number}-{grade}-{subject}-{unit_name}-{lesson_name}';
    public const PLACEHOLDERS = [ 'number','academic_year','semester','grade','subject','unit_number','unit_name','lesson_number','lesson_name','row_type' ];

    public static function validate( string $template ): string {
        $template = trim( $template );
        if ( '' === $template || strlen( $template ) > 500 || preg_match( '#[\\\\/]#u', $template ) || str_contains( $template, '..' ) ) {
            throw new InvalidArgumentException( 'Filename template is empty or contains unsafe path characters.' );
        }
        preg_match_all( '/\{([a-z_]+)\}/', $template, $matches );
        foreach ( $matches[1] as $placeholder ) {
            if ( ! in_array( $placeholder, self::PLACEHOLDERS, true ) ) throw new InvalidArgumentException( 'Filename template contains an unsupported placeholder.' );
        }
        if ( ! in_array( 'number', $matches[1], true ) ) throw new InvalidArgumentException( 'Filename template must contain {number}.' );
        return $template;
    }
}
