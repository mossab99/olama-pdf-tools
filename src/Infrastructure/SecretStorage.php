<?php
declare(strict_types=1);

namespace Olama\PdfTools\Infrastructure;

use Exception;

class SecretStorage {
    private TemporaryStorage $tempStorage;

    public function __construct( ?TemporaryStorage $tempStorage = null ) {
        $this->tempStorage = $tempStorage ?: new TemporaryStorage();
    }

    /**
     * Get path to the secret password file for a job.
     */
    public function getSecretFilePath( string $jobUuid ): string {
        $jobDir = $this->tempStorage->getJobDirectory( $jobUuid );
        return $jobDir . DIRECTORY_SEPARATOR . 'secrets' . DIRECTORY_SEPARATOR . 'pass.txt';
    }

    /**
     * Store a password temporarily in the private job secrets directory.
     */
    public function storePassword( string $jobUuid, string $password ): string {
        // Ensure job directory is initialized
        $dirs = $this->tempStorage->initializeJobDirectory( $jobUuid );
        $secretFile = $dirs['secrets'] . DIRECTORY_SEPARATOR . 'pass.txt';

        // Strict containment verify
        if ( ! $this->tempStorage->verifyContainment( $secretFile, $jobUuid ) ) {
            throw new Exception( __( 'Secret path out of containment bounds.', 'olama-pdf-tools' ), 403 );
        }

        if ( false === file_put_contents( $secretFile, $password ) ) {
            throw new Exception( __( 'Failed to write password temporary storage file.', 'olama-pdf-tools' ), 500 );
        }

        // Apply highly restrictive file permissions
        @chmod( $secretFile, 0600 );

        return $secretFile;
    }

    /**
     * Retrieve the temporarily stored password.
     */
    public function retrievePassword( string $jobUuid ): ?string {
        $secretFile = $this->getSecretFilePath( $jobUuid );
        
        if ( ! file_exists( $secretFile ) ) {
            return null;
        }

        // Strict containment verify
        if ( ! $this->tempStorage->verifyContainment( $secretFile, $jobUuid ) ) {
            return null;
        }

        $pw = file_get_contents( $secretFile );
        return false !== $pw ? $pw : null;
    }

    /**
     * Remove the temporary password file immediately.
     */
    public function deletePassword( string $jobUuid ): void {
        $secretFile = $this->getSecretFilePath( $jobUuid );
        
        if ( file_exists( $secretFile ) ) {
            // Verify containment
            if ( $this->tempStorage->verifyContainment( $secretFile, $jobUuid ) ) {
                @unlink( $secretFile );
            }
        }
    }
}
