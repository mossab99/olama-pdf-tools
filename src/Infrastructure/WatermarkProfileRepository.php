<?php
declare(strict_types=1);
namespace Olama\PdfTools\Infrastructure;
final class WatermarkProfileRepository {
 private string $table;public function __construct(){global $wpdb;$this->table=$wpdb->prefix.'olama_pdf_watermark_profiles';}public function table():string{return$this->table;}
 public function active():array{global $wpdb;return$wpdb->get_results("SELECT * FROM {$this->table} WHERE status='active' AND deleted_at IS NULL ORDER BY name",ARRAY_A)?:[];}
 public function all():array{global $wpdb;return$wpdb->get_results("SELECT * FROM {$this->table} WHERE status<>'deleted' AND deleted_at IS NULL ORDER BY updated_at DESC",ARRAY_A)?:[];}
 public function get(string $uuid,bool $includeInactive=false):?array{global $wpdb;$where=$includeInactive?'':' AND status=\'active\' AND deleted_at IS NULL';$row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table} WHERE profile_uuid=%s{$where}",$uuid),ARRAY_A);return$row?:null;}
 public function globalDefault():?array{global $wpdb;$row=$wpdb->get_row("SELECT * FROM {$this->table} WHERE is_global_default=1 AND status='active' AND deleted_at IS NULL LIMIT 1",ARRAY_A);return$row?:null;}
 public function save(array $data):bool{global $wpdb;$uuid=(string)($data['profile_uuid']??'');$conflict=$wpdb->get_var($wpdb->prepare("SELECT profile_uuid FROM {$this->table} WHERE status='active' AND deleted_at IS NULL AND name=%s AND profile_uuid<>%s LIMIT 1",(string)($data['name']??''),$uuid));if($conflict)return false;$exists=$uuid?(bool)$wpdb->get_var($wpdb->prepare("SELECT id FROM {$this->table} WHERE profile_uuid=%s",$uuid)):false;$now=current_time('mysql',true);$data['updated_at']=$now;if(!$exists){if(!$uuid)$data['profile_uuid']=wp_generate_uuid4();$data['created_at']=$now;$data['created_by']=get_current_user_id();return false!==$wpdb->insert($this->table,$data);}$uuid=$data['profile_uuid'];unset($data['profile_uuid'],$data['created_at'],$data['created_by']);return false!==$wpdb->update($this->table,$data,['profile_uuid'=>$uuid]);}
 public function setDefault(string $uuid):bool{global $wpdb;if(!$this->get($uuid))return false;$wpdb->query("UPDATE {$this->table} SET is_global_default=0");return false!==$wpdb->update($this->table,['is_global_default'=>1,'updated_at'=>current_time('mysql',true)],['profile_uuid'=>$uuid]);}
 public function softDelete(string $uuid):bool{global $wpdb;return false!==$wpdb->update($this->table,['status'=>'deleted','is_global_default'=>0,'deleted_at'=>current_time('mysql',true),'updated_at'=>current_time('mysql',true)],['profile_uuid'=>$uuid]);}
}
