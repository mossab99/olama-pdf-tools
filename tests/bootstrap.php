<?php
/**
 * PHPUnit test bootstrap
 */

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

// Stub standard WordPress translation functions if they don't exist
if ( ! function_exists( '__' ) ) {
    function __( $text, $domain = 'default' ) {
        return $text;
    }
}
if ( ! function_exists( 'esc_html__' ) ) {
    function esc_html__( $text, $domain = 'default' ) {
        return $text;
    }
}
if ( ! function_exists( 'sprintf' ) ) {
    // PHP native function, no need to stub
}
if ( ! function_exists( 'current_time' ) ) {
    function current_time( $type, $gmt = 0 ) {
        return gmdate( 'Y-m-d H:i:s' );
    }
}
if ( ! function_exists( 'wp_mkdir_p' ) ) {
    function wp_mkdir_p( $target ) {
        if ( is_dir( $target ) ) {
            return true;
        }
        return mkdir( $target, 0777, true );
    }
}
if(!function_exists('sanitize_text_field')){function sanitize_text_field($v){return trim(strip_tags((string)$v));}}
if(!function_exists('wp_json_encode')){function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}}
if(!defined('AUTH_KEY'))define('AUTH_KEY','unit-auth-key');if(!defined('SECURE_AUTH_KEY'))define('SECURE_AUTH_KEY','unit-secure-key');if(!defined('LOGGED_IN_SALT'))define('LOGGED_IN_SALT','unit-login-salt');if(!defined('MINUTE_IN_SECONDS'))define('MINUTE_IN_SECONDS',60);
$GLOBALS['olama_test_transients']=[];
if(!function_exists('set_transient')){function set_transient($k,$v,$ttl){$GLOBALS['olama_test_transients'][$k]=$v;return true;}}
if(!function_exists('get_transient')){function get_transient($k){return $GLOBALS['olama_test_transients'][$k]??false;}}
if(!function_exists('delete_transient')){function delete_transient($k){unset($GLOBALS['olama_test_transients'][$k]);return true;}}
if(!function_exists('wp_get_session_token')){function wp_get_session_token(){return 'unit-session';}}
