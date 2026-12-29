<?php
declare(strict_types=1);

namespace Olama\PdfTools\Admin;

use Olama\PdfTools\Support\Settings;

class AdminPage {
    public function __construct() {
        add_action( 'admin_enqueue_scripts', [ $this, 'enqueueAssets' ] );
    }

    /**
     * Enqueue CSS/JS only on the PDF Tools page.
     */
    public function enqueueAssets( string $hook ): void {
        if ( strpos( $hook, 'olama-pdf-tools' ) === false ) {
            return;
        }

        wp_enqueue_style(
            'olama-pdf-tools-style',
            OLAMA_PDF_TOOLS_URL . 'assets/css/admin.css',
            [],
            OLAMA_PDF_TOOLS_VERSION
        );

        wp_enqueue_script(
            'olama-pdf-tools-script',
            OLAMA_PDF_TOOLS_URL . 'assets/js/admin.js',
            [],
            OLAMA_PDF_TOOLS_VERSION,
            true
        );
        wp_enqueue_script('olama-pdf-tools-watermarks',OLAMA_PDF_TOOLS_URL.'assets/js/watermarks.js',['olama-pdf-tools-script'],OLAMA_PDF_TOOLS_VERSION,true);
        wp_enqueue_script('olama-pdf-tools-watermark-preview',OLAMA_PDF_TOOLS_URL.'assets/js/watermark-preview.js',['olama-pdf-tools-watermarks'],OLAMA_PDF_TOOLS_VERSION,true);
        wp_enqueue_script('olama-pdf-tools-watermark-profiles',OLAMA_PDF_TOOLS_URL.'assets/js/watermark-profiles.js',['olama-pdf-tools-script'],OLAMA_PDF_TOOLS_VERSION,true);
        wp_enqueue_script( 'olama-pdf-tools-books', OLAMA_PDF_TOOLS_URL . 'assets/js/books.js', [ 'olama-pdf-tools-script','olama-pdf-tools-watermarks' ], OLAMA_PDF_TOOLS_VERSION, true );
        wp_enqueue_script( 'olama-pdf-tools-drive', OLAMA_PDF_TOOLS_URL . 'assets/js/google-drive.js', [ 'olama-pdf-tools-script','olama-pdf-tools-books' ], OLAMA_PDF_TOOLS_VERSION, true );
        wp_enqueue_script( 'olama-pdf-tools-drive-folder-link', OLAMA_PDF_TOOLS_URL . 'assets/js/google-drive-folder-link.js', [ 'olama-pdf-tools-drive' ], OLAMA_PDF_TOOLS_VERSION, true );

        wp_localize_script( 'olama-pdf-tools-script', 'olamaPdfTools', [
            'apiUrl'        => esc_url_raw( rest_url( 'olama-pdf-tools/v1' ) ),
            'nonce'         => wp_create_nonce( 'wp_rest' ),
            'maxUploadSize' => Settings::getEffectiveMaxUploadSizeBytes(),
            'maxPages'      => (int) Settings::get( 'max_pages' ),
            'maxOutputs'    => (int) Settings::get( 'max_output_files' ),
            'adminUrl'      => esc_url( admin_url( 'admin-post.php' ) ),
            'defaultTab'    => isset( $_GET['tab'] ) ? sanitize_text_field( $_GET['tab'] ) : 'split',
            'isRtl'         => (function_exists('olama_erp_rtl') ? olama_erp_rtl() : is_rtl()),
            'bookSettings'  => [
                'enabled' => (bool) Settings::get( 'enable_split_books' ),
                'filenameTemplate' => (string) Settings::get( 'book_filename_template' ),
                'organizeByUnit' => (bool) Settings::get( 'book_organize_by_unit' ),
                'allowCustomRows' => (bool) Settings::get( 'book_allow_custom_rows' ),
                'allowOverlap' => (bool) Settings::get( 'book_allow_overlap' ),
            ],
            'strings'       => $this->getJsStrings(),
        ] );
    }

    /**
     * Render the admin page structure.
     */
    public function render(): void {
        include OLAMA_PDF_TOOLS_PATH . 'templates/admin-page.php';
    }

    /**
     * Array of translations to expose in JS.
     */
    private function getJsStrings(): array {
        return [
            'drop_files'         => __( 'Drop PDF file here or click to upload', 'olama-pdf-tools' ),
            'uploading'          => __( 'Uploading PDF...', 'olama-pdf-tools' ),
            'invalid_file_type'  => __( 'The selected file is not a valid PDF.', 'olama-pdf-tools' ),
            'file_too_large'     => __( 'File size exceeds maximum permitted limit.', 'olama-pdf-tools' ),
            'queueing'           => __( 'Queueing job...', 'olama-pdf-tools' ),
            'processing'         => __( 'Processing...', 'olama-pdf-tools' ),
            'stalled'            => __( 'Stalled', 'olama-pdf-tools' ),
            'failed'             => __( 'Failed', 'olama-pdf-tools' ),
            'completed'          => __( 'Completed', 'olama-pdf-tools' ),
            'are_you_sure'       => __( 'Are you sure you want to proceed?', 'olama-pdf-tools' ),
            'cancel_confirm'     => __( 'Are you sure you want to cancel this queued job?', 'olama-pdf-tools' ),
            'delete_confirm'     => __( 'Delete temporary files for this job immediately?', 'olama-pdf-tools' ),
            'retry_confirm'      => __( 'Re-queue this stalled/failed job now?', 'olama-pdf-tools' ),
            'self_test_running'  => __( 'Running self-test suite...', 'olama-pdf-tools' ),
            'self_test_complete' => __( 'Self-test sequence completed.', 'olama-pdf-tools' ),
        ];
    }
}
