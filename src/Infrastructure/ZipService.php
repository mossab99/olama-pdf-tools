<?php
declare(strict_types=1);

namespace Olama\PdfTools\Infrastructure;

use Exception;
use ZipArchive;

class ZipService {
    public function buildZipWithNames( array $entries, string $zipOutputPath, string $jobUuid ): bool {
        if ( ! self::isAvailable() ) throw new Exception( __( 'PHP ZipArchive extension is missing.', 'olama-pdf-tools' ), 500 );
        if ( empty( $entries ) ) throw new Exception( __( 'No files specified to pack in ZIP.', 'olama-pdf-tools' ), 400 );
        $storage=new TemporaryStorage();
        if(!$storage->verifyContainment($zipOutputPath,$jobUuid))throw new Exception(__('ZIP destination path out of containment bounds.','olama-pdf-tools'),403);
        $zip=new ZipArchive();$res=$zip->open($zipOutputPath,ZipArchive::CREATE|ZipArchive::OVERWRITE);
        if(true!==$res)throw new Exception(__('Failed to open ZIP archive for writing.','olama-pdf-tools'),500);
        foreach($entries as $entry){$file=(string)($entry['path']??'');$name=str_replace('\\','/',(string)($entry['name']??''));if(!is_file($file)||!$storage->verifyContainment($file,$jobUuid)||''===$name||str_starts_with($name,'/')||str_contains($name,'../')){$zip->close();throw new Exception(__('ZIP entry failed security validation.','olama-pdf-tools'),403);}if(!$zip->addFile($file,$name)){$zip->close();throw new Exception(__('Failed to add an output to the ZIP.','olama-pdf-tools'),500);}}
        if(!$zip->close())throw new Exception(__('Failed to write ZIP archive.','olama-pdf-tools'),500);$check=new ZipArchive();if(true!==$check->open($zipOutputPath))throw new Exception(__('ZIP validation failed.','olama-pdf-tools'),500);$count=$check->numFiles;$check->close();if($count!==count($entries))throw new Exception(__('ZIP entry count validation failed.','olama-pdf-tools'),500);return true;
    }
    /**
     * Check if ZipArchive class exists.
     */
    public static function isAvailable(): bool {
        return class_exists( 'ZipArchive' );
    }

    /**
     * Package a list of files into a ZIP archive and verify its integrity.
     *
     * @param array $filesToPackage Absolute file paths of PDFs to zip
     * @param string $zipOutputPath Destination path for the ZIP package
     * @param string $jobUuid Job UUID for containment checks
     * @return bool True on successful creation and validation
     * @throws Exception
     */
    public function buildZip( array $filesToPackage, string $zipOutputPath, string $jobUuid ): bool {
        if ( ! self::isAvailable() ) {
            throw new Exception( __( 'PHP ZipArchive extension is missing.', 'olama-pdf-tools' ), 500 );
        }

        if ( empty( $filesToPackage ) ) {
            throw new Exception( __( 'No files specified to pack in ZIP.', 'olama-pdf-tools' ), 400 );
        }

        $tempStorage = new TemporaryStorage();

        // Verify ZIP destination containment
        if ( ! $tempStorage->verifyContainment( $zipOutputPath, $jobUuid ) ) {
            throw new Exception( __( 'ZIP destination path out of containment bounds.', 'olama-pdf-tools' ), 403 );
        }

        // Initialize ZIP
        $zip = new ZipArchive();
        $res = $zip->open( $zipOutputPath, ZipArchive::CREATE | ZipArchive::OVERWRITE );
        
        if ( true !== $res ) {
            throw new Exception( sprintf( __( 'Failed to open ZIP archive for writing. Error code: %d', 'olama-pdf-tools' ), $res ), 500 );
        }

        // Add files
        foreach ( $filesToPackage as $file ) {
            if ( ! file_exists( $file ) ) {
                $zip->close();
                throw new Exception( sprintf( __( 'Staging output file does not exist: %s', 'olama-pdf-tools' ), basename( $file ) ), 500 );
            }

            // Verify file containment
            if ( ! $tempStorage->verifyContainment( $file, $jobUuid ) ) {
                $zip->close();
                throw new Exception( __( 'Staging file out of containment bounds.', 'olama-pdf-tools' ), 403 );
            }

            $localName = basename( $file );
            if ( ! $zip->addFile( $file, $localName ) ) {
                $zip->close();
                throw new Exception( sprintf( __( 'Failed to add file %s to ZIP archive.', 'olama-pdf-tools' ), $localName ), 500 );
            }
        }

        // Save
        if ( ! $zip->close() ) {
            throw new Exception( __( 'Failed to write and close ZIP archive.', 'olama-pdf-tools' ), 500 );
        }

        // Re-open and verify integrity
        $verifyZip = new ZipArchive();
        $openRes = $verifyZip->open( $zipOutputPath );
        if ( true !== $openRes ) {
            throw new Exception( sprintf( __( 'ZIP validation failed: could not open package. Error code: %d', 'olama-pdf-tools' ), $openRes ), 500 );
        }

        $numFiles = $verifyZip->numFiles;
        $verifyZip->close();

        $expectedCount = count( $filesToPackage );
        if ( $numFiles !== $expectedCount ) {
            throw new Exception( sprintf( __( 'ZIP validation failed: package file count mismatch. Expected: %d, Got: %d', 'olama-pdf-tools' ), $expectedCount, $numFiles ), 500 );
        }

        return true;
    }
}
