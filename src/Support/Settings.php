<?php
declare(strict_types=1);

namespace Olama\PdfTools\Support;

class Settings {
    private const OPTION_NAME = 'olama_pdf_tools_settings';

    private static array $defaults = [
        'qpdf_path'                     => '',
        'max_upload_size'               => 100, // MB
        'max_pages'                     => 2000,
        'max_output_files'              => 500,
        'worker_timeout'                => 180, // seconds
        'stale_threshold'               => 10,  // minutes
        'max_retries'                   => 2,
        'temp_file_retention'           => 60,  // minutes
        'history_retention'             => 30,  // days
        'max_active_jobs_per_user'      => 3,
        'delete_immediately_after_zip'  => false,
        'remove_data_on_uninstall'      => false,
        'enable_split_books'            => true,
        'book_draft_source_retention'   => 14,
        'book_completed_source_retention'=> 7,
        'book_output_retention'         => 24,
        'book_filename_template'        => '{number}-{grade}-{subject}-{unit_name}-{lesson_name}',
        'book_organize_by_unit'         => true,
        'book_allow_overlap'            => false,
        'book_allow_duplicates'         => false,
        'book_require_all_lessons'      => true,
        'book_allow_custom_rows'        => true,
        'book_generate_csv'             => true,
        'book_generate_json'            => true,
        'book_default_offset'           => 0,
        'book_max_lessons'              => 500,
        'book_max_custom_rows'          => 100,
        'watermark_enabled'              => true,
        'watermark_allow_none'           => true,
        'watermark_allow_custom'         => true,
        'watermark_default_mode'         => 'overlay',
        'watermark_default_scope'        => 'all_pages',
        'watermark_max_text_length'      => 150,
        'watermark_max_image_size'       => 5,
        'watermark_max_image_width'      => 4000,
        'watermark_max_image_height'     => 4000,
        'watermark_preview_retention'    => 30,
        'watermark_layer_retention'      => 60,
        'watermark_manifest_text'        => true,
        'drive_auto_sync'                => false,
    ];

    /**
     * Get all settings merged with defaults.
     */
    public static function getAll(): array {
        $stored = get_option( self::OPTION_NAME, [] );
        if ( ! is_array( $stored ) ) {
            $stored = [];
        }
        return array_merge( self::$defaults, $stored );
    }

    /**
     * Get a specific setting value.
     */
    public static function get( string $key ) {
        $settings = self::getAll();
        return $settings[$key] ?? null;
    }

    /**
     * Update settings.
     */
    public static function update( array $settings ): bool {
        $current = self::getAll();
        $newSettings = [];

        foreach ( self::$defaults as $key => $defaultVal ) {
            if ( isset( $settings[$key] ) ) {
                if ( is_bool( $defaultVal ) ) {
                    $newSettings[$key] = (bool) $settings[$key];
                } elseif ( is_int( $defaultVal ) ) {
                    $newSettings[$key] = (int) $settings[$key];
                } else {
                    $newSettings[$key] = sanitize_text_field( (string) $settings[$key] );
                }
            } else {
                $newSettings[$key] = $current[$key] ?? $defaultVal;
            }
        }

        $limits = [
            'book_draft_source_retention'=>[1,365], 'book_completed_source_retention'=>[1,365],
            'book_output_retention'=>[1,720], 'book_default_offset'=>[-100000,100000],
            'book_max_lessons'=>[1,2000], 'book_max_custom_rows'=>[0,500],
            'watermark_max_text_length'=>[1,150], 'watermark_max_image_size'=>[1,20],
            'watermark_max_image_width'=>[64,10000], 'watermark_max_image_height'=>[64,10000],
            'watermark_preview_retention'=>[5,1440], 'watermark_layer_retention'=>[5,1440],
        ];
        foreach ( $limits as $key => [$min,$max] ) $newSettings[$key]=max($min,min($max,(int)$newSettings[$key]));
        try {
            $newSettings['book_filename_template'] = \Olama\PdfTools\Domain\FilenameTemplate::validate( (string)$newSettings['book_filename_template'] );
        } catch ( \Throwable $e ) {
            $newSettings['book_filename_template'] = \Olama\PdfTools\Domain\FilenameTemplate::DEFAULT_TEMPLATE;
        }
        $newSettings['watermark_default_mode']=in_array($newSettings['watermark_default_mode'],['overlay','underlay'],true)?$newSettings['watermark_default_mode']:'overlay';
        $newSettings['watermark_default_scope']=in_array($newSettings['watermark_default_scope'],['all_pages','first_page_only'],true)?$newSettings['watermark_default_scope']:'all_pages';
        return update_option( self::OPTION_NAME, $newSettings );
    }

    /**
     * Get actual byte limit for upload size.
     */
    public static function getMaxUploadSizeBytes(): int {
        $mb = (int) self::get( 'max_upload_size' );
        return $mb * 1024 * 1024;
    }

    public static function getEffectiveMaxUploadSizeBytes(): int {
        $configured = self::getMaxUploadSizeBytes();
        $server = function_exists( 'wp_max_upload_size' ) ? (int) wp_max_upload_size() : $configured;
        return max( 0, min( $configured, $server > 0 ? $server : $configured ) );
    }
}
