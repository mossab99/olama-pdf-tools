<?php
declare(strict_types=1);

namespace Olama\PdfTools\Domain;

use Exception;

class PageRangeParser {
    /**
     * Parses a page range string into a list of page groups.
     * Each group is an array of page numbers.
     *
     * Used for split mode: page_groups.
     *
     * @param string $input Comma-separated range string (e.g., "1-3,5,8-10")
     * @param int $maxPage Total pages in the source document
     * @param int $maxOutputs Maximum allowed output files
     * @return array Array of arrays, where each sub-array is a list of page numbers
     * @throws Exception
     */
    public static function parseGroups( string $input, int $maxPage, int $maxOutputs ): array {
        $trimmed = trim( $input );
        if ( '' === $trimmed ) {
            throw new Exception( __( 'Page range input cannot be empty.', 'olama-pdf-tools' ), 400 );
        }

        // Validate characters: only digits, commas, hyphens, and spaces allowed
        if ( ! preg_match( '/^[0-9,\-\s]+$/', $trimmed ) ) {
            throw new Exception( __( 'Page range contains invalid characters.', 'olama-pdf-tools' ), 400 );
        }

        // Split by comma
        $tokens = explode( ',', $trimmed );
        $groups = [];
        $allReferencedPages = [];

        foreach ( $tokens as $token ) {
            $token = trim( $token );
            if ( '' === $token ) {
                throw new Exception( __( 'Empty page range group found.', 'olama-pdf-tools' ), 400 );
            }

            $pagesInGroup = [];

            if ( false !== strpos( $token, '-' ) ) {
                // Range token (e.g., "1-3")
                $parts = explode( '-', $token );
                if ( count( $parts ) !== 2 ) {
                    throw new Exception( __( 'Invalid range format.', 'olama-pdf-tools' ), 400 );
                }

                $startStr = trim( $parts[0] );
                $endStr = trim( $parts[1] );

                if ( '' === $startStr || '' === $endStr || ! ctype_digit( $startStr ) || ! ctype_digit( $endStr ) ) {
                    throw new Exception( __( 'Range bounds must be positive integers.', 'olama-pdf-tools' ), 400 );
                }

                $start = (int) $startStr;
                $end = (int) $endStr;

                if ( $start < 1 || $end < 1 ) {
                    throw new Exception( __( 'Page numbers must start at 1.', 'olama-pdf-tools' ), 400 );
                }

                if ( $start > $end ) {
                    throw new Exception( sprintf( __( 'Reversed range detected: %d-%d. Start page must be less than or equal to end page.', 'olama-pdf-tools' ), $start, $end ), 400 );
                }

                if ( $start > $maxPage || $end > $maxPage ) {
                    throw new Exception( sprintf( __( 'Page range exceeds document length. Total pages: %d.', 'olama-pdf-tools' ), $maxPage ), 400 );
                }

                for ( $i = $start; $i <= $end; $i++ ) {
                    $pagesInGroup[] = $i;
                }
            } else {
                // Single page token (e.g., "5")
                if ( ! ctype_digit( $token ) ) {
                    throw new Exception( __( 'Page reference must be a positive integer.', 'olama-pdf-tools' ), 400 );
                }

                $page = (int) $token;

                if ( $page < 1 ) {
                    throw new Exception( __( 'Page numbers must start at 1.', 'olama-pdf-tools' ), 400 );
                }

                if ( $page > $maxPage ) {
                    throw new Exception( sprintf( __( 'Page %d exceeds document length. Total pages: %d.', 'olama-pdf-tools' ), $page, $maxPage ), 400 );
                }

                $pagesInGroup[] = $page;
            }

            // Check for overlap within the group itself (e.g., should not happen but just in case)
            foreach ( $pagesInGroup as $p ) {
                if ( isset( $allReferencedPages[$p] ) ) {
                    throw new Exception( sprintf( __( 'Overlap detected. Page %d is referenced multiple times.', 'olama-pdf-tools' ), $p ), 400 );
                }
                $allReferencedPages[$p] = true;
            }

            $groups[] = $pagesInGroup;
        }

        if ( count( $groups ) > $maxOutputs ) {
            throw new Exception( sprintf( __( 'This operation would create %d output files, exceeding the configured limit of %d.', 'olama-pdf-tools' ), count( $groups ), $maxOutputs ), 400 );
        }

        return $groups;
    }

