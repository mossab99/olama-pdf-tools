<?php
declare(strict_types=1);

namespace Olama\PdfTools\Infrastructure;

use Exception;

class TemporaryStorage {
    private string $tempRoot;

    public function __construct() {
        // Resolve private root path: WP_TEMP_DIR or fallback to system temp
        $root = defined( 'WP_TEMP_DIR' ) ? WP_TEMP_DIR : sys_get_temp_dir();
        $this->tempRoot = rtrim( $root, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR . 'olama-pdf-tools';
    }

    /**
     * Get private root directory.
     */
    public function getRootPath(): string {
        return $this->tempRoot;
    }

    /**
     * Get job directory path.
     */
    public function getJobDirectory( string $jobUuid ): string {
        return $this->tempRoot . DIRECTORY_SEPARATOR . $jobUuid;
    }

    /**
     * Create private subdirectories for a job.
     */
    public function initializeJobDirectory( string $jobUuid ): array {
        $jobDir = $this->getJobDirectory( $jobUuid );

        $subdirs = [
            'source'  => $jobDir . DIRECTORY_SEPARATOR . 'source',
            'secrets' => $jobDir . DIRECTORY_SEPARATOR . 'secrets',
            'staging' => $jobDir . DIRECTORY_SEPARATOR . 'staging',
            'output'  => $jobDir . DIRECTORY_SEPARATOR . 'output',
            'package' => $jobDir . DIRECTORY_SEPARATOR . 'package',
        ];

        foreach ( $subdirs as $dir ) {
            if ( ! is_dir( $dir ) ) {
                if ( ! wp_mkdir_p( $dir ) ) {
                    throw new Exception( __( 'Failed to create private job directory.', 'olama-pdf-tools' ), 500 );
                }
                // Secure permissions (only read/write for owner where supported)
                @chmod( $dir, 0700 );
            }
        }

        return $subdirs;
    }

    /**
     * Clean up a job directory recursively.
     */
    public function deleteJobDirectory( string $jobUuid ): void {
        $jobDir = $this->getJobDirectory( $jobUuid );
        if ( is_dir( $jobDir ) ) {
            $this->deleteRecursive( $jobDir, $jobDir );
        }
    }

    /**
     * Verify that a target file path is contained within a specific job directory.
     * Prevents directory traversal attacks.
     */
    public function verifyContainment( string $filePath, string $jobUuid ): bool {
        $jobDir = $this->getJobDirectory( $jobUuid );
        
        // Resolve realpaths
        $realJobDir = realpath( $jobDir );
        if ( ! $realJobDir ) {
            // Job dir doesn't exist yet, it cannot contain anything
            return false;
        }

        // Resolve file path or its parent directory if file does not exist yet
        $fileDir = is_file( $filePath ) ? dirname( $filePath ) : $filePath;
        $realFileDir = realpath( $fileDir );
        
        if ( ! $realFileDir ) {
            // Find first existing parent directory to resolve realpath
            $parent = $fileDir;
            while ( ! empty( $parent ) && ! is_dir( $parent ) ) {
                $parent = dirname( $parent );
            }
            if ( ! empty( $parent ) ) {
                $realFileDir = realpath( $parent );
            }
        }

        if ( ! $realFileDir ) {
            return false;
        }

        // Check if the real path of the file starts with the real path of the job dir
        $realJobDir = rtrim( $realJobDir, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
        $realFileDir = rtrim( $realFileDir, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;

        return strpos( $realFileDir, $realJobDir ) === 0;
    }

    /**
     * Safely delete directories and files recursively, enforcing containment.
     */
    private function deleteRecursive( string $dir, string $expectedRoot ): void {
        if ( ! is_dir( $dir ) ) {
            return;
        }

        // Strict containment check to verify we are not deleting outside expected job directory
        $realRoot = realpath( $expectedRoot );
        $realCurrent = realpath( $dir );

        if ( ! $realRoot || ! $realCurrent ) {
            return;
        }

        $realRoot = rtrim( $realRoot, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
        $realCurrent = rtrim( $realCurrent, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;

        if ( strpos( $realCurrent, $realRoot ) !== 0 ) {
            return; // Out of bounds
        }

        // Never follow symbolic links
        if ( is_link( rtrim( $dir, DIRECTORY_SEPARATOR ) ) ) {
            @unlink( $dir );
            return;
        }

        $items = array_diff( scandir( $dir ), [ '.', '..' ] );
        foreach ( $items as $item ) {
            $path = $dir . DIRECTORY_SEPARATOR . $item;
            if ( is_link( $path ) ) {
                @unlink( $path );
            } elseif ( is_dir( $path ) ) {
                $this->deleteRecursive( $path, $expectedRoot );
            } else {
                @unlink( $path );
            }
        }

        @rmdir( $dir );
    }
}
