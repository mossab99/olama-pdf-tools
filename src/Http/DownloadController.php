<?php
declare(strict_types=1);

namespace Olama\PdfTools\Http;

use Exception;
use Olama\PdfTools\Application\DownloadService;

class DownloadController {
    private DownloadService $downloadService;

    public function __construct( ?DownloadService $downloadService = null ) {
        $this->downloadService = $downloadService ?: new DownloadService();
    }

    /**
     * Handle download request via admin-post.php.
     */
    public function handleDownload(): void {
        try {
            // Nonce and parameter check
            $jobUuid = isset( $_GET['job_uuid'] ) ? sanitize_text_field( $_GET['job_uuid'] ) : '';
            $filename = isset( $_GET['filename'] ) ? sanitize_text_field( $_GET['filename'] ) : '';
            $nonce = isset( $_GET['nonce'] ) ? sanitize_text_field( $_GET['nonce'] ) : '';

            if ( empty( $jobUuid ) || empty( $filename ) || empty( $nonce ) ) {
                throw new Exception( __( 'Invalid download request: missing parameters.', 'olama-pdf-tools' ), 400 );
            }

            // Verify authentication
            if ( ! is_user_logged_in() ) {
                throw new Exception( __( 'You must be logged in to download files.', 'olama-pdf-tools' ), 401 );
            }

            // Verify capability
            if ( ! current_user_can( 'manage_olama_pdf_tools' ) ) {
                throw new Exception( __( 'You do not have permission to access PDF Tools.', 'olama-pdf-tools' ), 403 );
            }

            // Verify nonce
            $action = 'download_' . $jobUuid . '_' . $filename;
            if ( ! wp_verify_nonce( $nonce, $action ) ) {
                throw new Exception( __( 'Download authorization expired. Please refresh the page and try again.', 'olama-pdf-tools' ), 403 );
            }

            $userId = get_current_user_id();
            $isAdmin = current_user_can( 'manage_options' );

            // Download file (streams contents and exits)
            $this->downloadService->download( $jobUuid, $filename, $userId, $isAdmin );

        } catch ( \Throwable $e ) {
            // Render basic error screen for direct downloads
            wp_die(
                esc_html( $e->getMessage() ),
                esc_html__( 'Download Error', 'olama-pdf-tools' ),
                [ 'response' => Router::statusFromThrowable( $e ) ]
            );
        }
    }
}
