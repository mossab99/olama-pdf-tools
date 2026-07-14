<?php
declare(strict_types=1);

namespace Olama\PdfTools\Infrastructure;

use Olama\PdfTools\Domain\BookMapping;

class BookMappingRepository {
    private string $table;
    public function __construct(){global $wpdb;$this->table=$wpdb->prefix.'olama_pdf_book_mappings';}
    public function table():string{return $this->table;}
    public function forProject(int $projectId):array{global $wpdb;$rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->table} WHERE project_id=%d ORDER BY global_sequence ASC,id ASC",$projectId),ARRAY_A);return array_map(fn($r)=>new BookMapping($r),$rows?:[]);}
    public function replaceProjectMappings(int $projectId,array $mappings,bool $manageTransaction=true):bool{
        global $wpdb;if($manageTransaction)$wpdb->query('START TRANSACTION');
        if(false===$wpdb->delete($this->table,['project_id'=>$projectId])){if($manageTransaction)$wpdb->query('ROLLBACK');return false;}
        $now=current_time('mysql',true);
        foreach($mappings as $mapping){if(!$mapping instanceof BookMapping)$mapping=new BookMapping($mapping);$mapping->projectId=$projectId;$mapping->createdAt=$now;$mapping->updatedAt=$now;$data=$mapping->toArray();foreach($data as $k=>$v)if(null===$v)unset($data[$k]);if(!$wpdb->insert($this->table,$data)){if($manageTransaction)$wpdb->query('ROLLBACK');return false;}$mapping->id=(int)$wpdb->insert_id;}
        if($manageTransaction)$wpdb->query('COMMIT');return true;
    }
    public function deleteForProject(int $projectId):bool{global $wpdb;return false!==$wpdb->delete($this->table,['project_id'=>$projectId]);}
}
