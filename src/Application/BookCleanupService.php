<?php
declare(strict_types=1);

namespace Olama\PdfTools\Application;

use Olama\PdfTools\Domain\BookProjectStatus;
use Olama\PdfTools\Infrastructure\BookProjectRepository;
use Olama\PdfTools\Infrastructure\BookStorage;

final class BookCleanupService {
    public function cleanupExpiredSources():int{$repo=new BookProjectRepository();$storage=new BookStorage();$count=0;foreach($repo->findSourceExpired() as $project){if(BookProjectStatus::isActive($project->status))continue;$storage->deleteSource($project->projectUuid);$project->sourceAvailable=false;$project->sourceExpiresAt=null;if($repo->update($project))$count++;}return $count;}
    public function cleanupPreviews():int{$storage=new BookStorage();$root=$storage->root();if(!is_dir($root))return 0;$count=0;foreach(glob($root.DIRECTORY_SEPARATOR.'*'.DIRECTORY_SEPARATOR.'preview'.DIRECTORY_SEPARATOR.'*.pdf')?:[] as $file){if(is_file($file)&&filemtime($file)<time()-HOUR_IN_SECONDS&&@unlink($file))$count++;}return $count;}
}
