<?php
declare(strict_types=1);

namespace Olama\PdfTools;

class Deactivation {
    /**
     * Run on plugin deactivation.
     */
    public static function deactivate(): void {
        // Clear cron events
        wp_clear_scheduled_hook( 'olama_pdf_tools_cleanup_event' );
        wp_clear_scheduled_hook( 'olama_pdf_tools_stale_job_event' );
    }
}
