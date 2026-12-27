<?php
declare(strict_types=1);

namespace Olama\PdfTools\Http;

use WP_REST_Server;
use WP_REST_Request;
use WP_REST_Response;
use Olama\PdfTools\Support\ErrorCodes;

class Router {
    private const NAMESPACE = 'olama-pdf-tools/v1';

    /**
     * Register all REST API routes and admin-post hooks.
     */
    public static function register(): void {
        // Register REST API routes
        add_action( 'rest_api_init', [ self::class, 'registerRestRoutes' ] );

        // Register secure admin-post handlers for downloads
        $downloadController = new DownloadController();
        add_action( 'admin_post_olama_pdf_download', [ $downloadController, 'handleDownload' ] );
        $bookDownload = new BookDownloadController();
        add_action( 'admin_post_olama_pdf_book_download', [ $bookDownload, 'handle' ] );
        add_action( 'admin_post_olama_pdf_book_preview', [ $bookDownload, 'preview' ] );
        add_action('admin_post_olama_pdf_watermark_preview',[(new WatermarkController()),'servePreview']);
        add_action('admin_post_olama_pdf_drive_callback',[(new GoogleDriveController()),'callback']);
    }

    /**
     * Register REST API routes.
     */
    public static function registerRestRoutes(): void {
        $uploadController = new UploadController();
        $jobController = new JobController();
        $statusController = new StatusController();
        $diagnosticsController = new DiagnosticsController();
        $academicController = new AcademicOptionsController();
        $books = new BookProjectController();
        $watermarks = new WatermarkController();
        $drive = new GoogleDriveController();
        register_rest_route(self::NAMESPACE,'/drive/connection',['methods'=>WP_REST_Server::READABLE,'callback'=>[$drive,'connection'],'permission_callback'=>[self::class,'checkAdminPermission']]);
        register_rest_route(self::NAMESPACE,'/drive/settings',['methods'=>WP_REST_Server::CREATABLE,'callback'=>[$drive,'save'],'permission_callback'=>[self::class,'checkAdminPermission']]);
        register_rest_route(self::NAMESPACE,'/drive/connect',['methods'=>WP_REST_Server::CREATABLE,'callback'=>[$drive,'connect'],'permission_callback'=>[self::class,'checkAdminPermission']]);
        register_rest_route(self::NAMESPACE,'/drive/test',['methods'=>WP_REST_Server::CREATABLE,'callback'=>[$drive,'test'],'permission_callback'=>[self::class,'checkAdminPermission']]);
        register_rest_route(self::NAMESPACE,'/drive/disconnect',['methods'=>WP_REST_Server::CREATABLE,'callback'=>[$drive,'disconnect'],'permission_callback'=>[self::class,'checkAdminPermission']]);
        register_rest_route(self::NAMESPACE,'/drive/history',['methods'=>WP_REST_Server::READABLE,'callback'=>[$drive,'history'],'permission_callback'=>[self::class,'checkUserPermission']]);
        register_rest_route(self::NAMESPACE,'/drive/projects/(?P<uuid>[A-Za-z0-9\-]{36})/sync',['methods'=>WP_REST_Server::CREATABLE,'callback'=>[$drive,'queue'],'permission_callback'=>[self::class,'checkUserPermission']]);
        register_rest_route(self::NAMESPACE,'/drive/projects/(?P<uuid>[A-Za-z0-9\-]{36})/sync',['methods'=>WP_REST_Server::READABLE,'callback'=>[$drive,'projectStatus'],'permission_callback'=>[self::class,'checkUserPermission']]);
        register_rest_route(self::NAMESPACE,'/drive/syncs/(?P<uuid>[A-Za-z0-9\-]{36})',['methods'=>WP_REST_Server::READABLE,'callback'=>[$drive,'status'],'permission_callback'=>[self::class,'checkUserPermission']]);
        register_rest_route(self::NAMESPACE,'/drive/syncs/(?P<uuid>[A-Za-z0-9\-]{36})/retry',['methods'=>WP_REST_Server::CREATABLE,'callback'=>[$drive,'retry'],'permission_callback'=>[self::class,'checkUserPermission']]);
        register_rest_route(self::NAMESPACE,'/watermarks/profiles',['methods'=>WP_REST_Server::READABLE,'callback'=>[$watermarks,'profiles'],'permission_callback'=>[self::class,'checkUserPermission']]);
        register_rest_route(self::NAMESPACE,'/watermarks/profiles',['methods'=>WP_REST_Server::CREATABLE,'callback'=>[$watermarks,'save'],'permission_callback'=>[self::class,'checkAdminPermission']]);
        register_rest_route(self::NAMESPACE,'/watermarks/profiles/(?P<uuid>[A-Za-z0-9\-]{36})',['methods'=>WP_REST_Server::DELETABLE,'callback'=>[$watermarks,'delete'],'permission_callback'=>[self::class,'checkAdminPermission']]);
        register_rest_route(self::NAMESPACE,'/watermarks/profiles/(?P<uuid>[A-Za-z0-9\-]{36})/default',['methods'=>WP_REST_Server::CREATABLE,'callback'=>[$watermarks,'setDefault'],'permission_callback'=>[self::class,'checkAdminPermission']]);
        register_rest_route(self::NAMESPACE,'/watermarks/images',['methods'=>WP_REST_Server::CREATABLE,'callback'=>[$watermarks,'uploadImage'],'permission_callback'=>[self::class,'checkUserPermission']]);
        register_rest_route(self::NAMESPACE,'/watermarks/preview',['methods'=>WP_REST_Server::CREATABLE,'callback'=>[$watermarks,'preview'],'permission_callback'=>[self::class,'checkUserPermission']]);

        register_rest_route( self::NAMESPACE, '/books/dependency', [ 'methods'=>WP_REST_Server::READABLE, 'callback'=>[$books,'dependency'], 'permission_callback'=>[self::class,'checkUserPermission'] ] );
        register_rest_route( self::NAMESPACE, '/academic/(?P<type>years|semesters|grades|subjects|curriculum)', [ 'methods'=>WP_REST_Server::READABLE, 'callback'=>[$academicController,'options'], 'permission_callback'=>[self::class,'checkUserPermission'] ] );
        register_rest_route( self::NAMESPACE, '/books/upload', [ 'methods'=>WP_REST_Server::CREATABLE, 'callback'=>[$books,'upload'], 'permission_callback'=>[self::class,'checkUserPermission'] ] );
        register_rest_route( self::NAMESPACE, '/books/projects', [ 'methods'=>WP_REST_Server::READABLE, 'callback'=>[$books,'list'], 'permission_callback'=>[self::class,'checkUserPermission'] ] );
        register_rest_route( self::NAMESPACE, '/books/projects/(?P<uuid>[A-Za-z0-9\-]{36})', [
            [ 'methods'=>WP_REST_Server::READABLE, 'callback'=>[$books,'get'], 'permission_callback'=>[self::class,'checkUserPermission'] ],
            [ 'methods'=>WP_REST_Server::EDITABLE, 'callback'=>[$books,'save'], 'permission_callback'=>[self::class,'checkUserPermission'] ],
            [ 'methods'=>WP_REST_Server::DELETABLE, 'callback'=>[$books,'delete'], 'permission_callback'=>[self::class,'checkUserPermission'] ],
        ] );
        foreach ( [ 'queue'=>'queue', 'duplicate'=>'duplicate', 'archive'=>'archive', 'delete-outputs'=>'deleteOutputs' ] as $path=>$method ) register_rest_route( self::NAMESPACE, "/books/projects/(?P<uuid>[A-Za-z0-9\-]{36})/{$path}", [ 'methods'=>WP_REST_Server::CREATABLE, 'callback'=>[$books,$method], 'permission_callback'=>[self::class,'checkUserPermission'] ] );
        register_rest_route( self::NAMESPACE, '/books/projects/(?P<uuid>[A-Za-z0-9\-]{36})/source', [ 'methods'=>WP_REST_Server::CREATABLE, 'callback'=>[$books,'replaceSource'], 'permission_callback'=>[self::class,'checkUserPermission'] ] );

        // 1. Upload route
        register_rest_route( self::NAMESPACE, '/upload', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [ $uploadController, 'upload' ],
            'permission_callback' => [ self::class, 'checkUserPermission' ],
        ] );

