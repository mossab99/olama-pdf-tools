<?php
declare(strict_types=1);

namespace Olama\PdfTools\Infrastructure;

use Olama\PdfTools\Domain\BookProject;

class BookProjectRepository {
    private string $table;
    public function __construct() { global $wpdb; $this->table = $wpdb->prefix . 'olama_pdf_book_projects'; }
    public function table(): string { return $this->table; }

    public function getByUuid( string $uuid ): ?BookProject {
        global $wpdb; $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table} WHERE project_uuid=%s",$uuid),ARRAY_A);
        return $row ? new BookProject($row) : null;
    }
    public function getById( int $id ): ?BookProject {
        global $wpdb; $row=$wpdb->get_row($wpdb->prepare("SELECT * FROM {$this->table} WHERE id=%d",$id),ARRAY_A);
        return $row ? new BookProject($row) : null;
    }
    public function insert( BookProject $project ): bool {
        global $wpdb; $now=current_time('mysql',true); $project->createdAt=$now; $project->updatedAt=$now;
        $data=$this->clean($project->toArray());
        $ok=$wpdb->insert($this->table,$data);
        if($ok){$project->id=(int)$wpdb->insert_id;return true;} return false;
    }
    public function update( BookProject $project, ?int $expectedVersion = null, bool $incrementVersion = false ): bool {
        global $wpdb; if(!$project->id)return false;
        $now=current_time('mysql',true); $where='id=%d'; $params=[];
        if(null!==$expectedVersion){$where.=' AND version=%d';}
        if($incrementVersion)$project->version++;
        $project->updatedAt=$now; $data=$this->clean($project->toArray());
        $sets=[]; foreach($data as $key=>$value){ if(null===$value)$sets[]="{$key}=NULL"; else {$sets[]="{$key}=%s";$params[]=(string)$value;} }
        $params[]=$project->id; if(null!==$expectedVersion)$params[]=$expectedVersion;
        $sql="UPDATE {$this->table} SET ".implode(',',$sets)." WHERE {$where}";
        return 1===$wpdb->query($wpdb->prepare($sql,...$params));
    }
    public function updateStatus( BookProject $project, string $from, string $to, array $extra=[] ): bool {
        global $wpdb; $data=array_merge(['status'=>$to,'updated_at'=>current_time('mysql',true)],$extra);
        $ok=$wpdb->update($this->table,$data,['id'=>$project->id,'status'=>$from]);
        if(1===$ok){$project->status=$to;foreach($extra as $key=>$v){$prop=$this->snakeToCamel($key);if(property_exists($project,$prop))$project->{$prop}=$v;}return true;}return false;
    }
    public function list( array $filters, int $limit, int $offset ): array {
        global $wpdb; [$where,$params]=$this->where($filters);$params[]=$limit;$params[]=$offset;
        $rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->table} {$where} ORDER BY updated_at DESC LIMIT %d OFFSET %d",...$params),ARRAY_A);
        return array_map(fn($r)=>new BookProject($r),$rows?:[]);
    }
    public function count( array $filters ): int { global $wpdb;[$where,$params]=$this->where($filters);$sql="SELECT COUNT(*) FROM {$this->table} {$where}";return (int)$wpdb->get_var($params?$wpdb->prepare($sql,...$params):$sql); }
    public function findSourceExpired(): array {
        global $wpdb;$rows=$wpdb->get_results($wpdb->prepare("SELECT * FROM {$this->table} WHERE source_available=1 AND source_expires_at IS NOT NULL AND source_expires_at<=%s AND status NOT IN ('queued','processing','deleted')",current_time('mysql',true)),ARRAY_A);
        return array_map(fn($r)=>new BookProject($r),$rows?:[]);
    }
    private function where(array $f):array{global $wpdb;$c=["status!='deleted'"];$p=[];if(isset($f['user_id'])){$c[]='user_id=%d';$p[]=(int)$f['user_id'];}foreach(['status','academic_year_id','semester_id','grade_id','subject_id'] as $k)if(!empty($f[$k])){$c[]="{$k}=".(str_ends_with($k,'_id')?'%d':'%s');$p[]=$f[$k];}if(!empty($f['search'])){$c[]='(title LIKE %s OR source_filename LIKE %s)';$like='%'.$wpdb->esc_like($f['search']).'%';$p[]=$like;$p[]=$like;}return['WHERE '.implode(' AND ',$c),$p];}
    private function clean(array $data):array{unset($data['id']);return $data;}
    private function snakeToCamel(string $v):string{return lcfirst(str_replace(' ','',ucwords(str_replace('_',' ',$v))));}
}
