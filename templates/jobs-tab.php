<?php
/**
 * Olama PDF Tools Recent Jobs Tab Template
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$isAdmin = current_user_can( 'manage_options' );
?>

<div class="jobs-filter-bar">
    <div class="filter-search-group">
        <input type="text" id="jobs-search-input" placeholder="<?php esc_attr_e( 'Search by filename...', 'olama-pdf-tools' ); ?>" />
        <span class="dashicons dashicons-search search-field-icon"></span>
    </div>

    <div class="filter-dropdown-group">
        <label for="jobs-filter-status" class="screen-reader-text"><?php esc_html_e( 'Filter by status', 'olama-pdf-tools' ); ?></label>
        <select id="jobs-filter-status">
            <option value=""><?php esc_html_e( 'All Statuses', 'olama-pdf-tools' ); ?></option>
            <option value="queued"><?php esc_html_e( 'Queued', 'olama-pdf-tools' ); ?></option>
            <option value="processing"><?php esc_html_e( 'Processing', 'olama-pdf-tools' ); ?></option>
            <option value="completed"><?php esc_html_e( 'Completed', 'olama-pdf-tools' ); ?></option>
            <option value="failed"><?php esc_html_e( 'Failed', 'olama-pdf-tools' ); ?></option>
            <option value="stalled"><?php esc_html_e( 'Stalled', 'olama-pdf-tools' ); ?></option>
            <option value="cancelled"><?php esc_html_e( 'Cancelled', 'olama-pdf-tools' ); ?></option>
            <option value="expired"><?php esc_html_e( 'Expired', 'olama-pdf-tools' ); ?></option>
        </select>

        <label for="jobs-filter-operation" class="screen-reader-text"><?php esc_html_e( 'Filter by operation', 'olama-pdf-tools' ); ?></label>
        <select id="jobs-filter-operation">
            <option value=""><?php esc_html_e( 'All Operations', 'olama-pdf-tools' ); ?></option>
            <option value="every_page"><?php esc_html_e( 'Split Every Page', 'olama-pdf-tools' ); ?></option>
            <option value="page_groups"><?php esc_html_e( 'Split by Page Groups', 'olama-pdf-tools' ); ?></option>
            <option value="extract_selected"><?php esc_html_e( 'Extract Selected Pages', 'olama-pdf-tools' ); ?></option>
            <option value="fixed_size"><?php esc_html_e( 'Split into Fixed Groups', 'olama-pdf-tools' ); ?></option>
        </select>
    </div>
</div>

<div class="jobs-table-container">
    <table class="wp-list-table widefat fixed striped table-view-list olama-pdf-jobs-table">
        <thead>
            <tr>
                <th class="column-date"><?php esc_html_e( 'Date', 'olama-pdf-tools' ); ?></th>
                <th class="column-filename"><?php esc_html_e( 'Source PDF', 'olama-pdf-tools' ); ?></th>
                <th class="column-pages"><?php esc_html_e( 'Pages', 'olama-pdf-tools' ); ?></th>
                <th class="column-operation"><?php esc_html_e( 'Operation', 'olama-pdf-tools' ); ?></th>
                <th class="column-status"><?php esc_html_e( 'Status', 'olama-pdf-tools' ); ?></th>
                <th class="column-outputs"><?php esc_html_e( 'Outputs', 'olama-pdf-tools' ); ?></th>
                <?php if ( $isAdmin ) : ?>
                    <th class="column-owner"><?php esc_html_e( 'User', 'olama-pdf-tools' ); ?></th>
                <?php endif; ?>
                <th class="column-expiry"><?php esc_html_e( 'Retention', 'olama-pdf-tools' ); ?></th>
                <th class="column-actions"><?php esc_html_e( 'Actions', 'olama-pdf-tools' ); ?></th>
            </tr>
        </thead>
        <tbody id="jobs-table-body">
            <!-- Populated dynamically by JS -->
            <tr class="loading-row">
                <td colspan="<?php echo $isAdmin ? 9 : 8; ?>">
                    <div class="skeleton-row"></div>
                </td>
            </tr>
        </tbody>
    </table>
</div>

<!-- Pagination Footer -->
<div class="jobs-pagination-footer" id="jobs-pagination-footer" style="display: none;">
    <span class="pagination-info" id="jobs-pagination-info">Showing 0-0 of 0 jobs</span>
    <div class="pagination-buttons">
        <button type="button" class="button" id="btn-pagination-prev" disabled><?php esc_html_e( 'Previous', 'olama-pdf-tools' ); ?></button>
        <button type="button" class="button" id="btn-pagination-next" disabled><?php esc_html_e( 'Next', 'olama-pdf-tools' ); ?></button>
    </div>
</div>

<!-- Slide-Over Details Side Drawer -->
<div class="job-details-drawer-overlay" id="job-details-drawer-overlay" style="display: none;"></div>
<div class="job-details-drawer" id="job-details-drawer" style="display: none;" role="dialog" aria-modal="true" aria-labelledby="drawer-title">
    <div class="drawer-header">
        <h3 id="drawer-title"><?php esc_html_e( 'Job Specifications', 'olama-pdf-tools' ); ?></h3>
        <button type="button" class="btn-close-drawer" id="btn-close-drawer" aria-label="<?php esc_attr_e( 'Close specifications panel', 'olama-pdf-tools' ); ?>">
            <span class="dashicons dashicons-no"></span>
        </button>
    </div>

    <div class="drawer-content" id="drawer-content-loading">
        <div class="skeleton-drawer"></div>
    </div>

    <div class="drawer-content" id="drawer-content-body" style="display: none;">
        <!-- Timeline status progression -->
        <div class="drawer-section">
            <h4 class="drawer-section-title"><?php esc_html_e( 'Job Status Timeline', 'olama-pdf-tools' ); ?></h4>
            <div class="drawer-timeline" id="drawer-job-timeline">
                <!-- Populated dynamically -->
            </div>
        </div>

        <!-- Specifications metadata grid -->
        <div class="drawer-section">
            <h4 class="drawer-section-title"><?php esc_html_e( 'Configuration Details', 'olama-pdf-tools' ); ?></h4>
            <table class="drawer-meta-table">
                <tbody>
                    <tr>
                        <th><?php esc_html_e( 'Job UUID:', 'olama-pdf-tools' ); ?></th>
                        <td id="drawer-meta-uuid" class="code-font">-</td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Source Filename:', 'olama-pdf-tools' ); ?></th>
                        <td id="drawer-meta-filename">-</td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Source Size:', 'olama-pdf-tools' ); ?></th>
                        <td id="drawer-meta-size">-</td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Total Pages count:', 'olama-pdf-tools' ); ?></th>
                        <td id="drawer-meta-pages">-</td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Encryption status:', 'olama-pdf-tools' ); ?></th>
                        <td id="drawer-meta-encryption">-</td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Operation Method:', 'olama-pdf-tools' ); ?></th>
                        <td id="drawer-meta-operation">-</td>
                    </tr>
                    <tr id="row-drawer-meta-range">
                        <th><?php esc_html_e( 'Parsed Configuration:', 'olama-pdf-tools' ); ?></th>
                        <td id="drawer-meta-range">-</td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Total attempts:', 'olama-pdf-tools' ); ?></th>
                        <td id="drawer-meta-attempts">-</td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Processing Duration:', 'olama-pdf-tools' ); ?></th>
                        <td id="drawer-meta-duration">-</td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Queue wait time:', 'olama-pdf-tools' ); ?></th>
                        <td id="drawer-meta-wait">-</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Staging / Output actions -->
        <div class="drawer-section" id="drawer-section-outputs" style="display: none;">
            <h4 class="drawer-section-title"><?php esc_html_e( 'Generated Outputs', 'olama-pdf-tools' ); ?></h4>
            <div class="outputs-action-header">
                <a href="#" class="button button-primary" id="drawer-btn-download-zip">
                    <span class="dashicons dashicons-download"></span> <?php esc_html_e( 'Download ZIP', 'olama-pdf-tools' ); ?>
                </a>
            </div>
            
            <table class="drawer-outputs-table">
                <thead>
                    <tr>
                        <th><?php esc_html_e( 'File Name', 'olama-pdf-tools' ); ?></th>
                        <th><?php esc_html_e( 'Size', 'olama-pdf-tools' ); ?></th>
                        <th><?php esc_html_e( 'Download', 'olama-pdf-tools' ); ?></th>
                    </tr>
                </thead>
                <tbody id="drawer-outputs-body">
                    <!-- Populated dynamically -->
                </tbody>
            </table>
        </div>

        <!-- Failure state specifications -->
        <div class="drawer-section error-section" id="drawer-section-error" style="display: none;">
            <h4 class="drawer-section-title"><?php esc_html_e( 'Failure Details', 'olama-pdf-tools' ); ?></h4>
            <div class="error-detail-drawer-box">
                <strong id="drawer-error-code">error_code</strong>
                <p id="drawer-error-message">Error message text here</p>
            </div>
        </div>

        <!-- Drawer actions footer -->
        <div class="drawer-actions-footer">
            <button type="button" class="button button-secondary" id="drawer-btn-retry" style="display: none;">
                <span class="dashicons dashicons-undo"></span> <?php esc_html_e( 'Retry Job', 'olama-pdf-tools' ); ?>
            </button>
            <button type="button" class="button button-secondary" id="drawer-btn-cancel" style="display: none;">
                <span class="dashicons dashicons-no-alt"></span> <?php esc_html_e( 'Cancel Job', 'olama-pdf-tools' ); ?>
            </button>
            <button type="button" class="button button-link-delete" id="drawer-btn-delete" style="display: none;">
                <span class="dashicons dashicons-trash"></span> <?php esc_html_e( 'Delete Temp Files', 'olama-pdf-tools' ); ?>
            </button>
        </div>
    </div>
</div>
