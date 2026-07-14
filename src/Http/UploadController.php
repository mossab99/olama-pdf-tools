<?php
declare(strict_types=1);

namespace Olama\PdfTools\Http;

use WP_REST_Request;
use WP_REST_Response;
use Exception;
use Olama\PdfTools\Application\UploadService;
use Olama\PdfTools\Support\ErrorCodes;

class UploadController {
    private UploadService $uploadService;

    public function __construct( ?UploadService $uploadService = null ) {
        $this->uploadService = $uploadService ?: new UploadService();
    }

    /**
     * Handle PDF uploads.
     */
    public function upload( WP_REST_Request $request ): WP_REST_Response {
        try {
            $files = $request->get_file_params();
            $file = $files['file'] ?? null;

            if ( ! $file || empty( $file['tmp_name'] ) ) {
                return Router::errorResponse(
                    ErrorCodes::INVALID_PDF,
                    __( 'No file was uploaded.', 'olama-pdf-tools' ),
                    400
                );
            }

            $userId = get_current_user_id();

            $result = $this->uploadService->processUpload( $file, $userId );

            return new WP_REST_Response( [
                'success' => true,
                'data'    => $result,
            ], 200 );

        } catch ( \Throwable $e ) {
            // Map common upload/validation errors to error codes
            $code = ErrorCodes::INVALID_PDF;
            $msg = $e->getMessage();
            $status = Router::statusFromThrowable( $e );

            if ( stripos( $msg, 'limit' ) !== false || stripos( $msg, 'concurrent' ) !== false ) {
                $code = ErrorCodes::ACTIVE_JOB_LIMIT_EXCEEDED;
            } elseif ( stripos( $msg, 'exceeds' ) !== false || stripos( $msg, 'size' ) !== false ) {
                $code = ErrorCodes::UPLOAD_TOO_LARGE;
            } elseif ( stripos( $msg, 'pages' ) !== false ) {
                $code = ErrorCodes::PAGE_LIMIT_EXCEEDED;
            }

            return Router::errorResponse( $code, $msg, $status );
        }
    }
}
