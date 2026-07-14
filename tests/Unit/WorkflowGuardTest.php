<?php
declare(strict_types=1);

namespace Olama\PdfTools\Tests\Unit;

use Exception;
use Olama\PdfTools\Application\CleanupService;
use Olama\PdfTools\Application\JobCreationService;
use Olama\PdfTools\Application\RetryService;
use Olama\PdfTools\Domain\Job;
use Olama\PdfTools\Domain\JobStatus;
use Olama\PdfTools\Infrastructure\JobRepository;
use PHPUnit\Framework\TestCase;

class WorkflowGuardRepository extends JobRepository {
    private Job $job;

    public function __construct( Job $job ) {
        $this->job = $job;
    }

    public function getByUuid( string $uuid ): ?Job {
        return $this->job;
    }
}

class WorkflowGuardTest extends TestCase {
    public function testQueueRejectsAnotherUsersUpload(): void {
        $job = $this->job( JobStatus::UPLOADED, 22 );
        $service = new JobCreationService( new WorkflowGuardRepository( $job ) );

        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'permission' );
        $service->configureAndQueue( $job->jobUuid, 'every_page', [], null, 11, false );
    }

    public function testQueueRejectsAlreadyQueuedJob(): void {
        $job = $this->job( JobStatus::QUEUED, 11 );
        $service = new JobCreationService( new WorkflowGuardRepository( $job ) );

        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'customizable' );
        $service->configureAndQueue( $job->jobUuid, 'every_page', [], null, 11, false );
    }

    public function testActiveFilesCannotBeForceDeleted(): void {
        $job = $this->job( JobStatus::PROCESSING, 11 );
        $service = new CleanupService( new WorkflowGuardRepository( $job ) );

        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'Active job files' );
        $service->forceDeleteJobFiles( $job->jobUuid, 11, false );
    }

    public function testQueuedJobCannotUseRetryEndpoint(): void {
        $job = $this->job( JobStatus::QUEUED, 11 );
        $service = new RetryService( new WorkflowGuardRepository( $job ) );

        $this->expectException( Exception::class );
        $this->expectExceptionMessage( 'Only failed or stalled' );
        $service->retry( $job->jobUuid, 11, false );
    }

    private function job( string $status, int $userId ): Job {
        $job = new Job();
        $job->id = 1;
        $job->jobUuid = '12345678-1234-1234-1234-123456789012';
        $job->userId = $userId;
        $job->status = $status;
        return $job;
    }
}
