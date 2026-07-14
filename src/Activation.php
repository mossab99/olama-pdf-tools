<?php
declare(strict_types=1);

namespace Olama\PdfTools;

class Activation {
    private const SCHEMA_VERSION = '2.2.0';
    /**
     * Run on plugin activation.
     */
    public static function activate(): void {
        self::checkRequirements();
        self::createTables();
        self::grantCapabilities();
        self::scheduleEvents();
    }

    /**
     * Validate PHP and WordPress version requirements.
     */
    private static function checkRequirements(): void {
        if ( version_compare( PHP_VERSION, '8.1', '<' ) ) {
            deactivate_plugins( OLAMA_PDF_TOOLS_BASENAME );
            wp_die(
                esc_html__( 'Olama PDF Tools requires PHP version 8.1 or higher.', 'olama-pdf-tools' ),
                esc_html__( 'Plugin Activation Error', 'olama-pdf-tools' ),
                [ 'back_link' => true ]
            );
        }

        global $wp_version;
        if ( version_compare( $wp_version, '6.4', '<' ) ) {
            deactivate_plugins( OLAMA_PDF_TOOLS_BASENAME );
            wp_die(
                esc_html__( 'Olama PDF Tools requires WordPress version 6.4 or higher.', 'olama-pdf-tools' ),
                esc_html__( 'Plugin Activation Error', 'olama-pdf-tools' ),
                [ 'back_link' => true ]
            );
        }
    }

    /**
     * Create the custom jobs table.
     */
    public static function maybeUpgrade(): void {
        if ( get_option( 'olama_pdf_tools_schema_version' ) !== self::SCHEMA_VERSION ) self::createTables();
    }

    private static function createTables(): void {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charsetCollate = $wpdb->get_charset_collate();
        $tableName = $wpdb->prefix . 'olama_pdf_jobs';

        $sql = "CREATE TABLE {$tableName} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            job_uuid VARCHAR(36) NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            source_filename VARCHAR(255) NOT NULL,
            source_size BIGINT UNSIGNED NOT NULL,
            source_hash VARCHAR(64) NOT NULL,
            page_count INT UNSIGNED NOT NULL,
            is_encrypted TINYINT(1) NOT NULL DEFAULT 0,
            operation VARCHAR(50) NOT NULL,
            operation_config LONGTEXT NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'uploaded',
            stage VARCHAR(20) NOT NULL DEFAULT 'none',
            progress_message TEXT NULL,
            output_count INT UNSIGNED NOT NULL DEFAULT 0,
            output_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
            scheduler_action_id VARCHAR(100) NULL,
            attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
            max_attempts INT UNSIGNED NOT NULL DEFAULT 2,
            lock_token VARCHAR(64) NULL,
            lock_acquired_at DATETIME NULL,
            worker_identifier VARCHAR(100) NULL,
            worker_started_at DATETIME NULL,
            heartbeat_at DATETIME NULL,
            queue_wait_duration INT UNSIGNED NOT NULL DEFAULT 0,
            processing_duration INT UNSIGNED NOT NULL DEFAULT 0,
            error_code VARCHAR(50) NULL,
            error_message TEXT NULL,
            created_at DATETIME NOT NULL,
            queued_at DATETIME NULL,
            started_at DATETIME NULL,
            completed_at DATETIME NULL,
            expires_at DATETIME NULL,
            stalled_at DATETIME NULL,
            deleted_at DATETIME NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY job_uuid (job_uuid),
            KEY user_id (user_id),
            KEY status (status),
            KEY heartbeat_at (heartbeat_at),
            KEY expires_at (expires_at),
            KEY deleted_at (deleted_at)
        ) {$charsetCollate};";

        dbDelta( $sql );

        $projects = $wpdb->prefix . 'olama_pdf_book_projects';
        dbDelta( "CREATE TABLE {$projects} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            project_uuid VARCHAR(36) NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            title VARCHAR(255) NOT NULL,
            status VARCHAR(32) NOT NULL DEFAULT 'draft',
            version INT UNSIGNED NOT NULL DEFAULT 1,
            academic_year_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            academic_year_name VARCHAR(100) NOT NULL DEFAULT '',
            semester_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            semester_name VARCHAR(100) NOT NULL DEFAULT '',
            grade_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            grade_name VARCHAR(100) NOT NULL DEFAULT '',
            subject_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            subject_name VARCHAR(150) NOT NULL DEFAULT '',
            source_filename VARCHAR(255) NOT NULL DEFAULT '',
            source_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
            source_hash VARCHAR(64) NOT NULL DEFAULT '',
            source_page_count INT UNSIGNED NOT NULL DEFAULT 0,
            source_is_encrypted TINYINT(1) NOT NULL DEFAULT 0,
            source_available TINYINT(1) NOT NULL DEFAULT 0,
            mappings_require_review TINYINT(1) NOT NULL DEFAULT 0,
            edition_label VARCHAR(100) NOT NULL DEFAULT '',
            printed_page_offset INT NOT NULL DEFAULT 0,
            filename_template VARCHAR(500) NOT NULL,
            organize_by_unit TINYINT(1) NOT NULL DEFAULT 1,
            watermark_config LONGTEXT NULL,
            mapping_count INT UNSIGNED NOT NULL DEFAULT 0,
            mapped_lesson_count INT UNSIGNED NOT NULL DEFAULT 0,
            excluded_lesson_count INT UNSIGNED NOT NULL DEFAULT 0,
            warning_count INT UNSIGNED NOT NULL DEFAULT 0,
            latest_job_uuid VARCHAR(36) NULL,
            source_expires_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            queued_at DATETIME NULL,
            completed_at DATETIME NULL,
            archived_at DATETIME NULL,
            deleted_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY project_uuid (project_uuid),
            KEY user_status (user_id,status),
            KEY academic_context (academic_year_id,semester_id,grade_id,subject_id),
            KEY source_expires_at (source_expires_at),
            KEY updated_at (updated_at)
        ) {$charsetCollate};" );

