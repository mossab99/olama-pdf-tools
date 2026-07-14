<?php
declare(strict_types=1);

namespace Olama\PdfTools\Domain;

class BookMapping {
    public ?int $id = null;
    public string $mappingUuid = '';
    public int $projectId = 0;
    public int $unitId = 0;
    public string $unitName = '';
    public string $unitSequence = '';
    public int $lessonId = 0;
    public string $lessonName = '';
    public string $lessonSequence = '';
    public int $globalSequence = 0;
    public string $rowType = BookMappingType::LESSON;
    public ?int $startPage = null;
    public ?int $endPage = null;
    public ?int $printedStartPage = null;
    public ?int $printedEndPage = null;
    public int $pageCount = 0;
    public bool $isExcluded = false;
    public string $exclusionReason = '';
    public bool $includeInOutput = true;
    public string $outputFilename = '';
    public string $validationStatus = 'pending';
    public string $validationMessage = '';
    public string $createdAt = '';
    public string $updatedAt = '';

    public function __construct( array $data = [] ) {
        $map = [ 'id'=>'id','mapping_uuid'=>'mappingUuid','project_id'=>'projectId','unit_id'=>'unitId','unit_name'=>'unitName','unit_sequence'=>'unitSequence','lesson_id'=>'lessonId','lesson_name'=>'lessonName','lesson_sequence'=>'lessonSequence','global_sequence'=>'globalSequence','row_type'=>'rowType','start_page'=>'startPage','end_page'=>'endPage','printed_start_page'=>'printedStartPage','printed_end_page'=>'printedEndPage','page_count'=>'pageCount','exclusion_reason'=>'exclusionReason','output_filename'=>'outputFilename','validation_status'=>'validationStatus','validation_message'=>'validationMessage','created_at'=>'createdAt','updated_at'=>'updatedAt' ];
        $numeric = [ 'id','projectId','unitId','lessonId','globalSequence','startPage','endPage','printedStartPage','printedEndPage','pageCount' ];
        foreach ( $map as $key => $property ) {
            if ( array_key_exists( $key, $data ) && null !== $data[ $key ] ) {
                $this->{$property} = in_array( $property, $numeric, true ) ? (int) $data[ $key ] : $data[ $key ];
            }
        }
        $this->isExcluded = ! empty( $data['is_excluded'] );
        $this->includeInOutput = ! isset( $data['include_in_output'] ) || ! empty( $data['include_in_output'] );
    }

    public function toArray(): array {
        return [ 'mapping_uuid'=>$this->mappingUuid,'project_id'=>$this->projectId,'unit_id'=>$this->unitId,'unit_name'=>$this->unitName,'unit_sequence'=>$this->unitSequence,'lesson_id'=>$this->lessonId,'lesson_name'=>$this->lessonName,'lesson_sequence'=>$this->lessonSequence,'global_sequence'=>$this->globalSequence,'row_type'=>$this->rowType,'start_page'=>$this->startPage,'end_page'=>$this->endPage,'printed_start_page'=>$this->printedStartPage,'printed_end_page'=>$this->printedEndPage,'page_count'=>$this->pageCount,'is_excluded'=>$this->isExcluded?1:0,'exclusion_reason'=>$this->exclusionReason,'include_in_output'=>$this->includeInOutput?1:0,'output_filename'=>$this->outputFilename,'validation_status'=>$this->validationStatus,'validation_message'=>$this->validationMessage,'created_at'=>$this->createdAt,'updated_at'=>$this->updatedAt ];
    }
}
