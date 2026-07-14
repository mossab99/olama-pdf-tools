<?php
/**
 * Plugin Name: Olama PDF Tools
 * Plugin URI:  https://olama.edu.jo/
 * Description: Securely split, watermark, package, and optionally publish PDF book outputs to personal Google Drive.
 * Version:     2.2.1
 * Author:      Olama
 * Text Domain: olama-pdf-tools
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 8.1
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'OLAMA_PDF_TOOLS_VERSION',  '2.2.1' );
define( 'OLAMA_PDF_TOOLS_FILE',     __FILE__ );
define( 'OLAMA_PDF_TOOLS_PATH',     plugin_dir_path( __FILE__ ) );
define( 'OLAMA_PDF_TOOLS_URL',      plugin_dir_url( __FILE__ ) );
define( 'OLAMA_PDF_TOOLS_BASENAME', plugin_basename( __FILE__ ) );

// ── Custom PSR-4 Autoloader ──────────────────────────────────────────
spl_autoload_register( function ( $class ) {
    $prefix = 'Olama\\PdfTools\\';
    $base_dir = OLAMA_PDF_TOOLS_PATH . 'src/';
    $len = strlen( $prefix );

    if ( strncmp( $prefix, $class, $len ) !== 0 ) {
        return;
    }

    $relative_class = substr( $class, $len );
    $file = $base_dir . str_replace( '\\', '/', $relative_class ) . '.php';

    if ( file_exists( $file ) ) {
        require_once $file;
    }
} );

// ── Bootstrap Action Scheduler ──────────────────────────────────────────
if ( file_exists( OLAMA_PDF_TOOLS_PATH . 'vendor/autoload.php' ) ) {
    require_once OLAMA_PDF_TOOLS_PATH . 'vendor/autoload.php';
}
\Olama\PdfTools\Infrastructure\Queue\ActionSchedulerBootstrap::init();

add_action( 'plugins_loaded', function() {
    // Boot main plugin coordinator
    \Olama\PdfTools\Plugin::getInstance()->init();
}, 5 );

// ── Activation and Deactivation Hooks ─────────────────────────────────
register_activation_hook( __FILE__, function() {
    \Olama\PdfTools\Activation::activate();
} );

register_deactivation_hook( __FILE__, function() {
    \Olama\PdfTools\Deactivation::deactivate();
} );
