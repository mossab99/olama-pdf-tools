<?php
declare(strict_types=1);

namespace Olama\PdfTools\Domain;

use InvalidArgumentException;

final class PrintedPageOffset {
    public function __construct( private int $offset ) {
        if ( abs( $offset ) > 100000 ) throw new InvalidArgumentException( 'Printed-page offset is outside the safe range.' );
    }
    public function toPdf( int $printedPage ): int { return $printedPage + $this->offset; }
    public function toPrinted( int $pdfPage ): int { return $pdfPage - $this->offset; }
    public function value(): int { return $this->offset; }
    public function assertPdfBounds( int $printedPage, int $pageCount ): int {
        $pdf = $this->toPdf( $printedPage );
        if ( $pdf < 1 || $pdf > $pageCount ) throw new InvalidArgumentException( 'Translated PDF page is outside the source document.' );
        return $pdf;
    }
}
