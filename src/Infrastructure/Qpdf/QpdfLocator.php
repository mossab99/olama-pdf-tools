<?php
declare(strict_types=1);

namespace Olama\PdfTools\Infrastructure\Qpdf;

use Olama\PdfTools\Support\Settings;

class QpdfLocator {
    /**
     * Locate the QPDF binary.
     * Returns the absolute path if valid, or null if not found/invalid.
     */
    public static function locate(): ?string {
        // 1. Check settings first
        $configured = Settings::get( 'qpdf_path' );
        if ( ! empty( $configured ) ) {
            if ( self::validateBinary( $configured ) ) {
                return $configured;
            }
            // If it's a directory, try appending the binary name
            if ( is_dir( $configured ) ) {
                $isWindows = strtoupper( substr( PHP_OS, 0, 3 ) ) === 'WIN';
                $binaryName = $isWindows ? 'qpdf.exe' : 'qpdf';
                $appended = rtrim( $configured, '/\\' ) . DIRECTORY_SEPARATOR . $binaryName;
                if ( self::validateBinary( $appended ) ) {
                    return $appended;
                }
            }
            return null;
        }

        // 2. Try common system search directories
        $commonPaths = [
            '/usr/bin/qpdf',
            '/usr/local/bin/qpdf',
            '/opt/homebrew/bin/qpdf',
            'C:\\Program Files\\qpdf\\bin\\qpdf.exe',
            'C:\\Program Files (x86)\\qpdf\\bin\\qpdf.exe',
        ];

        foreach ( $commonPaths as $path ) {
            if ( self::validateBinary( $path ) ) {
                return $path;
            }
        }

        // 3. Try to discover via system command (which/where)
        $discovered = self::discoverFromSystem();
        if ( $discovered && self::validateBinary( $discovered ) ) {
            return $discovered;
        }

        return null;
    }

    /**
     * Validate if a given path is a valid QPDF binary.
     */
    public static function validateBinary( string $path ): bool {
        // Must be absolute path
        if ( ! self::isAbsolutePath( $path ) ) {
            return false;
        }

        // Must exist and be a regular file
        $resolved = realpath( $path );
        if ( ! $resolved || ! is_file( $resolved ) ) {
            return false;
        }

        // Verify if executable (on Windows, php is_executable() works on files)
        if ( ! is_executable( $resolved ) ) {
            // Note: sometimes on Windows is_executable may fail depending on permissions,
            // but normally it is true for executables. Let's make it warning/soft or trust it.
            // On Windows, if extension is exe, we can allow it as a fallback.
            $isWindows = strtoupper( substr( PHP_OS, 0, 3 ) ) === 'WIN';
            if ( ! $isWindows ) {
                return false;
            }
        }

        // Execute qpdf --version to confirm identity
        $descriptors = [
            1 => [ 'pipe', 'w' ],
            2 => [ 'pipe', 'w' ]
        ];

        // proc_open on Windows can run executable directly
        $process = @proc_open( [ $resolved, '--version' ], $descriptors, $pipes );
        if ( ! is_resource( $process ) ) {
            // Fallback for environment constraints: try shell execution
            $escaped = escapeshellarg( $resolved );
            $process = @proc_open( "$escaped --version", $descriptors, $pipes );
            if ( ! is_resource( $process ) ) {
                return false;
            }
        }

        $stdout = stream_get_contents( $pipes[1] );
        $stderr = stream_get_contents( $pipes[2] );
        fclose( $pipes[1] );
        fclose( $pipes[2] );
        $exitCode = proc_close( $process );

        if ( $exitCode === 0 && stripos( $stdout, 'qpdf' ) !== false ) {
            return true;
        }

        return false;
    }

    /**
     * Check if a path is absolute.
     */
    private static function isAbsolutePath( string $path ): bool {
        if ( '' === $path ) {
            return false;
        }

        // Unix style absolute path
        if ( $path[0] === '/' || $path[0] === '\\' ) {
            return true;
        }

        // Windows style drive letter absolute path (e.g. C:\...)
        if ( strlen( $path ) > 2 && $path[1] === ':' && ( $path[2] === '\\' || $path[2] === '/' ) ) {
            return true;
        }

        return false;
    }

    /**
     * Try to locate QPDF via environment system search.
     */
    private static function discoverFromSystem(): ?string {
        $isWindows = strtoupper( substr( PHP_OS, 0, 3 ) ) === 'WIN';
        $cmd = $isWindows ? 'where qpdf' : 'which qpdf';

        $descriptors = [
            1 => [ 'pipe', 'w' ],
            2 => [ 'pipe', 'w' ]
        ];

        $process = @proc_open( $cmd, $descriptors, $pipes );
        if ( ! is_resource( $process ) ) {
            return null;
        }

        $stdout = trim( stream_get_contents( $pipes[1] ) );
        fclose( $pipes[1] );
        fclose( $pipes[2] );
        $exitCode = proc_close( $process );

        if ( $exitCode === 0 && '' !== $stdout ) {
            // where command can return multiple lines, take the first one
            $lines = explode( "\n", $stdout );
            return trim( $lines[0] );
        }

        return null;
    }
}