    /**
     * Parses a page range string into a single flat list of page numbers.
     * Checks for duplicates and retains order.
     *
     * Used for split mode: extract_selected.
     *
     * @param string $input Comma-separated range string (e.g., "1,3,5-8,12")
     * @param int $maxPage Total pages in the source document
     * @return array Flat array of page numbers
     * @throws Exception
     */
    public static function parseSingle( string $input, int $maxPage ): array {
        $trimmed = trim( $input );
        if ( '' === $trimmed ) {
            throw new Exception( __( 'Page range input cannot be empty.', 'olama-pdf-tools' ), 400 );
        }

        if ( ! preg_match( '/^[0-9,\-\s]+$/', $trimmed ) ) {
            throw new Exception( __( 'Page range contains invalid characters.', 'olama-pdf-tools' ), 400 );
        }

        $tokens = explode( ',', $trimmed );
        $flatPages = [];
        $seen = [];

        foreach ( $tokens as $token ) {
            $token = trim( $token );
            if ( '' === $token ) {
                throw new Exception( __( 'Empty page range group found.', 'olama-pdf-tools' ), 400 );
            }

            if ( false !== strpos( $token, '-' ) ) {
                $parts = explode( '-', $token );
                if ( count( $parts ) !== 2 ) {
                    throw new Exception( __( 'Invalid range format.', 'olama-pdf-tools' ), 400 );
                }

                $startStr = trim( $parts[0] );
                $endStr = trim( $parts[1] );

                if ( '' === $startStr || '' === $endStr || ! ctype_digit( $startStr ) || ! ctype_digit( $endStr ) ) {
                    throw new Exception( __( 'Range bounds must be positive integers.', 'olama-pdf-tools' ), 400 );
                }

                $start = (int) $startStr;
                $end = (int) $endStr;

                if ( $start < 1 || $end < 1 ) {
                    throw new Exception( __( 'Page numbers must start at 1.', 'olama-pdf-tools' ), 400 );
                }

                if ( $start > $end ) {
                    throw new Exception( sprintf( __( 'Reversed range detected: %d-%d. Start page must be less than or equal to end page.', 'olama-pdf-tools' ), $start, $end ), 400 );
                }

                if ( $start > $maxPage || $end > $maxPage ) {
                    throw new Exception( sprintf( __( 'Page range exceeds document length. Total pages: %d.', 'olama-pdf-tools' ), $maxPage ), 400 );
                }

                for ( $i = $start; $i <= $end; $i++ ) {
                    if ( isset( $seen[$i] ) ) {
                        throw new Exception( sprintf( __( 'Duplicate page %d detected.', 'olama-pdf-tools' ), $i ), 400 );
                    }
                    $seen[$i] = true;
                    $flatPages[] = $i;
                }
            } else {
                if ( ! ctype_digit( $token ) ) {
                    throw new Exception( __( 'Page reference must be a positive integer.', 'olama-pdf-tools' ), 400 );
                }

                $page = (int) $token;

                if ( $page < 1 ) {
                    throw new Exception( __( 'Page numbers must start at 1.', 'olama-pdf-tools' ), 400 );
                }

                if ( $page > $maxPage ) {
                    throw new Exception( sprintf( __( 'Page %d exceeds document length. Total pages: %d.', 'olama-pdf-tools' ), $page, $maxPage ), 400 );
                }

                if ( isset( $seen[$page] ) ) {
                    throw new Exception( sprintf( __( 'Duplicate page %d detected.', 'olama-pdf-tools' ), $page ), 400 );
                }
                $seen[$page] = true;
                $flatPages[] = $page;
            }
        }

        return $flatPages;
    }
}
