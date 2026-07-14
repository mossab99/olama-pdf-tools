<?php
declare(strict_types=1);

namespace Olama\PdfTools\Infrastructure\Queue;

use Exception;
use Olama\PdfTools\Domain\Job;
use Olama\PdfTools\Support\ErrorCodes;

class JobDispatcher {
    private const HOOK = 'olama_pdf_tools_process_job';
    private const GROUP = 'olama-pdf-tools';

    /**
     * Dispatch a background action for a PDF job.
     * Returns the action ID or null on failure.
     */
    public function dispatch( Job $job, bool $forceNew = false ): ?string {
        if ( ! function_exists( 'as_schedule_single_action' ) ) {
            throw new Exception( __( 'Background queue processing is unavailable.', 'olama-pdf-tools' ), 500 );
        }

        $args = [ 'job_uuid' => $job->jobUuid ];

        // Check if there is already a pending execution for this job
        if ( ! $forceNew && function_exists( 'as_has_scheduled_action' ) ) {
            $existingActionId = as_has_scheduled_action( self::HOOK, $args, self::GROUP );
            if ( $existingActionId ) {
                return (string) $existingActionId;
            }
        }

        $actionId = as_schedule_single_action(
            time(),
            self::HOOK,
            $args,
            self::GROUP
        );

        if ( ! $actionId ) {
            throw new Exception( __( 'Failed to queue the background processing action.', 'olama-pdf-tools' ), 500 );
        }

        return (string) $actionId;
    }

    /**
     * Cancel any scheduled actions for a job.
     */
    public function cancel( Job $job ): void {
        if ( function_exists( 'as_unschedule_all_actions' ) ) {
            as_unschedule_all_actions( self::HOOK, [ 'job_uuid' => $job->jobUuid ], self::GROUP );
        }
    }
}
