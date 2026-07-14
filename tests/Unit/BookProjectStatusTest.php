<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;
use Olama\PdfTools\Domain\BookProjectStatus;

final class BookProjectStatusTest extends TestCase {
    public function testLifecycleTransitions():void{self::assertTrue(BookProjectStatus::canTransition(BookProjectStatus::DRAFT,BookProjectStatus::MAPPING));self::assertTrue(BookProjectStatus::canTransition(BookProjectStatus::READY,BookProjectStatus::QUEUED));self::assertTrue(BookProjectStatus::canTransition(BookProjectStatus::QUEUED,BookProjectStatus::PROCESSING));self::assertTrue(BookProjectStatus::canTransition(BookProjectStatus::PROCESSING,BookProjectStatus::COMPLETED));self::assertFalse(BookProjectStatus::canTransition(BookProjectStatus::PROCESSING,BookProjectStatus::DRAFT));self::assertFalse(BookProjectStatus::canTransition(BookProjectStatus::DELETED,BookProjectStatus::DRAFT));}
    public function testOnlyQueueAndProcessingAreActive():void{self::assertTrue(BookProjectStatus::isActive(BookProjectStatus::QUEUED));self::assertTrue(BookProjectStatus::isActive(BookProjectStatus::PROCESSING));self::assertFalse(BookProjectStatus::isActive(BookProjectStatus::READY));}
}
