<?php
/**
 * Olama PDF Tools Uninstall Hook
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

$settings = get_option( 'olama_pdf_tools_settings', [] );
$remove_data = ! empty( $settings['remove_data_on_uninstall'] );

if ( $remove_data ) {
    global $wpdb;

    // 1. Delete plugin settings
    delete_option( 'olama_pdf_tools_settings' );
    delete_option( 'olama_pdf_tools_drive_connection' );

    // 2. Drop database table
    foreach ( [ 'olama_pdf_drive_files', 'olama_pdf_drive_syncs', 'olama_pdf_book_mappings', 'olama_pdf_book_projects', 'olama_pdf_watermark_profiles', 'olama_pdf_jobs' ] as $table ) {
        $wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}{$table}" );
    }
    delete_option( 'olama_pdf_tools_schema_version' );

    // 3. Remove capabilities
    $roles = [ 'administrator' ];
    foreach ( $roles as $role_name ) {
        $role = get_role( $role_name );
        if ( $role ) {
            $role->remove_cap( 'manage_olama_pdf_tools' );
        }
    }

    // 4. Remove scheduled cron events
    wp_clear_scheduled_hook( 'olama_pdf_tools_cleanup_event' );
    wp_clear_scheduled_hook( 'olama_pdf_tools_stale_job_event' );

    // 5. Clean up temporary files
    $temp_dir_root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'olama-pdf-tools';
    if ( is_dir( $temp_dir_root ) ) {
        olama_pdf_tools_uninstall_rmdir( $temp_dir_root );
    }

    // 6. Cancel Action Scheduler jobs
    if ( function_exists( 'as_unschedule_all_actions' ) ) {
        as_unschedule_all_actions( 'olama_pdf_tools_process_job' );
        as_unschedule_all_actions( 'olama_pdf_tools_process_drive_sync' );
    }
}

/**
 * Recursively delete a directory safely.
 */
function olama_pdf_tools_uninstall_rmdir( $dir ) {
    if ( ! is_dir( $dir ) ) {
        return;
    }

    // Strict safety check: ensure the path contains 'olama-pdf-tools'
    if ( false === strpos( $dir, 'olama-pdf-tools' ) ) {
        return;
    }

    $files = array_diff( scandir( $dir ), [ '.', '..' ] );
    foreach ( $files as $file ) {
        $path = $dir . DIRECTORY_SEPARATOR . $file;
        if ( is_dir( $path ) ) {
            olama_pdf_tools_uninstall_rmdir( $path );
        } else {
            @unlink( $path );
        }
    }
    @rmdir( $dir );
}