        $mappings = $wpdb->prefix . 'olama_pdf_book_mappings';
        dbDelta( "CREATE TABLE {$mappings} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            mapping_uuid VARCHAR(36) NOT NULL,
            project_id BIGINT UNSIGNED NOT NULL,
            unit_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            unit_name VARCHAR(255) NOT NULL DEFAULT '',
            unit_sequence VARCHAR(30) NOT NULL DEFAULT '',
            lesson_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
            lesson_name VARCHAR(255) NOT NULL DEFAULT '',
            lesson_sequence VARCHAR(30) NOT NULL DEFAULT '',
            global_sequence INT UNSIGNED NOT NULL DEFAULT 0,
            row_type VARCHAR(32) NOT NULL DEFAULT 'lesson',
            start_page INT NULL, end_page INT NULL, printed_start_page INT NULL, printed_end_page INT NULL,
            page_count INT UNSIGNED NOT NULL DEFAULT 0,
            is_excluded TINYINT(1) NOT NULL DEFAULT 0,
            exclusion_reason VARCHAR(500) NOT NULL DEFAULT '',
            include_in_output TINYINT(1) NOT NULL DEFAULT 1,
            output_filename VARCHAR(255) NOT NULL DEFAULT '',
            validation_status VARCHAR(20) NOT NULL DEFAULT 'pending',
            validation_message TEXT NULL,
            created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY mapping_uuid (mapping_uuid),
            KEY project_sequence (project_id,global_sequence),
            KEY unit_id (unit_id),
            KEY lesson_id (lesson_id),
            KEY validation_status (validation_status)
        ) {$charsetCollate};" );
        $profiles=$wpdb->prefix.'olama_pdf_watermark_profiles';
        dbDelta("CREATE TABLE {$profiles} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, profile_uuid VARCHAR(36) NOT NULL, name VARCHAR(150) NOT NULL,
            description TEXT NULL, status VARCHAR(20) NOT NULL DEFAULT 'active', is_global_default TINYINT(1) NOT NULL DEFAULT 0,
            watermark_type VARCHAR(30) NOT NULL, application_mode VARCHAR(20) NOT NULL DEFAULT 'overlay', page_scope VARCHAR(30) NOT NULL DEFAULT 'all_pages',
            text_content TEXT NULL, text_font_family VARCHAR(100) NOT NULL DEFAULT 'dejavusans', text_font_size DECIMAL(8,2) NOT NULL DEFAULT 42,
            text_color VARCHAR(7) NOT NULL DEFAULT '#777777', text_opacity DECIMAL(5,2) NOT NULL DEFAULT 12, text_rotation DECIMAL(7,2) NOT NULL DEFAULT -35,
            text_position VARCHAR(30) NOT NULL DEFAULT 'center', text_margin_x DECIMAL(8,2) NOT NULL DEFAULT 20, text_margin_y DECIMAL(8,2) NOT NULL DEFAULT 20,
            image_storage_key VARCHAR(255) NULL, image_hash VARCHAR(64) NULL, image_original_filename VARCHAR(255) NULL, image_mime_type VARCHAR(30) NULL,
            image_width INT UNSIGNED NOT NULL DEFAULT 0, image_height INT UNSIGNED NOT NULL DEFAULT 0, image_scale DECIMAL(6,2) NOT NULL DEFAULT 20,
            image_opacity DECIMAL(5,2) NOT NULL DEFAULT 15, image_position VARCHAR(30) NOT NULL DEFAULT 'center', image_margin_x DECIMAL(8,2) NOT NULL DEFAULT 20, image_margin_y DECIMAL(8,2) NOT NULL DEFAULT 20,
            created_by BIGINT UNSIGNED NOT NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, deleted_at DATETIME NULL,
            PRIMARY KEY(id), UNIQUE KEY profile_uuid(profile_uuid), KEY active_name(status,name), KEY global_default(is_global_default), KEY deleted_at(deleted_at)
        ) {$charsetCollate};");
        $projectColumns=$wpdb->get_col("SHOW COLUMNS FROM {$projects}",0);
        if(is_array($projectColumns)&&!in_array('watermark_config',$projectColumns,true)){$wpdb->query("ALTER TABLE {$projects} ADD watermark_config LONGTEXT NULL AFTER organize_by_unit");}
        $driveSyncs=$wpdb->prefix.'olama_pdf_drive_syncs';
        dbDelta("CREATE TABLE {$driveSyncs} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            sync_uuid VARCHAR(36) NOT NULL, project_uuid VARCHAR(36) NOT NULL, project_version INT UNSIGNED NOT NULL,
            job_uuid VARCHAR(36) NOT NULL, user_id BIGINT UNSIGNED NOT NULL, status VARCHAR(24) NOT NULL DEFAULT 'queued',
            stage VARCHAR(32) NOT NULL DEFAULT 'queued', snapshot LONGTEXT NOT NULL, attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
            max_attempts INT UNSIGNED NOT NULL DEFAULT 5, files_total INT UNSIGNED NOT NULL DEFAULT 0,
            files_uploaded INT UNSIGNED NOT NULL DEFAULT 0, files_updated INT UNSIGNED NOT NULL DEFAULT 0,
            files_skipped INT UNSIGNED NOT NULL DEFAULT 0, bytes_total BIGINT UNSIGNED NOT NULL DEFAULT 0,
            bytes_uploaded BIGINT UNSIGNED NOT NULL DEFAULT 0, root_folder_id VARCHAR(255) NULL,
            lock_token VARCHAR(64) NULL, heartbeat_at DATETIME NULL, error_code VARCHAR(64) NULL, error_message TEXT NULL,
            created_at DATETIME NOT NULL, queued_at DATETIME NULL, started_at DATETIME NULL, completed_at DATETIME NULL, updated_at DATETIME NOT NULL,
            PRIMARY KEY (id), UNIQUE KEY sync_uuid (sync_uuid), KEY project_status (project_uuid,status), KEY user_status (user_id,status), KEY heartbeat_at (heartbeat_at)
        ) {$charsetCollate};");
        $driveFiles=$wpdb->prefix.'olama_pdf_drive_files';
        dbDelta("CREATE TABLE {$driveFiles} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, record_uuid VARCHAR(36) NOT NULL, project_uuid VARCHAR(36) NOT NULL,
            job_uuid VARCHAR(36) NOT NULL, identity_key VARCHAR(191) NOT NULL, record_type VARCHAR(20) NOT NULL,
            drive_id VARCHAR(255) NOT NULL, parent_drive_id VARCHAR(255) NOT NULL, drive_name VARCHAR(255) NOT NULL,
            local_hash VARCHAR(64) NOT NULL DEFAULT '', local_size BIGINT UNSIGNED NOT NULL DEFAULT 0,
            verified_at DATETIME NULL, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL,
            PRIMARY KEY (id), UNIQUE KEY record_uuid (record_uuid), UNIQUE KEY project_identity (project_uuid,identity_key), KEY drive_id (drive_id), KEY job_uuid (job_uuid)
        ) {$charsetCollate};");
        update_option( 'olama_pdf_tools_schema_version', self::SCHEMA_VERSION, false );
        \Olama\PdfTools\Infrastructure\Qpdf\QpdfCapabilities::clear();
    }

    /**
     * Grant capabilities on activation.
     */
    private static function grantCapabilities(): void {
        // Grant primary capability to administrator
        $role = get_role( 'administrator' );
        if ( $role ) {
            $role->add_cap( 'manage_olama_pdf_tools' );
        }
    }

    /**
     * Schedule periodic background cron events.
     */
    private static function scheduleEvents(): void {
        // 1. Scheduled cleanup of expired files (hourly)
        if ( ! wp_next_scheduled( 'olama_pdf_tools_cleanup_event' ) ) {
            wp_schedule_event( time(), 'hourly', 'olama_pdf_tools_cleanup_event' );
        }

        // 2. Watchdog scan for stalled jobs (every 10 minutes)
        // Add a custom cron schedule if it doesn't exist
        add_filter( 'cron_schedules', function( $schedules ) {
            $schedules['every_ten_minutes'] = [
                'interval' => 600,
                'display'  => __( 'Every 10 Minutes', 'olama-pdf-tools' )
            ];
            return $schedules;
        } );

        if ( ! wp_next_scheduled( 'olama_pdf_tools_stale_job_event' ) ) {
            wp_schedule_event( time(), 'every_ten_minutes', 'olama_pdf_tools_stale_job_event' );
        }
    }
}
