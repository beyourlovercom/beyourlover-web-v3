<?php
/**
 * Plugin Name: BYL Local UAT Safety
 * Description: Local-only, fail-closed transaction and external WordPress HTTP fence.
 * Reuses Dev Safety's deny patterns; no Canary, credentials, or production feature.
 */
defined('ABSPATH') || exit;
if (!function_exists('wp_get_environment_type')
    || 'staging' !== wp_get_environment_type()
    || 'https://local.beyourlover.com/' !== home_url('/')) {
    return;
}
// No live mail, even if a different filter would otherwise report success.
add_filter('pre_wp_mail', static function ($pre) { return false; }, PHP_INT_MAX, 1);
add_filter('woocommerce_webhook_should_deliver', static function ($allow): bool { return false; }, PHP_INT_MAX, 1);
add_filter('woocommerce_available_payment_gateways', static function (array $gateways): array { return []; }, PHP_INT_MAX);
add_filter('woocommerce_allow_tracking', '__return_false', PHP_INT_MAX);
// This staging site must not call external business systems through WP HTTP.
// No real network request is needed for native Woo cart/rate calculation.
// Deliberately denies even loopback/update/licensing requests during this UAT.
add_filter('pre_http_request', static function ($pre, $args, $url) {
    return new WP_Error('byl_local_uat_http_denied', 'WordPress HTTP requests are disabled during Local UAT.');
}, PHP_INT_MAX, 3);
// Block Store API checkout (including draft-creating GET) and external order/customer REST.
add_filter('rest_pre_dispatch', static function ($result, $server, $request) {
    $route = $request->get_route();
    if (preg_match('#^/wc/(?:v1|v2|v3)/(?:orders|customers)(?:/|$)#', $route)
        || preg_match('#^/wc/store(?:/v1)?/checkout(?:/|$)#', $route)) {
        return new WP_Error('byl_local_uat_rest_denied', 'Order/customer integration and Store API checkout are disabled on Local.', ['status'=>403]);
    }
    return $result;
}, PHP_INT_MAX, 3);
add_action('woocommerce_checkout_process', static function (): void {
    wc_add_notice('Local UAT: order submission is disabled.', 'error');
}, PHP_INT_MAX);
add_action('woocommerce_after_checkout_validation', static function ($data, $errors): void {
    $errors->add('byl_local_uat_order_denied', 'Local UAT: order submission is disabled.');
}, PHP_INT_MAX, 2);
