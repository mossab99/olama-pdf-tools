<?php
declare(strict_types=1);

namespace Olama\PdfTools\Domain;

final class BookMappingValidator {
    public function validate( array $rows, int $pageCount, bool $allowOverlap = false, bool $allowDuplicates = false, bool $requireLessons = true ): array {
        $errors = []; $warnings = []; $included = [];
        foreach ( $rows as $index => $raw ) {
            $row = $raw instanceof BookMapping ? $raw : new BookMapping( $raw );
            $label = $row->lessonName ?: 'Row ' . ( $index + 1 );
            if ( ! in_array( $row->rowType, BookMappingType::all(), true ) ) $errors[] = [ 'code'=>'mapping_invalid','row'=>$index,'message'=>"{$label}: invalid row type." ];
            if ( BookMappingType::LESSON === $row->rowType && $row->lessonId < 1 ) $errors[] = [ 'code'=>'lesson_not_found','row'=>$index,'message'=>"{$label}: academic lesson is missing." ];
            if ( $row->isExcluded || ! $row->includeInOutput ) continue;
            if ( null === $row->startPage || null === $row->endPage ) {
                if ( $requireLessons || BookMappingType::LESSON !== $row->rowType ) $errors[] = [ 'code'=>'mapping_incomplete','row'=>$index,'message'=>"{$label}: start and end pages are required." ];
                continue;
            }
            if ( $row->startPage < 1 || $row->endPage < 1 || $row->startPage > $row->endPage ) $errors[] = [ 'code'=>'mapping_invalid','row'=>$index,'message'=>"{$label}: page range is invalid." ];
            elseif ( $row->endPage > $pageCount ) $errors[] = [ 'code'=>'mapping_out_of_bounds','row'=>$index,'message'=>"{$label}: page range exceeds {$pageCount}." ];
            else $included[] = [ 'row'=>$row, 'index'=>$index ];
        }
        usort( $included, fn( $a, $b ) => $a['row']->startPage <=> $b['row']->startPage ?: $a['row']->endPage <=> $b['row']->endPage );
        $seen = []; $previous = null;
        foreach ( $included as $item ) {
            $row = $item['row']; $key = $row->startPage . '-' . $row->endPage;
            if ( isset( $seen[$key] ) && ! $allowDuplicates ) $errors[] = [ 'code'=>'mapping_duplicate','row'=>$item['index'],'message'=>"Duplicate range {$key}." ];
            $seen[$key] = true;
            if ( $previous ) {
                if ( $row->startPage <= $previous['row']->endPage ) {
                    $entry = [ 'code'=>'mapping_overlap','row'=>$item['index'],'message'=>"Ranges overlap at PDF page {$row->startPage}." ];
                    $allowOverlap ? $warnings[] = $entry : $errors[] = $entry;
                } elseif ( $row->startPage > $previous['row']->endPage + 1 ) {
                    $warnings[] = [ 'code'=>'mapping_gap','row'=>$item['index'],'message'=>'Pages ' . ( $previous['row']->endPage + 1 ) . '–' . ( $row->startPage - 1 ) . ' are not assigned.' ];
                }
            }
            if ( ! $previous || $row->endPage > $previous['row']->endPage ) $previous = $item;
        }
        $academic = array_values( array_filter( $included, fn( $item ) => BookMappingType::LESSON === $item['row']->rowType ) );
        for ( $i = 1; $i < count( $academic ); $i++ ) if ( $academic[$i]['row']->globalSequence < $academic[$i-1]['row']->globalSequence ) $warnings[] = [ 'code'=>'mapping_sequence','row'=>$academic[$i]['index'],'message'=>'Page ranges are out of academic lesson sequence.' ];
        if ( $included ) {
            if ( $included[0]['row']->startPage > 1 ) $warnings[] = [ 'code'=>'boundary_before','row'=>null,'message'=>'Pages 1–' . ( $included[0]['row']->startPage - 1 ) . ' precede the first mapped row.' ];
            $last = array_reduce( $included, fn( $carry, $item ) => ! $carry || $item['row']->endPage > $carry->endPage ? $item['row'] : $carry );
            if ( $last->endPage < $pageCount ) $warnings[] = [ 'code'=>'boundary_after','row'=>null,'message'=>'Pages ' . ( $last->endPage + 1 ) . "–{$pageCount} follow the last mapped row." ];
        }
        return [ 'valid'=>empty($errors), 'errors'=>$errors, 'warnings'=>$warnings, 'included_count'=>count($included) ];
    }
}
