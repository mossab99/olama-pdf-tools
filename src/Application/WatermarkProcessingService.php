<?php
declare(strict_types=1);
namespace Olama\PdfTools\Application;
use Exception;
use Olama\PdfTools\Infrastructure\Qpdf\PageGeometryInspector;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfCommandBuilder;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfRunner;
use Olama\PdfTools\Infrastructure\Qpdf\QpdfCapabilities;
use Olama\PdfTools\Infrastructure\WatermarkImageStorage;
use Olama\PdfTools\Infrastructure\WatermarkRenderer;
final class WatermarkProcessingService {
    public function apply(string $raw,string $destination,array $snapshot,string $jobUuid,string $layerDirectory):array{
        if(empty($snapshot['enabled'])){if(!@copy($raw,$destination))throw new Exception('watermark_application_failed');return['applied'=>false,'geometries'=>0];}
        $mode=(string)($snapshot['application_mode']??'overlay');$caps=QpdfCapabilities::get();if(empty($caps[$mode]))throw new Exception('qpdf_'.$mode.'_unsupported');
        $geometries=(new PageGeometryInspector())->inspect($raw);if('first_page_only'===$snapshot['page_scope'])$layerGeometries=[$geometries[0]];else$layerGeometries=$geometries;
        $image='';if(in_array($snapshot['watermark_type'],['image','text_and_image'],true))$image=(new WatermarkImageStorage())->resolveJobReference((string)$snapshot['image_private_reference'],(string)$snapshot['image_hash'],$jobUuid);
        $layer=$layerDirectory.DIRECTORY_SEPARATOR.'layer-'.hash('sha256',$snapshot['snapshot_hash'].implode('|',array_map(fn($g)=>$g->key(),$layerGeometries))).'.pdf';if(!is_file($layer)){(new WatermarkRenderer())->render($snapshot,$layerGeometries,$image,$layer);$this->validate($layer,count($layerGeometries));}
        $builder=new QpdfCommandBuilder();$cmd='overlay'===$snapshot['application_mode']?$builder->overlay($raw,$layer,$destination,'first_page_only'===$snapshot['page_scope']):$builder->underlay($raw,$layer,$destination,'first_page_only'===$snapshot['page_scope']);$result=QpdfRunner::run($cmd,null,180);if(!$result->isSuccess())throw new Exception('watermark_application_failed');$this->validate($destination,count($geometries));if(hash_equals(hash_file('sha256',$raw),hash_file('sha256',$destination)))throw new Exception('watermark_output_invalid');$after=(new PageGeometryInspector())->inspect($destination);if(count($after)!==count($geometries))throw new Exception('watermark_output_invalid');foreach($geometries as $i=>$before)if(abs($before->width-$after[$i]->width)>.01||abs($before->height-$after[$i]->height)>.01)throw new Exception('watermark_output_invalid');return['applied'=>true,'geometries'=>count(array_unique(array_map(fn($g)=>$g->key(),$geometries)))];
    }
    private function validate(string $pdf,int $pages):void{$builder=new QpdfCommandBuilder();$check=QpdfRunner::run($builder->check($pdf));if(!$check->isSuccess())throw new Exception('watermark_output_invalid');$show=QpdfRunner::run($builder->showPages($pdf));preg_match_all('/^page\s+\d+:/mi',$show->stdout,$m);if(!$show->isSuccess()||count($m[0])!==$pages)throw new Exception('watermark_output_invalid');}
}
