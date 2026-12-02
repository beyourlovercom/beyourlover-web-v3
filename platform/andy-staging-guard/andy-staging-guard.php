<?php
/**
 * Plugin Name: Andy Staging Guard
 * Description: Fail-closed staging isolation for local.beyourlover.com only.
 * Version: 1.0.0-rc2
 */
defined('ABSPATH') || exit;
final class Andy_Staging_Guard {
    const URL = 'https://local.beyourlover.com';
    const VERSION = '1.0.0-rc2';
    const TEST_ORDER_META = '_andy_staging_created_test_order';
    const ALLOWED = [
        'woocommerce/woocommerce.php',
        'advanced-custom-fields-pro/acf.php',
        'commercegurus-commercekit/commercegurus-commercekit.php',
        'woocommerce-checkout-field-editor-pro/woocommerce-checkout-field-editor-pro.php',
        'wt-smart-coupon-pro/wt-smart-coupon-pro.php',
        'permalink-manager-pro/permalink-manager.php'
    ];
    public static function target() {
        $root = realpath(ABSPATH);
        return is_string($root) && basename($root) === 'public_html'
            && basename(dirname($root)) === 'local.beyourlover.com';
    }
    public static function configured() {
        return defined('WP_HOME') && WP_HOME === self::URL
            && defined('WP_SITEURL') && WP_SITEURL === self::URL
            && defined('WP_ENVIRONMENT_TYPE') && WP_ENVIRONMENT_TYPE === 'staging'
            && defined('DISABLE_WP_CRON') && DISABLE_WP_CRON
            && defined('WP_HTTP_BLOCK_EXTERNAL') && WP_HTTP_BLOCK_EXTERNAL
            && defined('WP_CACHE') && !WP_CACHE;
    }
    public static function released() {
        return defined('ANDY_STAGING_GUARD_RELEASED') && ANDY_STAGING_GUARD_RELEASED === true
            && defined('ANDY_STAGING_EGRESS_VERIFIED') && ANDY_STAGING_EGRESS_VERIFIED === true
            && defined('ANDY_STAGING_ACCESS_VERIFIED') && ANDY_STAGING_ACCESS_VERIFIED === true;
    }
    public static function mark_new_order($order) {
        if (self::target() && self::configured() && self::released()
            && $order instanceof WC_Order && !$order->get_id()) {
            $order->update_meta_data(self::TEST_ORDER_META, self::URL);
        }
    }
    public static function is_test_order($order) {
        return $order instanceof WC_Order
            && $order->get_meta(self::TEST_ORDER_META, true) === self::URL
            && $order->get_payment_method() === 'andy_staging_test';
    }
    public static function log($event) {
        static $seen = [];
        if (isset($seen[$event])) return;
        $seen[$event] = true;
        error_log('[andy-staging-guard] ' . gmdate('c') . ' ' . $event);
    }
    public static function plugins($plugins) {
        return array_values(array_intersect((array) $plugins, self::ALLOWED));
    }
    public static function block_http($pre, $args, $url) {
        self::log('wordpress_http_blocked');
        return new WP_Error('andy_staging_http_blocked', 'External HTTP disabled in staging.');
    }
    public static function block_mail($pre, $atts) {
        self::log('wordpress_mail_blocked');
        return false;
    }
    public static function headers() {
        if (headers_sent()) return;
        header('X-Robots-Tag: noindex, nofollow, noarchive', true);
        header('Cache-Control: private, no-store, no-cache, must-revalidate', true);
        header('Referrer-Policy: no-referrer', true);
        // Public media hosts may be added ONLY after explicit read-only verification.
        $hosts = defined('ANDY_STAGING_MEDIA_HOSTS') ? ANDY_STAGING_MEDIA_HOSTS : [];
        $media = "'self' data: blob:";
        foreach ((array) $hosts as $host) {
            if (is_string($host) && preg_match('~^https://[a-z0-9.-]+$~iD', $host)) {
                $media .= ' ' . $host;
            }
        }
        header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; connect-src 'self'; img-src $media; media-src $media; font-src $media; object-src 'none'; base-uri 'self'; form-action 'self'; frame-src 'self'; frame-ancestors 'none'; worker-src 'self' blob:", true);
    }
    public static function denied($message = 'Staging safety gate: access is temporarily closed.') {
        self::headers();
        if (function_exists('status_header')) status_header(503);
        else http_response_code(503);
        exit($message);
    }
    public static function rest($result, $server, $request) {
        $route = $request->get_route();
        // Blocks checkout is not released until its native gateway integration is verified.
        if (preg_match('~^/wc/store/v[0-9]+/checkout(?:/|$)~', $route)) {
            return new WP_Error('andy_staging_blocks_pending','Staging Blocks checkout is not verified.', ['status'=>403]);
        }
        if (preg_match('~^/wc/store/v[0-9]+(?:/|$)~', $route)) return $result;
        if (preg_match('~^/(wc/v[0-9]+|wc-auth|wc-api)(?:/|$)~', $route)) {
            return new WP_Error('andy_staging_rest_blocked','Production integration API disabled.', ['status'=>403]);
        }
        if (is_user_logged_in() && current_user_can('manage_options')
            && wp_verify_nonce($request->get_header('X-WP-Nonce'), 'wp_rest')) return $result;
        return new WP_Error('andy_staging_rest_blocked','Staging REST access restricted.', ['status'=>403]);
    }
    public static function init() {
        if ((defined('DOING_CRON') && DOING_CRON) || isset($_GET['wc-api'])) {
            self::denied('Cron and production callbacks disabled.');
        }
    }
    public static function abort_scheduled_action() {
        self::log('scheduled_action_blocked');
        throw new RuntimeException('Action Scheduler execution is disabled by staging guard.');
    }
    public static function gateway() { andy_staging_guard_register_gateway(); }
    public static function gateway_classes($classes) {
        self::gateway();
        return class_exists('Andy_Staging_Test_Payment') ? ['Andy_Staging_Test_Payment'] : [];
    }
    public static function available_gateways($gateways) {
        return array_intersect_key((array) $gateways, ['andy_staging_test'=>true]);
    }
    public static function admin_menu() {
        add_management_page('Andy Staging Guard','Andy Staging Guard','manage_options','andy-staging-guard',[self::class,'admin_page']);
    }
    public static function admin_page() {
        if (!current_user_can('manage_options')) return;
        echo '<div class="wrap"><h1>Andy Staging Guard</h1><p>Version: '.esc_html(self::VERSION).'</p>';
        echo '<p>Local-only policy. The original active-plugin settings are not deliberately overwritten.</p>';
        echo '<p>Configuration: '.(self::configured()?'OK':'FAILED').'</p>';
        echo '<p>Web release: '.(self::released()?'Enabled':'Locked').'</p>';
        echo '<p>WordPress HTTP, wp_mail, production WooCommerce gateways, webhooks, scheduling, public REST and indexing are restricted.</p>';
        echo '<p>Only newly created and explicitly tagged local checkout orders are eligible for simulated payment. Checkout Blocks remains locked pending integration.</p>';
        echo '<p>Direct SDK/socket egress and R2 read-only compatibility require independent verification.</p></div>';
    }
    public static function boot() {
        if (!self::target()) return;
        if (!self::configured()) self::denied('Staging environment mismatch.');
        // Even WP-CLI bootstrap can invoke production integrations. Keep it locked.
        if (!self::released()) self::denied();
        if (PHP_SAPI !== 'cli' && strtolower($_SERVER['HTTP_HOST'] ?? '') !== 'local.beyourlover.com') {
            self::denied('Unexpected staging host.');
        }
        add_filter('option_active_plugins',[self::class,'plugins'],PHP_INT_MAX);
        add_filter('site_option_active_sitewide_plugins','__return_empty_array',PHP_INT_MAX);
        add_filter('pre_option_blog_public','__return_zero',PHP_INT_MAX);
        add_filter('wp_sitemaps_enabled','__return_false',PHP_INT_MAX);
        add_filter('wp_robots',static function(){return ['noindex'=>true,'nofollow'=>true,'noarchive'=>true];},PHP_INT_MAX);
        add_filter('robots_txt',static function(){return "User-agent: *\nDisallow: /\n";},PHP_INT_MAX);
        add_action('send_headers',[self::class,'headers'],PHP_INT_MAX);
        add_filter('pre_http_request',[self::class,'block_http'],PHP_INT_MAX,3);
        add_filter('pre_wp_mail',[self::class,'block_mail'],PHP_INT_MAX,2);
        add_filter('pre_schedule_event','__return_false',PHP_INT_MAX);
        add_filter('pre_reschedule_event','__return_false',PHP_INT_MAX);
        add_filter('pre_get_ready_cron_jobs','__return_empty_array',PHP_INT_MAX);
        add_filter('action_scheduler_allow_async_request_runner','__return_false',PHP_INT_MAX);
        add_action('action_scheduler_before_execute',[self::class,'abort_scheduled_action'],PHP_INT_MIN,0);
        add_filter('woocommerce_webhook_should_deliver','__return_false',PHP_INT_MAX);
        add_action('woocommerce_checkout_create_order',[self::class,'mark_new_order'],PHP_INT_MIN,1);
        add_filter('woocommerce_payment_gateways',[self::class,'gateway_classes'],PHP_INT_MAX);
        add_filter('woocommerce_available_payment_gateways',[self::class,'available_gateways'],PHP_INT_MAX);
        add_filter('rest_pre_dispatch',[self::class,'rest'],PHP_INT_MAX,3);
        add_filter('xmlrpc_enabled','__return_false',PHP_INT_MAX);
        add_filter('xmlrpc_methods','__return_empty_array',PHP_INT_MAX);
        add_filter('wp_is_application_passwords_available','__return_false',PHP_INT_MAX);
        add_filter('advmo_should_offload_attachment','__return_false',PHP_INT_MAX);
        add_action('init',[self::class,'init'],PHP_INT_MIN);
        add_action('admin_menu',[self::class,'admin_menu']);
    }
}
function andy_staging_guard_register_gateway() {
        if (!class_exists('WC_Payment_Gateway') || class_exists('Andy_Staging_Test_Payment')) return;
        class Andy_Staging_Test_Payment extends WC_Payment_Gateway {
            public function __construct() {
                $this->id = 'andy_staging_test';
                $this->method_title = 'Andy Test Payment';
                $this->method_description = 'Simulated local payment only. No money is transferred.';
                $this->title = 'Andy Test Payment';
                $this->description = 'Staging only. No actual charge.';
                $this->enabled = 'yes';
                $this->has_fields = false;
                $this->supports = ['products'];
            }
            public function process_payment($order_id) {
                if (!Andy_Staging_Guard::target() || !Andy_Staging_Guard::configured() || !Andy_Staging_Guard::released()) {
                    return ['result'=>'failure'];
                }
                $order = wc_get_order($order_id);
                if (!Andy_Staging_Guard::is_test_order($order) || !$order->needs_payment()) return ['result'=>'failure'];
                $order->payment_complete('STAGING-' . $order->get_id());
                if (WC()->cart) WC()->cart->empty_cart();
                return ['result'=>'success','redirect'=>$this->get_return_url($order)];
            }
        }
    }

Andy_Staging_Guard::boot();
