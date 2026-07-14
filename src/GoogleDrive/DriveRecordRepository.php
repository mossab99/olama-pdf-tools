<?php
declare(strict_types=1);
namespace Olama\PdfTools\GoogleDrive;
final class DriveRecordRepository {
    private string $table;public function __construct(){global$wpdb;$this->table=$wpdb->prefix.'olama_pdf_drive_files';}
    public function find(string $projectUuid,string $identity):?array{global$wpdb;$r=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table} WHERE project_uuid=%s AND identity_key=%s",$projectUuid,$identity),ARRAY_A);return is_array($r)?$r:null;}
    public function save(string $projectUuid,string $jobUuid,string $identity,string $type,string $driveId,string $parentId,string $name,string $hash='',int $size=0):void{global$wpdb;$now=current_time('mysql',true);$existing=$this->find($projectUuid,$identity);$data=['project_uuid'=>$projectUuid,'job_uuid'=>$jobUuid,'identity_key'=>$identity,'record_type'=>$type,'drive_id'=>$driveId,'parent_drive_id'=>$parentId,'drive_name'=>$name,'local_hash'=>$hash,'local_size'=>$size,'verified_at'=>$now,'updated_at'=>$now];if($existing)$wpdb->update($this->table,$data,['id'=>(int)$existing['id']]);else{$data['record_uuid']=wp_generate_uuid4();$data['created_at']=$now;$wpdb->insert($this->table,$data);}}
    public function forSync(string $syncUuid):array{global$wpdb;return$wpdb->get_results($wpdb->prepare("SELECT f.* FROM {$this->table} f INNER JOIN {$wpdb->prefix}olama_pdf_drive_syncs s ON s.project_uuid=f.project_uuid WHERE s.sync_uuid=%s ORDER BY f.record_type,f.drive_name",$syncUuid),ARRAY_A)?:[];}
}
