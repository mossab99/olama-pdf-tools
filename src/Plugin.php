<?php
declare(strict_types=1);

namespace Olama\PdfTools;

use Olama\PdfTools\Http\Router;
use Olama\PdfTools\Admin\Menu;
use Olama\PdfTools\Admin\ControlCenterIntegration;
use Olama\PdfTools\Infrastructure\Queue\JobWorker;
use Olama\PdfTools\Infrastructure\Queue\SplitBookWorker;
use Olama\PdfTools\Application\CleanupService;
use Olama\PdfTools\Application\StaleJobService;
use Olama\PdfTools\Application\BookCleanupService;

class Plugin {
    private static ?Plugin $instance = null;

    private function __construct() {}

    /**
     * Singleton instance.
     */
    public static function getInstance(): Plugin {
        if ( null === self::$instance ) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Initialize the plugin hooks.
     */
    public function init(): void {
        Activation::maybeUpgrade();
        // Load translations
        add_action( 'init', [ $this, 'loadTextdomain' ] );

        // Add support for custom 10 minute schedule if loaded within the WP cycle
        add_filter( 'cron_schedules', [ $this, 'addCustomCronSchedules' ] );

        // Register REST API and admin post routes
        Router::register();

        // Register Admin menus and layout controllers
        Menu::register();
        ControlCenterIntegration::register();

        // Connect Action Scheduler Background Worker
        add_action( 'olama_pdf_tools_process_job', [ $this, 'runBackgroundWorker' ], 10, 1 );
        add_action( 'olama_pdf_tools_process_drive_sync', [ $this, 'runDriveWorker' ], 10, 1 );
        add_action( 'olama_pdf_tools_book_completed', [ $this, 'autoQueueDriveSync' ], 10, 2 );

        // Connect periodic cron actions
        add_action( 'olama_pdf_tools_cleanup_event', [ $this, 'runCronCleanup' ] );
        add_action( 'olama_pdf_tools_stale_job_event', [ $this, 'runCronStaleJobScan' ] );
    }

    /**
     * Load translation files.
     */
    public function loadTextdomain(): void {
        load_plugin_textdomain(
            'olama-pdf-tools',
            false,
            dirname( OLAMA_PDF_TOOLS_BASENAME ) . '/languages'
        );
    }

    /**
     * Define custom cron interval for stalled checkups.
     */
    public function addCustomCronSchedules( array $schedules ): array {
        if ( ! isset( $schedules['every_ten_minutes'] ) ) {
            $schedules['every_ten_minutes'] = [
                'interval' => 600,
                'display'  => __( 'Every 10 Minutes', 'olama-pdf-tools' )
            ];
        }
        return $schedules;
    }

    /**
     * Trigger Action Scheduler job processing.
     */
    public function runBackgroundWorker( string $jobUuid ): void {
        if ( ! empty( $jobUuid ) ) {
            $job = ( new \Olama\PdfTools\Infrastructure\JobRepository() )->getByUuid( $jobUuid );
            $worker = $job && 'split_book' === $job->operation ? new SplitBookWorker() : new JobWorker();
            $worker->execute( $jobUuid );
        }
    }

    public function runDriveWorker( string $syncUuid ): void {
        ( new \Olama\PdfTools\GoogleDrive\DriveSyncWorker() )->execute( $syncUuid );
    }

    public function autoQueueDriveSync( string $projectUuid, int $userId ): void {
        if ( ! \Olama\PdfTools\Support\Settings::get( 'drive_auto_sync' ) ) return;
        $state=(new \Olama\PdfTools\GoogleDrive\ConnectionStore())->publicState();
        if (($state['status']??'')!=='connected') return;
        try { ( new \Olama\PdfTools\GoogleDrive\DriveSyncService() )->queue( $projectUuid, $userId, true ); } catch ( \Throwable $e ) {}
    }

    /**
     * Run periodic file cleanup cron task.
     */
    public function runCronCleanup(): void {
        $cleanupService = new CleanupService();
        $cleanupService->runScheduledCleanup();
        $cleanupService->purgeOrphans();
        $cleanupService->purgeOldHistory();
        $bookCleanup = new BookCleanupService();
        $bookCleanup->cleanupExpiredSources();
        $bookCleanup->cleanupPreviews();
    }

    /**
     * Run periodic stale watchdog scanner cron task.
     */
    public function runCronStaleJobScan(): void {
        $staleService = new StaleJobService();
        $staleService->detectAndStallJobs();
        ( new \Olama\PdfTools\GoogleDrive\DriveStaleSyncService() )->recover();
    }
}
