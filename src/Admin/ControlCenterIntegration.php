<?php
declare(strict_types=1);

namespace Olama\PdfTools\Admin;

class ControlCenterIntegration {
    /**
     * Register filter hooks.
     */
    public static function register(): void {
        add_filter( 'olama_dashboard_cards', [ self::class, 'registerCard' ] );
    }

    /**
     * Inject the PDF Tools card into the Control Center Hub registry.
     */
    public static function registerCard( array $cards ): array {
        $cards[] = [
            'id'          => 'olama-pdf-tools',
            'label'       => __( 'PDF Tools', 'olama-pdf-tools' ),
            'description' => __( 'Split and extract pages from PDF documents locally on the server.', 'olama-pdf-tools' ),
            'icon'        => 'dashicons-media-document',
            'accent'      => '#e11d48',
            'accent_rgb'  => '225,29,72',
            'active'      => true,
            'capability'  => 'manage_olama_pdf_tools',
            'primary_url' => admin_url( 'admin.php?page=olama-pdf-tools' ),
            'submenus'    => [
                [ 
                    'id'         => 'pdf.books',
                    'label'      => __( 'Split Books', 'olama-pdf-tools' ),
                    'icon'       => 'dashicons-book-alt',
                    'url'        => admin_url( 'admin.php?page=olama-pdf-tools&tab=split-books' ),
                    'capability' => 'manage_olama_pdf_tools',
                    'color'      => '#e11d48'
                ],
                [
                    'id'         => 'pdf.book_projects',
                    'label'      => __( 'Book Projects', 'olama-pdf-tools' ),
                    'icon'       => 'dashicons-portfolio',
                    'url'        => admin_url( 'admin.php?page=olama-pdf-tools&tab=book-projects' ),
                    'capability' => 'manage_olama_pdf_tools',
                    'color'      => '#e11d48'
                ],
                [ 
                    'id'         => 'pdf.split', 
                    'label'      => __( 'Split PDF', 'olama-pdf-tools' ), 
                    'icon'       => 'dashicons-scissors', 
                    'url'        => admin_url( 'admin.php?page=olama-pdf-tools' ), 
                    'capability' => 'manage_olama_pdf_tools', 
                    'color'      => '#e11d48' 
                ],
                [
                    'id'         => 'pdf.watermark_profiles',
                    'label'      => __( 'Watermark Profiles', 'olama-pdf-tools' ),
                    'icon'       => 'dashicons-art',
                    'url'        => admin_url( 'admin.php?page=olama-pdf-tools&tab=watermark-profiles' ),
                    'capability' => 'manage_options',
                    'color'      => '#e11d48'
                ],
                [ 
                    'id'         => 'pdf.settings', 
                    'label'      => __( 'Settings & Diagnostics', 'olama-pdf-tools' ), 
                    'icon'       => 'dashicons-admin-settings', 
                    'url'        => admin_url( 'admin.php?page=olama-pdf-tools&tab=settings' ), 
                    'capability' => 'manage_options', 
                    'color'      => '#e11d48' 
                ],
            ],
        ];

        return $cards;
    }
}
