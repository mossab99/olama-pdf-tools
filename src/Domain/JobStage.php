<?php
declare(strict_types=1);

namespace Olama\PdfTools\Domain;

class JobStage {
    public const NONE               = 'none';
    public const LOCK_ACQUIRED      = 'lock_acquired';
    public const QPDF_EXECUTING     = 'qpdf_executing';
    public const OUTPUTS_VERIFYING  = 'outputs_verifying';
    public const ZIP_PACKAGING      = 'zip_packaging';
    public const COMPLETING         = 'completing';
    public const COMPLETED          = 'completed';
    public const VALIDATING_PROJECT = 'validating_project';
    public const PREPARING_OUTPUTS  = 'preparing_outputs';
    public const SPLITTING_LESSONS  = 'splitting_lessons';
    public const VALIDATING_OUTPUTS = 'validating_outputs';
    public const CREATING_MANIFEST  = 'creating_manifest';
    public const PUBLISHING         = 'publishing';
    public const VALIDATING_SPLIT_OUTPUTS = 'validating_split_outputs';
    public const GENERATING_WATERMARK_LAYERS = 'generating_watermark_layers';
    public const APPLYING_WATERMARKS = 'applying_watermarks';
    public const VALIDATING_WATERMARKED_OUTPUTS = 'validating_watermarked_outputs';
}
