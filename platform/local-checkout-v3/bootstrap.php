<?php
/** Local-only V3 presentation adapter; Woo remains the native transaction authority. */
declare(strict_types=1);
defined('ABSPATH') || exit;

function byl_local_checkout_v3_site(): bool {
    return function_exists('wp_get_environment_type')
        && 'staging' === wp_get_environment_type()
        && 'local.beyourlover.com' === wp_parse_url(home_url('/'), PHP_URL_HOST)
        && 'shoptimizer-child-theme' === get_stylesheet()
        && 'yes' === get_option('byl_local_checkout_v3_enabled', 'no');
}
function byl_local_checkout_v3_route(): bool {
    return byl_local_checkout_v3_site()
        && !is_admin()
        && !isset($_GET['byl_native_checkout'])
        && function_exists('is_checkout') && is_checkout()
        && function_exists('is_wc_endpoint_url') && !is_wc_endpoint_url()
        && function_exists('WC') && WC();
}
/** The marker selects the same presentation field contract for native Woo AJAX.
 * It grants no access and never replaces Woo nonce/checkout validation. */
function byl_local_checkout_v3_ajax(): bool {
    if (!byl_local_checkout_v3_site() || is_admin()) return false;
    $action = isset($_GET['wc-ajax']) && is_string($_GET['wc-ajax']) ? wp_unslash($_GET['wc-ajax']) : '';
    if (!in_array($action, array('update_order_review','checkout'), true)) return false;
    if ('checkout' === $action) {
        return isset($_POST['byl_local_checkout_v3']) && '1' === $_POST['byl_local_checkout_v3'];
    }
    if (!isset($_POST['post_data']) || !is_string($_POST['post_data'])) return false;
    $fields = array();
    wp_parse_str(wp_unslash($_POST['post_data']), $fields);
    return isset($fields['byl_local_checkout_v3']) && '1' === $fields['byl_local_checkout_v3'];
}
function byl_local_checkout_v3_scope(): bool {
    return byl_local_checkout_v3_route() || byl_local_checkout_v3_ajax();
}
add_action('wp', static function (): void {
    if (!byl_local_checkout_v3_scope()) return;
    require_once __DIR__ . '/inc/checkout.php';
    // Local integration UAT must not commit an actual order or run a gateway.
    // Other Woo validation remains in place. This test fence is not portable to WWW.
    add_action('woocommerce_after_checkout_validation', static function ($data, $errors): void {
        $errors->add('byl_local_uat_no_order', 'Local integration test: order submission is disabled.');
    }, PHP_INT_MAX, 2);
}, 1);

add_filter('template_include', static function (string $template): string {
    return byl_local_checkout_v3_route() ? __DIR__ . '/page-checkout.php' : $template;
}, 99);
add_filter('wc_get_template', static function ($located, $template_name) {
    if (byl_local_checkout_v3_route() && 'checkout/form-checkout.php' === $template_name) {
        return __DIR__ . '/woocommerce/checkout/form-checkout.php';
    }
    return $located;
}, 99, 2);

add_action('wp_enqueue_scripts', static function (): void {
    if (!byl_local_checkout_v3_route()) return;
    $base = get_stylesheet_directory_uri() . '/inc/byl-local-checkout-v3';
    wp_enqueue_style('byl-local-checkout-tokens', $base . '/assets/css/local-tokens.css', [], (string)filemtime(__DIR__ . '/assets/css/local-tokens.css'));
    wp_enqueue_style('byl-local-checkout', $base . '/assets/css/checkout.css', ['byl-local-checkout-tokens'], (string)filemtime(__DIR__ . '/assets/css/checkout.css'));
    wp_enqueue_style('byl-local-checkout-shell', $base . '/assets/css/checkout-shell.css', ['byl-local-checkout'], (string)filemtime(__DIR__ . '/assets/css/checkout-shell.css'));
    // Native Woo coupon, checkout, address and gateway scripts remain authoritative.
    wp_enqueue_script('byl-local-checkout', $base . '/assets/js/checkout.js', ['jquery','wc-checkout'], (string)filemtime(__DIR__ . '/assets/js/checkout.js'), true);
    // No Dev promo API or newsletter API is imported; Local uses native Woo coupon UI.
}, 100);
