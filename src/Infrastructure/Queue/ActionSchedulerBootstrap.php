<?php
declare(strict_types=1);

namespace Olama\PdfTools\Infrastructure\Queue;

class ActionSchedulerBootstrap {
    /**
     * Bootstrap Action Scheduler safely.
     */
    public static function init(): void {
        // Action Scheduler uses a registration mechanism that picks the newest version
        // loaded across all plugins. We load the bundled entry file if not already loaded.
        if ( ! class_exists( 'ActionScheduler', false ) ) {
            $entry = OLAMA_PDF_TOOLS_PATH . 'vendor/woocommerce/action-scheduler/action-scheduler.php';
            if ( file_exists( $entry ) ) {
                require_once $entry;
            }
        }

        // If we loaded action-scheduler during or after plugins_loaded, force initialization immediately
        if ( did_action( 'plugins_loaded' ) && ! class_exists( 'ActionScheduler', false ) && function_exists( 'action_scheduler_initialize_3_dot_9_dot_3' ) ) {
            action_scheduler_initialize_3_dot_9_dot_3();
            if ( class_exists( 'ActionScheduler_Versions', false ) ) {
                \ActionScheduler_Versions::initialize_latest_version();
            }
        }
    }
}
