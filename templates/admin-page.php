<?php
/**
 * Olama PDF Tools Admin Page Shell
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$caps = \Olama\PdfTools\Infrastructure\Qpdf\QpdfCapabilities::get();
$statusClass = 'status-unavailable';
$statusLabel = __( 'Unavailable', 'olama-pdf-tools' );

if ( $caps['binary_found'] ) {
    $statusClass = 'status-ready';
    $statusLabel = __( 'Ready', 'olama-pdf-tools' );
    if ( ! $caps['split_pages'] && ! $caps['page_selection'] ) {
        $statusClass = 'status-limited';
        $statusLabel = __( 'Limited Compatibility', 'olama-pdf-tools' );
    }
} else {
    $statusClass = 'status-config';
    $statusLabel = __( 'Configuration Required', 'olama-pdf-tools' );
}

$zipAvailable = \Olama\PdfTools\Infrastructure\ZipService::isAvailable();
?>

<div class="wrap olama-pdf-tools">
    <div class="pdf-tools-header">
        <div class="header-main">
            <span class="dashicons dashicons-pdf pdf-header-icon"></span>
            <div>
                <h1><?php esc_html_e( 'Olama PDF Tools', 'olama-pdf-tools' ); ?></h1>
                <p class="subtitle"><?php esc_html_e( 'Securely process PDFs locally, with optional administrator-approved Google Drive publication.', 'olama-pdf-tools' ); ?></p>
            </div>
        </div>

        <div class="header-status-grid">
            <div class="status-indicator <?php echo esc_attr( $statusClass ); ?>">
                <span class="status-label"><?php esc_html_e( 'QPDF:', 'olama-pdf-tools' ); ?></span>
                <span class="status-value"><?php echo esc_html( $statusLabel ); ?></span>
            </div>

            <div class="status-indicator <?php echo $zipAvailable ? 'status-ready' : 'status-unavailable'; ?>">
                <span class="status-label"><?php esc_html_e( 'ZIP Extension:', 'olama-pdf-tools' ); ?></span>
                <span class="status-value"><?php echo $zipAvailable ? esc_html__( 'Ready', 'olama-pdf-tools' ) : esc_html__( 'Missing', 'olama-pdf-tools' ); ?></span>
            </div>
        </div>
    </div>

    <!-- Tab Navigation -->
    <nav class="nav-tab-wrapper olama-pdf-tabs" role="tablist">
        <?php if (!class_exists('Olama_Users_Navigation') || current_user_can('olama_page_pdf_tools_tab_split')) : ?>
        <button type="button" class="nav-tab nav-tab-active" id="tab-split" role="tab" aria-selected="true" aria-controls="panel-split">
            <?php esc_html_e( 'Split PDF', 'olama-pdf-tools' ); ?>
        </button>
        <?php endif; ?>
        <?php if (!class_exists('Olama_Users_Navigation') || current_user_can('olama_page_pdf_tools_tab_split_books')) : ?>
        <button type="button" class="nav-tab" id="tab-split-books" role="tab" aria-selected="false" aria-controls="panel-split-books">
            <?php esc_html_e( 'Split Books', 'olama-pdf-tools' ); ?>
        </button>
        <?php endif; ?>
        <?php if (!class_exists('Olama_Users_Navigation') || current_user_can('olama_page_pdf_tools_tab_book_projects')) : ?>
        <button type="button" class="nav-tab" id="tab-book-projects" role="tab" aria-selected="false" aria-controls="panel-book-projects">
            <?php esc_html_e( 'Book Projects', 'olama-pdf-tools' ); ?>
        </button>
        <?php endif; ?>
        <?php if (!class_exists('Olama_Users_Navigation') || current_user_can('olama_page_pdf_tools_tab_jobs')) : ?>
        <button type="button" class="nav-tab" id="tab-jobs" role="tab" aria-selected="false" aria-controls="panel-jobs">
            <?php esc_html_e( 'Recent Jobs', 'olama-pdf-tools' ); ?>
        </button>
        <?php endif; ?>
        <?php if ( current_user_can( 'manage_options' ) || class_exists('Olama_Users_Navigation') ) : ?>
            <?php if (!class_exists('Olama_Users_Navigation') || current_user_can('olama_page_pdf_tools_tab_watermark_profiles')) : ?>
            <button type="button" class="nav-tab" id="tab-watermark-profiles" role="tab" aria-selected="false" aria-controls="panel-watermark-profiles"><?php esc_html_e('Watermark Profiles','olama-pdf-tools'); ?></button>
            <?php endif; ?>
            <?php if (!class_exists('Olama_Users_Navigation') || current_user_can('olama_page_pdf_tools_tab_settings')) : ?>
            <button type="button" class="nav-tab" id="tab-settings" role="tab" aria-selected="false" aria-controls="panel-settings">
                <?php esc_html_e( 'Settings & Diagnostics', 'olama-pdf-tools' ); ?>
            </button>
            <?php endif; ?>
        <?php endif; ?>
    </nav>

    <!-- Tab Panels -->
    <div class="olama-pdf-panels">
        <!-- Panel 1: Split PDF -->
        <?php if (!class_exists('Olama_Users_Navigation') || current_user_can('olama_page_pdf_tools_tab_split')) : ?>
        <div class="olama-pdf-panel panel-active" id="panel-split" role="tabpanel" aria-labelledby="tab-split">
            <?php include OLAMA_PDF_TOOLS_PATH . 'templates/split-tab.php'; ?>
        </div>
        <?php endif; ?>

        <?php if (!class_exists('Olama_Users_Navigation') || current_user_can('olama_page_pdf_tools_tab_split_books')) : ?>
        <div class="olama-pdf-panel" id="panel-split-books" role="tabpanel" aria-labelledby="tab-split-books">
            <?php include OLAMA_PDF_TOOLS_PATH . 'templates/split-books-tab.php'; ?>
        </div>
        <?php endif; ?>
        <?php if (!class_exists('Olama_Users_Navigation') || current_user_can('olama_page_pdf_tools_tab_book_projects')) : ?>
        <div class="olama-pdf-panel" id="panel-book-projects" role="tabpanel" aria-labelledby="tab-book-projects">
            <?php include OLAMA_PDF_TOOLS_PATH . 'templates/book-projects-tab.php'; ?>
        </div>
        <?php endif; ?>

        <!-- Panel 2: Recent Jobs -->
        <?php if (!class_exists('Olama_Users_Navigation') || current_user_can('olama_page_pdf_tools_tab_jobs')) : ?>
        <div class="olama-pdf-panel" id="panel-jobs" role="tabpanel" aria-labelledby="tab-jobs">
            <?php include OLAMA_PDF_TOOLS_PATH . 'templates/jobs-tab.php'; ?>
        </div>
        <?php endif; ?>

        <!-- Panel 3: Settings & Diagnostics -->
        <?php if ( current_user_can( 'manage_options' ) || class_exists('Olama_Users_Navigation') ) : ?>
            <?php if (!class_exists('Olama_Users_Navigation') || current_user_can('olama_page_pdf_tools_tab_watermark_profiles')) : ?>
            <div class="olama-pdf-panel" id="panel-watermark-profiles" role="tabpanel" aria-labelledby="tab-watermark-profiles"><?php include OLAMA_PDF_TOOLS_PATH.'templates/watermark-profiles-tab.php'; ?></div>
            <?php endif; ?>
            <?php if (!class_exists('Olama_Users_Navigation') || current_user_can('olama_page_pdf_tools_tab_settings')) : ?>
            <div class="olama-pdf-panel" id="panel-settings" role="tabpanel" aria-labelledby="tab-settings">
                <?php include OLAMA_PDF_TOOLS_PATH . 'templates/settings-diagnostics-tab.php'; ?>
                <?php if (current_user_can('manage_options')) include OLAMA_PDF_TOOLS_PATH . 'templates/google-drive-settings.php'; ?>
            </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
