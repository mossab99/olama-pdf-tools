<?php
declare(strict_types=1);

namespace Olama\PdfTools\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Olama\PdfTools\Domain\PageRangeParser;
use Exception;

class PageRangeParserTest extends TestCase {
    /**
     * Test valid page groups range parsing.
     */
    public function testValidGroupsParsing(): void {
        $maxPage = 20;
        $maxOutputs = 10;

        // "1" -> output 1: [1]
        $groups = PageRangeParser::parseGroups( '1', $maxPage, $maxOutputs );
        $this->assertEquals( [ [1] ], $groups );

        // "1-3" -> output 1: [1, 2, 3]
        $groups = PageRangeParser::parseGroups( '1-3', $maxPage, $maxOutputs );
        $this->assertEquals( [ [1, 2, 3] ], $groups );

        // "1,3,5" -> output 1: [1], output 2: [3], output 3: [5]
        $groups = PageRangeParser::parseGroups( '1,3,5', $maxPage, $maxOutputs );
        $this->assertEquals( [ [1], [3], [5] ], $groups );

        // "1-3,5,8-10" -> output 1: [1,2,3], output 2: [5], output 3: [8,9,10]
        $groups = PageRangeParser::parseGroups( '1-3,5,8-10', $maxPage, $maxOutputs );
        $this->assertEquals( [ [1, 2, 3], [5], [8, 9, 10] ], $groups );

        // Ignore harmless whitespace: "1, 3, 5-8"
        $groups = PageRangeParser::parseGroups( '1, 3,  5-8 ', $maxPage, $maxOutputs );
        $this->assertEquals( [ [1], [3], [5, 6, 7, 8] ], $groups );
    }

    /**
     * Test invalid page groups inputs are rejected.
     */
    public function testInvalidGroupsRejected(): void {
        $maxPage = 10;
        $maxOutputs = 5;

        $invalidInputs = [
            '0',        // Starts below 1
            '-1',       // Negative
            '3-',       // Open range
            '-5',       // Leading dash
            '5-3',      // Reversed
            '1,,3',     // Empty group token
            'abc',      // Non-numeric
            '1-a',      // Non-numeric bound
            '1;3',      // Bad separator
            '1-12',     // Exceeds total pages (12 > 10)
        ];

        foreach ( $invalidInputs as $input ) {
            $failed = false;
            try {
                PageRangeParser::parseGroups( $input, $maxPage, $maxOutputs );
            } catch ( Exception $e ) {
                $failed = true;
            }
            $this->assertTrue( $failed, "Input '{$input}' should have been rejected as invalid." );
        }
    }

    /**
     * Test group count limits.
     */
    public function testOutputsLimitEnforced(): void {
        $this->expectException( Exception::class );
        // Would generate 4 output files, but limit is 3
        PageRangeParser::parseGroups( '1,2,3,4', 10, 3 );
    }

    /**
     * Test overlap rejection.
     */
    public function testOverlapRejection(): void {
        $this->expectException( Exception::class );
        // Overlap on page 3
        PageRangeParser::parseGroups( '1-3,3-5', 10, 5 );
    }

    /**
     * Test valid extract selected pages parsing.
     */
    public function testValidSingleParsing(): void {
        $maxPage = 20;

        $pages = PageRangeParser::parseSingle( '1,3,5-8,12', $maxPage );
        $this->assertEquals( [ 1, 3, 5, 6, 7, 8, 12 ], $pages );

        $pages = PageRangeParser::parseSingle( ' 1 , 3 , 5-8', $maxPage );
        $this->assertEquals( [ 1, 3, 5, 6, 7, 8 ], $pages );
    }

    /**
     * Test duplicate rejection in extract mode.
     */
    public function testDuplicateRejectionInSingle(): void {
        $this->expectException( Exception::class );
        // Page 3 is duplicated
        PageRangeParser::parseSingle( '1-3,3,4', 10 );
    }
}
