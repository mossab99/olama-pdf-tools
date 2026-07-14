<?php
declare(strict_types=1);

namespace Olama\PdfTools\Http;

use WP_REST_Request;
use WP_REST_Response;
use Olama\PdfTools\Academic\OlamaAcademicProvider;
use Olama\PdfTools\Support\ErrorCodes;

final class AcademicOptionsController {
    public function options(WP_REST_Request $request):WP_REST_Response{try{$provider=new OlamaAcademicProvider();$type=(string)$request['type'];$data=match($type){'years'=>$provider->years(),'semesters'=>$provider->semesters((int)$request->get_param('academic_year_id')),'grades'=>$provider->grades(),'subjects'=>$provider->subjects((int)$request->get_param('grade_id')),'curriculum'=>$provider->curriculum((int)$request->get_param('academic_year_id'),(int)$request->get_param('semester_id'),(int)$request->get_param('grade_id'),(int)$request->get_param('subject_id')),default=>throw new \Exception(__('Invalid academic option request.','olama-pdf-tools'),400)};return new WP_REST_Response(['success'=>true,'data'=>$data]);}catch(\Throwable $e){return Router::errorResponse(ErrorCodes::ACADEMIC_CONTEXT_INVALID,$e->getMessage(),Router::statusFromThrowable($e));}}
}