        // 2. Jobs routes (Create, List)
        register_rest_route( self::NAMESPACE, '/jobs', [
            [
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => [ $jobController, 'create' ],
                'permission_callback' => [ self::class, 'checkUserPermission' ],
            ],
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [ $jobController, 'listJobs' ],
                'permission_callback' => [ self::class, 'checkUserPermission' ],
            ]
        ] );

        // 3. Job routes by UUID (Polling details, Cancel, Retry, Delete files)
        register_rest_route( self::NAMESPACE, '/jobs/(?P<uuid>[A-Za-z0-9\-]{36})', [
            [
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => [ $statusController, 'getJobDetails' ],
                'permission_callback' => [ self::class, 'checkUserPermission' ],
            ]
        ] );

        register_rest_route( self::NAMESPACE, '/jobs/(?P<uuid>[A-Za-z0-9\-]{36})/retry', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [ $jobController, 'retry' ],
            'permission_callback' => [ self::class, 'checkUserPermission' ],
        ] );

        register_rest_route( self::NAMESPACE, '/jobs/(?P<uuid>[A-Za-z0-9\-]{36})/cancel', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [ $jobController, 'cancel' ],
            'permission_callback' => [ self::class, 'checkUserPermission' ],
        ] );

        register_rest_route( self::NAMESPACE, '/jobs/(?P<uuid>[A-Za-z0-9\-]{36})/files', [
            'methods'             => WP_REST_Server::DELETABLE,
            'callback'            => [ $jobController, 'deleteFiles' ],
            'permission_callback' => [ self::class, 'checkUserPermission' ],
        ] );

        // 4. Admin Diagnostics & Settings routes
        register_rest_route( self::NAMESPACE, '/settings', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [ $diagnosticsController, 'saveSettings' ],
            'permission_callback' => [ self::class, 'checkAdminPermission' ],
        ] );

        register_rest_route( self::NAMESPACE, '/diagnostics/self-test', [
            'methods'             => WP_REST_Server::CREATABLE,
            'callback'            => [ $diagnosticsController, 'runSelfTest' ],
            'permission_callback' => [ self::class, 'checkAdminPermission' ],
        ] );
    }

    /**
     * Standard capability check for PDF Tools usage.
     */
    public static function checkUserPermission( WP_REST_Request $request ): bool {
        if (!current_user_can('manage_olama_pdf_tools')) return false;
        if (!class_exists('Olama_Users_Navigation')) return true;
        if (!current_user_can('olama_page_pdf_tools')) return false;
        $tabs = \Olama_Users_Navigation::allowed_tabs('olama-pdf-tools');
        $route = substr($request->get_route(), strlen('/' . self::NAMESPACE));
        if ($route === '/upload') return isset($tabs['split']);
        if ($route === '/books/upload') return isset($tabs['split-books']);
        if ($route === '/books/projects') return isset($tabs['book-projects']);
        if ($route === '/jobs' && $request->get_method() === 'GET') return isset($tabs['jobs']);
        if (strpos($route, '/books/') === 0 || strpos($route, '/academic/') === 0 || strpos($route, '/drive/') === 0) {
            return isset($tabs['split-books']) || isset($tabs['book-projects']);
        }
        return isset($tabs['split']) || isset($tabs['split-books']) || isset($tabs['jobs']) || isset($tabs['book-projects']);
    }

    /**
     * Administrator only check for settings and diagnostics.
     */
    public static function checkAdminPermission( WP_REST_Request $request ): bool {
        return current_user_can( 'manage_options' );
    }

    /**
     * Format errors into stable rest api error responses.
     */
    public static function errorResponse( string $code, string $message, int $statusCode = 400 ): WP_REST_Response {
        return new WP_REST_Response( [
            'success'       => false,
            'error_code'    => $code,
            'error_message' => $message,
        ], $statusCode );
    }

    public static function statusFromThrowable( \Throwable $e, int $default = 400 ): int {
        $status = (int) $e->getCode();
        return in_array( $status, [ 400, 401, 403, 404, 409, 410, 413, 422, 500, 503 ], true ) ? $status : $default;
    }
}
