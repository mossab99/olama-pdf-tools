<?php
declare(strict_types=1);

namespace Olama\PdfTools\Admin;

class Menu {
    /**
     * Register hooks.
     */
    public static function register(): void {
        // Priority 100 ensures we run after the sibling Olama Dashboard registers at 99.
        add_action( 'admin_menu', [ self::class, 'registerAdminMenu' ], 100 );
    }

    /**
     * Add admin menu/submenu page.
     */
    public static function registerAdminMenu(): void {
        global $menu;
        $parentSlug = 'tools.php';

        // Check if Olama Dashboard parent menu page is registered
        if ( is_array( $menu ) ) {
            foreach ( $menu as $item ) {
                if ( isset( $item[2] ) && 'olama-dashboard' === $item[2] ) {
                    $parentSlug = 'olama-dashboard';
                    break;
                }
            }
        }

        $adminPage = new AdminPage();

        add_submenu_page(
            $parentSlug,
            __( 'Olama PDF Tools', 'olama-pdf-tools' ),
            __( 'PDF Tools', 'olama-pdf-tools' ),
            'manage_olama_pdf_tools',
            'olama-pdf-tools',
            [ $adminPage, 'render' ]
        );
    }
}
