<?php
declare(strict_types=1);
namespace Olama\PdfTools\Domain;
final class PageGeometry { public function __construct(public float $width,public float $height,public int $rotation=0,public string $box='MediaBox'){} public function key():string{return implode(':',[$this->width,$this->height,$this->rotation,$this->box]);} }
