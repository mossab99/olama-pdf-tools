<?php
/**
 * Olama PDF Tools Split Tab Template
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$caps = \Olama\PdfTools\Infrastructure\Qpdf\QpdfCapabilities::get();
$zipAvailable = \Olama\PdfTools\Infrastructure\ZipService::isAvailable();
$isQpdfReady = $caps['binary_found'];

if ( ! $isQpdfReady || ! $zipAvailable ) :
?>
    <div class="olama-pdf-card warning-card">
        <h3><span class="dashicons dashicons-warning"></span> <?php esc_html_e( 'System Dependencies Missing', 'olama-pdf-tools' ); ?></h3>
        <p><?php esc_html_e( 'PDF processing is disabled because mandatory server-side requirements are not met:', 'olama-pdf-tools' ); ?></p>
        <ul>
            <?php if ( ! $isQpdfReady ) : ?>
                <li><strong><?php esc_html_e( 'QPDF Binary:', 'olama-pdf-tools' ); ?></strong> <?php esc_html_e( 'Not found or not executable. Go to Settings & Diagnostics to configure the absolute path.', 'olama-pdf-tools' ); ?></li>
            <?php endif; ?>
            <?php if ( ! $zipAvailable ) : ?>
                <li><strong><?php esc_html_e( 'ZIP Extension:', 'olama-pdf-tools' ); ?></strong> <?php esc_html_e( 'PHP zip extension is missing. Please ask your administrator to install it.', 'olama-pdf-tools' ); ?></li>
            <?php endif; ?>
        </ul>
    </div>
<?php else : ?>

    <div class="split-layout-grid" id="split-layout-stage-upload">
        <!-- Left Column: Operations -->
        <div class="layout-main-column">
            <!-- 1. Drag & Drop Upload Zone -->
            <div class="olama-pdf-card upload-card" id="pdf-upload-card">
                <input type="file" id="pdf-file-input" accept="application/pdf" style="display: none;" />
                <div class="pdf-upload-zone" id="pdf-upload-zone" tabindex="0" role="button" aria-label="<?php esc_attr_e( 'Upload PDF file', 'olama-pdf-tools' ); ?>">
                    <!-- Static idle state -->
                    <div id="pdf-upload-idle-content">
                        <span class="dashicons dashicons-cloud-upload upload-icon"></span>
                        <h3><?php esc_html_e( 'Drag & Drop PDF here', 'olama-pdf-tools' ); ?></h3>
                        <p class="upload-hint"><?php printf( esc_html__( 'or click to browse from your computer (Max: %d MB)', 'olama-pdf-tools' ), \Olama\PdfTools\Support\Settings::get( 'max_upload_size' ) ); ?></p>
                    </div>
                    <!-- Loading state (hidden until upload starts) -->
                    <div id="pdf-upload-loading-content" style="display: none;">
                        <div class="test-running"><span class="test-indicator"></span></div>
                        <h3><?php esc_html_e( 'Uploading PDF...', 'olama-pdf-tools' ); ?></h3>
                        <p class="upload-hint" id="pdf-upload-progress">0%</p>
                    </div>
                </div>

                <!-- Inspected File Details -->
                <div class="pdf-file-details" id="pdf-file-details" style="display: none;">
                    <div class="file-info-icon-row">
                        <span class="dashicons dashicons-pdf file-icon"></span>
                        <div class="file-metadata">
                            <h4 id="detail-filename">source.pdf</h4>
                            <p class="file-sub-meta">
                                <span id="detail-filesize">0 KB</span> &bull; 
                                <span id="detail-pages">0 <?php esc_html_e( 'pages', 'olama-pdf-tools' ); ?></span>
                            </p>
                        </div>
                    </div>
                    <button type="button" class="button button-link-delete" id="btn-remove-file">
                        <span class="dashicons dashicons-no"></span> <?php esc_html_e( 'Remove File', 'olama-pdf-tools' ); ?>
                    </button>
                </div>
                <?php $wmPrefix='pdf';include OLAMA_PDF_TOOLS_PATH.'templates/watermark-card.php'; ?>
            </div>

            <!-- 2. Split Options (Visible after upload) -->
            <div id="split-options-section" style="display: none;">
                <!-- Password Protection Block -->
                <div class="olama-pdf-card password-card" id="pdf-password-card" style="display: none;">
                    <h3><span class="dashicons dashicons-lock"></span> <?php esc_html_e( 'Password Protected PDF', 'olama-pdf-tools' ); ?></h3>
                    <p class="hint"><?php esc_html_e( 'This document is encrypted. Enter the password to allow page extraction.', 'olama-pdf-tools' ); ?></p>
                    
                    <form id="pdf-password-form" autocomplete="off" onsubmit="return false;" style="margin: 0; padding: 0;">
                        <input type="text" name="username" autocomplete="username" value="" hidden aria-hidden="true" tabindex="-1" />
                        <div class="password-input-wrapper">
                            <input type="password" id="pdf-password-input" name="pdf_password" class="regular-text" autocomplete="new-password" placeholder="<?php esc_attr_e( 'Enter password...', 'olama-pdf-tools' ); ?>" />
                            <button type="button" class="button button-secondary" id="btn-toggle-password"><?php esc_html_e( 'Show', 'olama-pdf-tools' ); ?></button>
                        </div>
                    </form>
                </div>

                <h3 class="section-title"><?php esc_html_e( 'Choose Split Method', 'olama-pdf-tools' ); ?></h3>
                
                <div class="split-methods-grid">
                    <!-- Method 1: Every Page -->
                    <div class="method-card active-card" data-method="every_page" tabindex="0" role="radio" aria-checked="true">
                        <span class="dashicons dashicons-scissors card-icon"></span>
                        <h4><?php esc_html_e( 'Split Every Page', 'olama-pdf-tools' ); ?></h4>
                        <p><?php esc_html_e( 'Generates a separate single-page PDF document for every page in the file.', 'olama-pdf-tools' ); ?></p>
                    </div>

                    <!-- Method 2: Page Groups -->
                    <div class="method-card" data-method="page_groups" tabindex="0" role="radio" aria-checked="false">
                        <span class="dashicons dashicons-portfolio card-icon"></span>
                        <h4><?php esc_html_e( 'Split by Page Groups', 'olama-pdf-tools' ); ?></h4>
                        <p><?php esc_html_e( 'Groups pages into separate custom files (e.g. 1-3, 4-7, 8-10).', 'olama-pdf-tools' ); ?></p>
                    </div>

                    <!-- Method 3: Extract Selected -->
                    <div class="method-card" data-method="extract_selected" tabindex="0" role="radio" aria-checked="false">
                        <span class="dashicons dashicons-admin-page card-icon"></span>
                        <h4><?php esc_html_e( 'Extract Selected Pages', 'olama-pdf-tools' ); ?></h4>
                        <p><?php esc_html_e( 'Assembles specific custom pages in order into a single PDF file (e.g. 1, 3, 5-8).', 'olama-pdf-tools' ); ?></p>
                    </div>

                    <!-- Method 4: Fixed Size -->
                    <div class="method-card" data-method="fixed_size" tabindex="0" role="radio" aria-checked="false">
                        <span class="dashicons dashicons-grid card-icon"></span>
                        <h4><?php esc_html_e( 'Split into Fixed Groups', 'olama-pdf-tools' ); ?></h4>
                        <p><?php esc_html_e( 'Splits the document into sequential chunks of a specific size (e.g. every 5 pages).', 'olama-pdf-tools' ); ?></p>
                    </div>
                </div>

                <!-- Input settings blocks -->
                <div class="olama-pdf-card config-card">
                    <!-- Page Groups Form -->
                    <div class="config-form-block" id="config-page_groups" style="display: none;">
                        <h3><?php esc_html_e( 'Specify Page Groups', 'olama-pdf-tools' ); ?></h3>
                        <p class="description"><?php esc_html_e( 'Enter comma-separated page ranges. Each range creates one document. Separate with commas.', 'olama-pdf-tools' ); ?></p>
                        <input type="text" id="input-page-groups" class="large-text" placeholder="<?php esc_attr_e( 'Example: 1-3, 4-7, 8-10', 'olama-pdf-tools' ); ?>" />
                    </div>

                    <!-- Extract Selected Form -->
                    <div class="config-form-block" id="config-extract_selected" style="display: none;">
                        <h3><?php esc_html_e( 'Select Pages to Extract', 'olama-pdf-tools' ); ?></h3>
                        <p class="description"><?php esc_html_e( 'Enter page numbers or ranges to merge into a single PDF in that sequence.', 'olama-pdf-tools' ); ?></p>
                        <input type="text" id="input-extract-pages" class="large-text" placeholder="<?php esc_attr_e( 'Example: 1, 3, 5-8, 12', 'olama-pdf-tools' ); ?>" />
                    </div>

                    <!-- Fixed Size Form -->
                    <div class="config-form-block" id="config-fixed_size" style="display: none;">
                        <h3><?php esc_html_e( 'Define Group Size', 'olama-pdf-tools' ); ?></h3>
                        <p class="description"><?php esc_html_e( 'Choose a page count preset or enter a custom page interval.', 'olama-pdf-tools' ); ?></p>
                        
                        <div class="fixed-presets">
                            <button type="button" class="preset-btn button" data-size="2"><?php esc_html_e( '2 Pages', 'olama-pdf-tools' ); ?></button>
                            <button type="button" class="preset-btn button" data-size="5"><?php esc_html_e( '5 Pages', 'olama-pdf-tools' ); ?></button>
                            <button type="button" class="preset-btn button" data-size="10"><?php esc_html_e( '10 Pages', 'olama-pdf-tools' ); ?></button>
                            <div class="custom-size-input">
                                <label for="input-fixed-size"><?php esc_html_e( 'Custom:', 'olama-pdf-tools' ); ?></label>
                                <input type="number" id="input-fixed-size" min="1" step="1" class="small-text" />
                            </div>
                        </div>
                    </div>

                    <!-- Range Live Preview -->
                    <div class="range-live-preview-box" id="range-preview-box" style="display: none;">
                        <h4><span class="dashicons dashicons-visibility"></span> <?php esc_html_e( 'Live Preview Interpretation', 'olama-pdf-tools' ); ?></h4>
                        <div class="preview-content" id="range-preview-content"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Right Column: Summary & Queue -->
        <div class="layout-side-column" id="split-summary-card" style="display: none;">
            <div class="olama-pdf-card summary-card sticky-card">
                <h3><?php esc_html_e( 'Job Processing Summary', 'olama-pdf-tools' ); ?></h3>
                
                <table class="summary-table">
                    <tbody>
                        <tr>
                            <th><?php esc_html_e( 'Source File:', 'olama-pdf-tools' ); ?></th>
                            <td id="sum-filename">-</td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Total Pages:', 'olama-pdf-tools' ); ?></th>
                            <td id="sum-pages">-</td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Split Method:', 'olama-pdf-tools' ); ?></th>
                            <td id="sum-method">-</td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Expected Outputs:', 'olama-pdf-tools' ); ?></th>
                            <td id="sum-outputs">-</td>
                        </tr>
                        <tr>
                            <th><?php esc_html_e( 'Retention Period:', 'olama-pdf-tools' ); ?></th>
                            <td><?php printf( esc_html__( '%d minutes', 'olama-pdf-tools' ), \Olama\PdfTools\Support\Settings::get( 'temp_file_retention' ) ); ?></td>
                        </tr>
                    </tbody>
                </table>

                <div class="notice-info-box">
                    <span class="dashicons dashicons-info"></span>
                    <p><?php esc_html_e( 'You may close this page after the job is queued. Processing runs in the background and will complete independently.', 'olama-pdf-tools' ); ?></p>
                </div>

                <button type="button" class="button button-primary button-hero btn-queue-job" id="btn-queue-job">
                    <?php esc_html_e( 'Queue PDF Job', 'olama-pdf-tools' ); ?>
                </button>
            </div>
        </div>
    </div>

    <!-- Processing & Polling Status Panel -->
    <div class="olama-pdf-card progress-card" id="split-progress-panel" style="display: none;">
        <div class="progress-header">
            <h3 id="progress-title"><?php esc_html_e( 'Background Processing Active', 'olama-pdf-tools' ); ?></h3>
            <span class="job-badge badge-processing" id="progress-badge"><?php esc_html_e( 'Queued', 'olama-pdf-tools' ); ?></span>
        </div>

        <div class="progress-bar-container">
            <div class="progress-bar-indeterminate"></div>
        </div>

        <div class="progress-timeline">
            <div class="timeline-step" id="step-queued">
                <span class="step-icon"></span>
                <span class="step-label"><?php esc_html_e( 'Queued', 'olama-pdf-tools' ); ?></span>
            </div>
            <div class="timeline-step" id="step-processing">
                <span class="step-icon"></span>
                <span class="step-label"><?php esc_html_e( 'Processing PDF', 'olama-pdf-tools' ); ?></span>
            </div>
            <div class="timeline-step" id="step-packaging">
                <span class="step-icon"></span>
                <span class="step-label"><?php esc_html_e( 'Packaging outputs', 'olama-pdf-tools' ); ?></span>
            </div>
            <div class="timeline-step" id="step-completed">
                <span class="step-icon"></span>
                <span class="step-label"><?php esc_html_e( 'Completed', 'olama-pdf-tools' ); ?></span>
            </div>
        </div>

        <div class="progress-message-box">
            <p class="status-msg" id="progress-message"><?php esc_html_e( 'Waiting in scheduler queue...', 'olama-pdf-tools' ); ?></p>
            <p class="notice-info"><?php esc_html_e( 'The server is running this job in the background. It is safe to close this browser tab at any time.', 'olama-pdf-tools' ); ?></p>
        </div>

        <!-- Failure state block -->
        <div class="error-details-box" id="progress-error-box" style="display: none;">
            <h4><span class="dashicons dashicons-dismiss"></span> <?php esc_html_e( 'Job Failed', 'olama-pdf-tools' ); ?></h4>
            <p class="error-msg-text" id="progress-error-msg">Unknown error occurred</p>
            <div class="action-row">
                <button type="button" class="button button-secondary" id="btn-progress-back"><?php esc_html_e( 'Adjust Parameters', 'olama-pdf-tools' ); ?></button>
                <button type="button" class="button button-primary" id="btn-progress-retry"><?php esc_html_e( 'Retry Job', 'olama-pdf-tools' ); ?></button>
            </div>
        </div>

        <!-- Success results block -->
        <div class="success-results-box" id="progress-success-box" style="display: none;">
            <div class="success-header-row">
                <span class="dashicons dashicons-yes-alt success-icon"></span>
                <div>
                    <h4><?php esc_html_e( 'PDF Split Completed Successfully!', 'olama-pdf-tools' ); ?></h4>
                    <p class="success-hint"><?php esc_html_e( 'Your output files are ready for download below. They will expire and be automatically deleted at the time shown.', 'olama-pdf-tools' ); ?></p>
                </div>
            </div>

            <div class="success-metrics">
                <div class="metric">
                    <span class="metric-label"><?php esc_html_e( 'Generated Files:', 'olama-pdf-tools' ); ?></span>
                    <strong id="success-metric-count">0</strong>
                </div>
                <div class="metric">
                    <span class="metric-label"><?php esc_html_e( 'Package Size:', 'olama-pdf-tools' ); ?></span>
                    <strong id="success-metric-size">0 KB</strong>
                </div>
                <div class="metric">
                    <span class="metric-label"><?php esc_html_e( 'Expiry Time:', 'olama-pdf-tools' ); ?></span>
                    <strong id="success-metric-expiry">00:00:00</strong>
                </div>
            </div>

            <div class="success-action-row">
                <a href="#" class="button button-primary button-hero" id="btn-success-download-zip">
                    <span class="dashicons dashicons-download"></span> <?php esc_html_e( 'Download ZIP Package', 'olama-pdf-tools' ); ?>
                </a>
                <button type="button" class="button button-secondary" id="btn-success-start-another">
                    <?php esc_html_e( 'Start Another Job', 'olama-pdf-tools' ); ?>
                </button>
            </div>

            <h4 class="outputs-title"><?php esc_html_e( 'Individual Output Files', 'olama-pdf-tools' ); ?></h4>
            <div class="individual-outputs-list" id="success-individual-outputs">
                <!-- Populated dynamically by JS -->
            </div>
        </div>
    </div>
<?php endif; ?>
