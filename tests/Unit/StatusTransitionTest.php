<?php
declare(strict_types=1);

namespace Olama\PdfTools\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Olama\PdfTools\Domain\StatusTransition;
use Olama\PdfTools\Domain\JobStatus;

class StatusTransitionTest extends TestCase {
    /**
     * Test valid standard status flow transitions.
     */
    public function testValidTransitions(): void {
        $this->assertTrue( StatusTransition::isValid( JobStatus::UPLOADED, JobStatus::VALIDATING ) );
        $this->assertTrue( StatusTransition::isValid( JobStatus::UPLOADED, JobStatus::QUEUED ) );
        $this->assertTrue( StatusTransition::isValid( JobStatus::VALIDATING, JobStatus::QUEUED ) );
        $this->assertTrue( StatusTransition::isValid( JobStatus::QUEUED, JobStatus::PROCESSING ) );
        $this->assertTrue( StatusTransition::isValid( JobStatus::PROCESSING, JobStatus::PACKAGING ) );
        $this->assertTrue( StatusTransition::isValid( JobStatus::PACKAGING, JobStatus::COMPLETED ) );

        // Failures
        $this->assertTrue( StatusTransition::isValid( JobStatus::VALIDATING, JobStatus::FAILED ) );
        $this->assertTrue( StatusTransition::isValid( JobStatus::QUEUED, JobStatus::FAILED ) );
        $this->assertTrue( StatusTransition::isValid( JobStatus::PROCESSING, JobStatus::FAILED ) );
        $this->assertTrue( StatusTransition::isValid( JobStatus::PACKAGING, JobStatus::FAILED ) );

        // Administrative
        $this->assertTrue( StatusTransition::isValid( JobStatus::QUEUED, JobStatus::CANCELLED ) );
        $this->assertTrue( StatusTransition::isValid( JobStatus::FAILED, JobStatus::QUEUED ) ); // Retry
        $this->assertTrue( StatusTransition::isValid( JobStatus::STALLED, JobStatus::QUEUED ) ); // Retry
        $this->assertTrue( StatusTransition::isValid( JobStatus::COMPLETED, JobStatus::EXPIRED ) );
        $this->assertTrue( StatusTransition::isValid( JobStatus::COMPLETED, JobStatus::DELETED ) );
    }

    /**
     * Test invalid status flow transitions are blocked.
     */
    public function testInvalidTransitions(): void {
        $this->assertFalse( StatusTransition::isValid( JobStatus::QUEUED, JobStatus::QUEUED ) );

        // Can't go backwards in main execution flow
        $this->assertFalse( StatusTransition::isValid( JobStatus::PROCESSING, JobStatus::QUEUED ) );
        $this->assertFalse( StatusTransition::isValid( JobStatus::COMPLETED, JobStatus::PROCESSING ) );

        // Can't transition from terminal deleted
        $this->assertFalse( StatusTransition::isValid( JobStatus::DELETED, JobStatus::QUEUED ) );
        $this->assertFalse( StatusTransition::isValid( JobStatus::DELETED, JobStatus::COMPLETED ) );

        // Can't transition from cancelled to processing directly
        $this->assertFalse( StatusTransition::isValid( JobStatus::CANCELLED, JobStatus::PROCESSING ) );
    }
}
