<?php
/**
 * Olama PDF Tools Settings & Diagnostics Tab Template
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

$settings = \Olama\PdfTools\Support\Settings::getAll();
$caps = \Olama\PdfTools\Infrastructure\Qpdf\QpdfCapabilities::get();

// Gather system info
$procOpenAvailable = function_exists( 'proc_open' );
$zipAvailable = \Olama\PdfTools\Infrastructure\ZipService::isAvailable();
$actionSchedulerAvailable = class_exists( 'ActionScheduler' );
$actionSchedulerVersion = 'n/a';
if ( $actionSchedulerAvailable && class_exists( 'ActionScheduler_Versions' ) ) {
    $detectedActionSchedulerVersion = \ActionScheduler_Versions::instance()->latest_version();
    if ( $detectedActionSchedulerVersion ) {
        $actionSchedulerVersion = (string) $detectedActionSchedulerVersion;
    }
}

$tempDir = ( new \Olama\PdfTools\Infrastructure\TemporaryStorage() )->getRootPath();
$tempWritable = is_writable( dirname( $tempDir ) ) || is_writable( $tempDir );

$phpVersion = PHP_VERSION;
$memoryLimit = ini_get( 'memory_limit' );
$maxExecutionTime = ini_get( 'max_execution_time' );
$uploadMaxFilesize = ini_get( 'upload_max_filesize' );
$postMaxSize = ini_get( 'post_max_size' );

// Check database table
global $wpdb;
$tableName = $wpdb->prefix . 'olama_pdf_jobs';
$tableExists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $tableName ) ) === $tableName;
$bookProjectTable = $wpdb->prefix . 'olama_pdf_book_projects';
$bookMappingTable = $wpdb->prefix . 'olama_pdf_book_mappings';
$bookProjectTableExists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $bookProjectTable ) ) === $bookProjectTable;
$bookMappingTableExists = $wpdb->get_var( $wpdb->prepare( "SHOW TABLES LIKE %s", $bookMappingTable ) ) === $bookMappingTable;
$academicProvider = new \Olama\PdfTools\Academic\OlamaAcademicProvider();
$academicAvailable = $academicProvider->isAvailable();
?>

<div class="settings-diagnostics-layout">
    <!-- Left Column: Settings Form -->
    <div class="settings-column">
        <div class="olama-pdf-card">
            <h3><span class="dashicons dashicons-admin-settings"></span> <?php esc_html_e( 'Administrator Settings', 'olama-pdf-tools' ); ?></h3>
            <p class="card-subtitle-hint"><?php esc_html_e( 'Configure resource constraints, timeouts, and execution paths.', 'olama-pdf-tools' ); ?></p>
            
            <form id="pdf-settings-form" method="post">
                <table class="form-table pdf-settings-table">
                    <tbody>
                        <tr>
                            <th scope="row"><label for="setting-qpdf_path"><?php esc_html_e( 'QPDF Binary Path', 'olama-pdf-tools' ); ?></label></th>
                            <td>
                                <input type="text" id="setting-qpdf_path" name="qpdf_path" value="<?php echo esc_attr( $settings['qpdf_path'] ); ?>" class="large-text code-font" placeholder="<?php esc_attr_e( 'e.g. /usr/bin/qpdf (Leave empty to auto-locate)', 'olama-pdf-tools' ); ?>" />
                                <p class="description"><?php esc_html_e( 'Specify the absolute path to your server-installed QPDF executable if auto-detection fails.', 'olama-pdf-tools' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="setting-max_upload_size"><?php esc_html_e( 'Max Upload Size (MB)', 'olama-pdf-tools' ); ?></label></th>
                            <td>
                                <input type="number" id="setting-max_upload_size" name="max_upload_size" value="<?php echo esc_attr( $settings['max_upload_size'] ); ?>" min="1" step="1" class="small-text" />
                                <p class="description"><?php printf( esc_html__( 'Maximum PDF size allowed for uploads. Effective system limits: upload_max_filesize = %s, post_max_size = %s.', 'olama-pdf-tools' ), $uploadMaxFilesize, $postMaxSize ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="setting-max_pages"><?php esc_html_e( 'Max Page Count', 'olama-pdf-tools' ); ?></label></th>
                            <td>
                                <input type="number" id="setting-max_pages" name="max_pages" value="<?php echo esc_attr( $settings['max_pages'] ); ?>" min="1" step="1" class="small-text" />
                                <p class="description"><?php esc_html_e( 'Maximum page count permitted in uploaded documents.', 'olama-pdf-tools' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="setting-max_output_files"><?php esc_html_e( 'Max Output Files', 'olama-pdf-tools' ); ?></label></th>
                            <td>
                                <input type="number" id="setting-max_output_files" name="max_output_files" value="<?php echo esc_attr( $settings['max_output_files'] ); ?>" min="1" step="1" class="small-text" />
                                <p class="description"><?php esc_html_e( 'The highest number of separate files a split job is allowed to create.', 'olama-pdf-tools' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="setting-worker_timeout"><?php esc_html_e( 'Worker Timeout (seconds)', 'olama-pdf-tools' ); ?></label></th>
                            <td>
                                <input type="number" id="setting-worker_timeout" name="worker_timeout" value="<?php echo esc_attr( $settings['worker_timeout'] ); ?>" min="10" step="1" class="small-text" />
                                <p class="description"><?php esc_html_e( 'Duration limits for background QPDF process executions before they are terminated.', 'olama-pdf-tools' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="setting-stale_threshold"><?php esc_html_e( 'Stale-Job Threshold (minutes)', 'olama-pdf-tools' ); ?></label></th>
                            <td>
                                <input type="number" id="setting-stale_threshold" name="stale_threshold" value="<?php echo esc_attr( $settings['stale_threshold'] ); ?>" min="2" step="1" class="small-text" />
                                <p class="description"><?php esc_html_e( 'Jobs remaining active without report heartbeats beyond this range are marked stalled.', 'olama-pdf-tools' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="setting-max_retries"><?php esc_html_e( 'Max Job Retries', 'olama-pdf-tools' ); ?></label></th>
                            <td>
                                <input type="number" id="setting-max_retries" name="max_retries" value="<?php echo esc_attr( $settings['max_retries'] ); ?>" min="0" max="5" step="1" class="small-text" />
                                <p class="description"><?php esc_html_e( 'Allowed attempt retry count for background worker crashes.', 'olama-pdf-tools' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="setting-temp_file_retention"><?php esc_html_e( 'File Retention (minutes)', 'olama-pdf-tools' ); ?></label></th>
                            <td>
                                <input type="number" id="setting-temp_file_retention" name="temp_file_retention" value="<?php echo esc_attr( $settings['temp_file_retention'] ); ?>" min="5" step="1" class="small-text" />
                                <p class="description"><?php esc_html_e( 'Duration that output files remain in temporary storage before automatic purge cleanup.', 'olama-pdf-tools' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="setting-history_retention"><?php esc_html_e( 'History Retention (days)', 'olama-pdf-tools' ); ?></label></th>
                            <td>
                                <input type="number" id="setting-history_retention" name="history_retention" value="<?php echo esc_attr( $settings['history_retention'] ); ?>" min="1" step="1" class="small-text" />
                                <p class="description"><?php esc_html_e( 'Retention period for lightweight job metadata database records.', 'olama-pdf-tools' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><label for="setting-max_active_jobs_per_user"><?php esc_html_e( 'Max Active User Jobs', 'olama-pdf-tools' ); ?></label></th>
                            <td>
                                <input type="number" id="setting-max_active_jobs_per_user" name="max_active_jobs_per_user" value="<?php echo esc_attr( $settings['max_active_jobs_per_user'] ); ?>" min="1" step="1" class="small-text" />
                                <p class="description"><?php esc_html_e( 'Limits concurrent queued or processing jobs allowed per user at any single time.', 'olama-pdf-tools' ); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Instant Deletion options', 'olama-pdf-tools' ); ?></th>
                            <td>
                                <fieldset>
                                    <label for="setting-delete_immediately_after_zip">
                                        <input type="checkbox" id="setting-delete_immediately_after_zip" name="delete_immediately_after_zip" value="1" <?php checked( $settings['delete_immediately_after_zip'] ); ?> />
                                        <?php esc_html_e( 'Delete temporary files immediately after ZIP package download', 'olama-pdf-tools' ); ?>
                                    </label>
                                </fieldset>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Split Books', 'olama-pdf-tools' ); ?></th>
                            <td><fieldset class="book-settings-grid">
                                <label><input type="checkbox" id="setting-enable_split_books" name="enable_split_books" value="1" <?php checked($settings['enable_split_books']); ?>> <?php esc_html_e('Enable Split Books','olama-pdf-tools'); ?></label>
                                <label><input type="checkbox" id="setting-book_organize_by_unit" name="book_organize_by_unit" value="1" <?php checked($settings['book_organize_by_unit']); ?>> <?php esc_html_e('Organize ZIP by unit','olama-pdf-tools'); ?></label>
                                <label><input type="checkbox" id="setting-book_allow_overlap" name="book_allow_overlap" value="1" <?php checked($settings['book_allow_overlap']); ?>> <?php esc_html_e('Allow overlapping lesson ranges','olama-pdf-tools'); ?></label>
                                <label><input type="checkbox" id="setting-book_allow_duplicates" name="book_allow_duplicates" value="1" <?php checked($settings['book_allow_duplicates']); ?>> <?php esc_html_e('Allow duplicate ranges','olama-pdf-tools'); ?></label>
                                <label><input type="checkbox" id="setting-book_require_all_lessons" name="book_require_all_lessons" value="1" <?php checked($settings['book_require_all_lessons']); ?>> <?php esc_html_e('Require all lessons mapped or excluded','olama-pdf-tools'); ?></label>
                                <label><input type="checkbox" id="setting-book_allow_custom_rows" name="book_allow_custom_rows" value="1" <?php checked($settings['book_allow_custom_rows']); ?>> <?php esc_html_e('Allow custom rows','olama-pdf-tools'); ?></label>
                                <label><input type="checkbox" id="setting-book_generate_csv" name="book_generate_csv" value="1" <?php checked($settings['book_generate_csv']); ?>> <?php esc_html_e('Generate CSV manifest','olama-pdf-tools'); ?></label>
                                <label><input type="checkbox" id="setting-book_generate_json" name="book_generate_json" value="1" <?php checked($settings['book_generate_json']); ?>> <?php esc_html_e('Generate JSON manifest','olama-pdf-tools'); ?></label>
                            </fieldset></td>
                        </tr>
                        <tr><th><label for="setting-book_filename_template"><?php esc_html_e('Book filename template','olama-pdf-tools'); ?></label></th><td><input class="large-text" id="setting-book_filename_template" name="book_filename_template" value="<?php echo esc_attr($settings['book_filename_template']); ?>"><p class="description"><?php esc_html_e('Must include {number}. Supported: academic year, semester, grade, subject, unit and lesson placeholders.','olama-pdf-tools'); ?></p></td></tr>
                        <tr><th><?php esc_html_e('Book retention','olama-pdf-tools'); ?></th><td><label><?php esc_html_e('Draft source days','olama-pdf-tools'); ?> <input type="number" class="small-text" name="book_draft_source_retention" value="<?php echo esc_attr($settings['book_draft_source_retention']); ?>" min="1"></label> &nbsp; <label><?php esc_html_e('Completed source days','olama-pdf-tools'); ?> <input type="number" class="small-text" name="book_completed_source_retention" value="<?php echo esc_attr($settings['book_completed_source_retention']); ?>" min="1"></label> &nbsp; <label><?php esc_html_e('Output hours','olama-pdf-tools'); ?> <input type="number" class="small-text" name="book_output_retention" value="<?php echo esc_attr($settings['book_output_retention']); ?>" min="1"></label></td></tr>
                        <tr><th><?php esc_html_e('Book limits','olama-pdf-tools'); ?></th><td><label><?php esc_html_e('Default printed offset','olama-pdf-tools'); ?> <input type="number" class="small-text" name="book_default_offset" value="<?php echo esc_attr($settings['book_default_offset']); ?>"></label> &nbsp; <label><?php esc_html_e('Maximum lessons','olama-pdf-tools'); ?> <input type="number" class="small-text" name="book_max_lessons" value="<?php echo esc_attr($settings['book_max_lessons']); ?>" min="1"></label> &nbsp; <label><?php esc_html_e('Maximum custom rows','olama-pdf-tools'); ?> <input type="number" class="small-text" name="book_max_custom_rows" value="<?php echo esc_attr($settings['book_max_custom_rows']); ?>" min="0"></label></td></tr>
                        <tr><th><?php esc_html_e('Watermark policy','olama-pdf-tools'); ?></th><td><fieldset class="book-settings-grid"><label><input type="checkbox" name="watermark_enabled" value="1" <?php checked($settings['watermark_enabled']); ?>> Enable watermarking</label><label><input type="checkbox" name="watermark_allow_none" value="1" <?php checked($settings['watermark_allow_none']); ?>> Allow users to choose no watermark</label><label><input type="checkbox" name="watermark_allow_custom" value="1" <?php checked($settings['watermark_allow_custom']); ?>> Allow job/project custom watermark</label><label><input type="checkbox" name="watermark_manifest_text" value="1" <?php checked($settings['watermark_manifest_text']); ?>> Include watermark text in manifests</label></fieldset></td></tr>
                        <tr><th><?php esc_html_e('Watermark defaults','olama-pdf-tools'); ?></th><td><label>Mode <select name="watermark_default_mode"><option value="overlay" <?php selected($settings['watermark_default_mode'],'overlay'); ?>>Overlay</option><option value="underlay" <?php selected($settings['watermark_default_mode'],'underlay'); ?>>Underlay</option></select></label> <label>Scope <select name="watermark_default_scope"><option value="all_pages" <?php selected($settings['watermark_default_scope'],'all_pages'); ?>>All pages</option><option value="first_page_only" <?php selected($settings['watermark_default_scope'],'first_page_only'); ?>>First page only</option></select></label> <label>Text limit <input class="small-text" type="number" name="watermark_max_text_length" min="1" max="150" value="<?php echo esc_attr($settings['watermark_max_text_length']); ?>"></label></td></tr>
                        <tr><th><?php esc_html_e('Watermark image limits','olama-pdf-tools'); ?></th><td><label>MB <input class="small-text" type="number" name="watermark_max_image_size" min="1" max="20" value="<?php echo esc_attr($settings['watermark_max_image_size']); ?>"></label> <label>Width <input class="small-text" type="number" name="watermark_max_image_width" value="<?php echo esc_attr($settings['watermark_max_image_width']); ?>"></label> <label>Height <input class="small-text" type="number" name="watermark_max_image_height" value="<?php echo esc_attr($settings['watermark_max_image_height']); ?>"></label></td></tr>
                        <tr>
                            <th scope="row"><?php esc_html_e( 'Uninstall Behavior', 'olama-pdf-tools' ); ?></th>
                            <td>
                                <fieldset>
                                    <label for="setting-remove_data_on_uninstall">
                                        <input type="checkbox" id="setting-remove_data_on_uninstall" name="remove_data_on_uninstall" value="1" <?php checked( $settings['remove_data_on_uninstall'] ); ?> />
                                        <?php esc_html_e( 'Remove plugin options, database tables, and directories on uninstall', 'olama-pdf-tools' ); ?>
                                    </label>
                                </fieldset>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <div class="submit-settings-row">
                    <button type="button" class="button button-primary button-hero" id="btn-save-settings"><?php esc_html_e( 'Save Settings', 'olama-pdf-tools' ); ?></button>
                    <span class="settings-save-success-msg" id="settings-save-success-msg" style="display: none;"><span class="dashicons dashicons-yes"></span> <?php esc_html_e( 'Saved!', 'olama-pdf-tools' ); ?></span>
                </div>
            </form>
        </div>
    </div>

    <!-- Right Column: Diagnostics & Self-Test -->
    <div class="diagnostics-column">
        <!-- Self Test Suite Card -->
        <div class="olama-pdf-card self-test-card">
            <h3><span class="dashicons dashicons-superhero"></span> <?php esc_html_e( 'Diagnostic Self-Test', 'olama-pdf-tools' ); ?></h3>
            <p class="card-subtitle-hint"><?php esc_html_e( 'Triggers a localized isolated validation run testing binary executions, PDF operations, database states, and scheduler queues.', 'olama-pdf-tools' ); ?></p>
            
            <button type="button" class="button button-secondary button-hero" id="btn-run-self-test"><?php esc_html_e( 'Run Self-Test', 'olama-pdf-tools' ); ?></button>

            <!-- Self-Test Progress overlay & logs -->
            <div class="self-test-results-box" id="self-test-results" style="display: none;">
                <div class="self-test-overall-badge pass-badge" id="self-test-overall-badge" style="display: none;"><?php esc_html_e( 'PASSED', 'olama-pdf-tools' ); ?></div>
                <div class="self-test-overall-badge fail-badge" id="self-test-overall-badge-failed" style="display: none;"><?php esc_html_e( 'FAILED', 'olama-pdf-tools' ); ?></div>

                <ul class="self-test-checklist" id="self-test-checklist-ul">
                    <!-- Populated dynamically -->
                </ul>
            </div>
        </div>

        <!-- Diagnostic Indicators System Info Card -->
        <div class="olama-pdf-card diagnostics-info-card">
            <h3><span class="dashicons dashicons-chart-bar"></span> <?php esc_html_e( 'System Diagnostics', 'olama-pdf-tools' ); ?></h3>
            <table class="diagnostics-info-table">
                <tbody>
                    <!-- QPDF -->
                    <tr>
                        <th><?php esc_html_e( 'QPDF Binary Path:', 'olama-pdf-tools' ); ?></th>
                        <td>
                            <?php if ( $caps['binary_found'] ) : ?>
                                <span class="badge badge-pass"><?php esc_html_e( 'Found', 'olama-pdf-tools' ); ?></span>
                                <code class="code-font"><?php echo esc_html( $caps['binary_path'] ); ?></code>
                            <?php else : ?>
                                <span class="badge badge-fail"><?php esc_html_e( 'Missing', 'olama-pdf-tools' ); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'QPDF Version:', 'olama-pdf-tools' ); ?></th>
                        <td><code class="code-font"><?php echo esc_html( $caps['version'] ); ?></code></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'QPDF Capabilities:', 'olama-pdf-tools' ); ?></th>
                        <td class="capabilities-cell">
                            <span class="cap-tag <?php echo $caps['split_pages'] ? 'cap-pass' : 'cap-fail'; ?>"><?php esc_html_e( '--split-pages', 'olama-pdf-tools' ); ?></span>
                            <span class="cap-tag <?php echo $caps['split_pages_n'] ? 'cap-pass' : 'cap-fail'; ?>"><?php esc_html_e( '--split-pages=N', 'olama-pdf-tools' ); ?></span>
                            <span class="cap-tag <?php echo $caps['password_file'] ? 'cap-pass' : 'cap-fail'; ?>"><?php esc_html_e( '--password-file', 'olama-pdf-tools' ); ?></span>
                            <span class="cap-tag <?php echo $caps['json_output'] ? 'cap-pass' : 'cap-fail'; ?>"><?php esc_html_e( '--json', 'olama-pdf-tools' ); ?></span>
                        </td>
                    </tr>

                    <!-- PHP Environment details -->
                    <tr>
                        <th><?php esc_html_e( 'proc_open() Function:', 'olama-pdf-tools' ); ?></th>
                        <td>
                            <?php if ( $procOpenAvailable ) : ?>
                                <span class="badge badge-pass"><?php esc_html_e( 'Enabled', 'olama-pdf-tools' ); ?></span>
                            <?php else : ?>
                                <span class="badge badge-fail"><?php esc_html_e( 'Disabled', 'olama-pdf-tools' ); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'ZIP Extension:', 'olama-pdf-tools' ); ?></th>
                        <td>
                            <?php if ( $zipAvailable ) : ?>
                                <span class="badge badge-pass"><?php esc_html_e( 'Available', 'olama-pdf-tools' ); ?></span>
                            <?php else : ?>
                                <span class="badge badge-fail"><?php esc_html_e( 'Unavailable', 'olama-pdf-tools' ); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Action Scheduler:', 'olama-pdf-tools' ); ?></th>
                        <td>
                            <?php if ( $actionSchedulerAvailable ) : ?>
                                <span class="badge badge-pass"><?php esc_html_e( 'Active', 'olama-pdf-tools' ); ?></span>
                                <code class="code-font">v<?php echo esc_html( $actionSchedulerVersion ); ?></code>
                            <?php else : ?>
                                <span class="badge badge-fail"><?php esc_html_e( 'Inactive', 'olama-pdf-tools' ); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Temp Folder Writable:', 'olama-pdf-tools' ); ?></th>
                        <td>
                            <?php if ( $tempWritable ) : ?>
                                <span class="badge badge-pass"><?php esc_html_e( 'Pass', 'olama-pdf-tools' ); ?></span>
                                <code class="code-font"><?php echo esc_html( $tempDir ); ?></code>
                            <?php else : ?>
                                <span class="badge badge-fail"><?php esc_html_e( 'Fail (Not Writable)', 'olama-pdf-tools' ); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Database Table Status:', 'olama-pdf-tools' ); ?></th>
                        <td>
                            <?php if ( $tableExists ) : ?>
                                <span class="badge badge-pass"><?php esc_html_e( 'Ready', 'olama-pdf-tools' ); ?></span>
                                <code class="code-font"><?php echo esc_html( $tableName ); ?></code>
                            <?php else : ?>
                                <span class="badge badge-fail"><?php esc_html_e( 'Missing Table', 'olama-pdf-tools' ); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'Olama Academic:', 'olama-pdf-tools' ); ?></th>
                        <td><span class="badge <?php echo $academicAvailable?'badge-pass':'badge-fail'; ?>"><?php echo $academicAvailable?esc_html__('Available','olama-pdf-tools'):esc_html__('Unavailable','olama-pdf-tools'); ?></span><?php if($academicAvailable): ?><small><?php esc_html_e(' Olama School academic provider APIs detected.','olama-pdf-tools'); ?></small><?php endif; ?></td>
                    </tr>
                    <tr><th><?php esc_html_e('Book project tables:','olama-pdf-tools'); ?></th><td><span class="badge <?php echo $bookProjectTableExists&&$bookMappingTableExists?'badge-pass':'badge-fail'; ?>"><?php echo $bookProjectTableExists&&$bookMappingTableExists?esc_html__('Ready','olama-pdf-tools'):esc_html__('Missing','olama-pdf-tools'); ?></span></td></tr>
                    <tr>
                        <th><?php esc_html_e( 'PHP Version Details:', 'olama-pdf-tools' ); ?></th>
                        <td><code class="code-font"><?php echo esc_html( $phpVersion ); ?></code></td>
                    </tr>
                    <tr>
                        <th><?php esc_html_e( 'PHP Limits:', 'olama-pdf-tools' ); ?></th>
                        <td>
                            <span class="limit-tag">Memory: <strong><?php echo esc_html( $memoryLimit ); ?></strong></span>
                            <span class="limit-tag">Execution: <strong><?php echo esc_html( $maxExecutionTime ); ?>s</strong></span>
                            <span class="limit-tag">Post Max: <strong><?php echo esc_html( $postMaxSize ); ?></strong></span>
                        </td>
                    </tr>
                </tbody>
            </table>
            
            <div class="nginx-advisory-box">
                <span class="dashicons dashicons-admin-generic"></span>
                <p><strong><?php esc_html_e( 'Nginx Web Server Note:', 'olama-pdf-tools' ); ?></strong> <?php esc_html_e( 'The web server may enforce upload limits that WordPress cannot detect. If large uploads fail immediately, verify Nginx client_max_body_size settings.', 'olama-pdf-tools' ); ?></p>
            </div>
        </div>

        <!-- Installation Guidance Box -->
        <div class="olama-pdf-card install-guide-card">
            <h3><span class="dashicons dashicons-editor-code"></span> <?php esc_html_e( 'Server Installation Commands', 'olama-pdf-tools' ); ?></h3>
            <p><?php esc_html_e( 'If capabilities or binaries are missing, run the following commands on your Ubuntu/Debian server:', 'olama-pdf-tools' ); ?></p>
            
            <pre class="code-console"><code>sudo apt update
sudo apt install qpdf php-zip
sudo systemctl restart php8.2-fpm</code></pre>
            <p class="sub-hint"><?php esc_html_e( 'Replace php8.2-fpm with the exact version powering your WordPress PHP execution handler (e.g. php8.3-fpm, php8.4-fpm, or apache2).', 'olama-pdf-tools' ); ?></p>

            <p><?php esc_html_e( 'Nginx request configuration guide:', 'olama-pdf-tools' ); ?></p>
            <pre class="code-console"><code># Add inside HTTP or server context in /etc/nginx/nginx.conf
client_max_body_size 100M;</code></pre>
        </div>
    </div>
</div>
