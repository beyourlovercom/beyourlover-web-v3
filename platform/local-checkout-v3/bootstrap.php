<?php
/** V3 presentation release candidate; Woo remains the native transaction authority. */
declare(strict_types=1);
defined('ABSPATH') || exit;

/** The two environments have independent switches; never inherit Local activation. */
function byl_checkout_v3_activation_option(string $host, string $environment): ?string {
    if ($host === 'local.beyourlover.com' && $environment === 'staging') return 'byl_local_checkout_v3_enabled';
    if ($host === 'www.beyourlover.com' && $environment === 'production') return 'byl_checkout_v3_www_enabled';
    return null;
}
function byl_local_checkout_v3_site(): bool {
    if (!function_exists('wp_get_environment_type') || 'shoptimizer-child-theme' !== get_stylesheet()) return false;
    $option = byl_checkout_v3_activation_option((string) wp_parse_url(home_url('/'), PHP_URL_HOST), wp_get_environment_type());
    return $option !== null && 'yes' === get_option($option, 'no');
}
function byl_checkout_v3_is_local_test(): bool {
    return function_exists('wp_get_environment_type')
        && 'staging' === wp_get_environment_type()
        && 'local.beyourlover.com' === wp_parse_url(home_url('/'), PHP_URL_HOST);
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
    if (byl_checkout_v3_is_local_test()) {
        add_action('woocommerce_after_checkout_validation', static function ($data, $errors): void {
            $errors->add('byl_local_uat_no_order', 'Local integration test: order submission is disabled.');
        }, PHP_INT_MAX, 2);
    }
}, 1);

/** Only stale, native add-to-cart success notices are redundant on V3 Checkout.
 * Keep coupon successes, all errors, other notices and native fallback intact.
 */
function byl_checkout_v3_is_add_to_cart_notice(string $message): bool {
    // Woo adds an optional View cart / Continue shopping link with wc-forward.
    $message = preg_replace('~<a\b[^>]*\bclass=["\x27][^"\x27]*\bwc-forward\b[^"\x27]*["\x27][^>]*>.*?</a>~is', '', $message);
    $normalize = static function (string $value): string {
        return trim(html_entity_decode(wp_strip_all_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    };
    $message = $normalize((string) $message);
    $marker = 'BYL_NATIVE_PRODUCT_PLACEHOLDER';
    foreach ([1, 2, 5] as $count) {
        $template = $normalize(sprintf(_n('%s has been added to your cart.', '%s have been added to your cart.', $count, 'woocommerce'), $marker));
        if (strpos($template, $marker) === false) continue;
        $pattern = str_replace($marker, '.+', preg_quote($template, '~'));
        if (preg_match('~^' . $pattern . '$~usD', $message) === 1) return true;
    }
    return false;
}
function byl_checkout_v3_remove_stale_add_notices(): void {
    if (!byl_local_checkout_v3_route() || !function_exists('wc_get_notices') || !function_exists('wc_set_notices')) return;
    $all = wc_get_notices();
    if (empty($all['success']) || !is_array($all['success'])) return;
    $kept = array_values(array_filter($all['success'], static function ($notice): bool {
        return !is_array($notice) || !is_string($notice['notice'] ?? null)
            || !byl_checkout_v3_is_add_to_cart_notice($notice['notice']);
    }));
    if (count($kept) !== count($all['success'])) {
        $all['success'] = $kept;
        wc_set_notices($all);
    }
}
add_action('wp', 'byl_checkout_v3_remove_stale_add_notices', 30);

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

/** Smart Coupons Pro 3.2.0: no available-coupon cards in the Local V3 checkout.
 * Remove the exact display callback, including its inline CSS, not its coupon
 * validation, cart, discount, AJAX, gift, store-credit or order hooks.
 */
function byl_local_checkout_v3_remove_coupon_cards(): void {
    if (!byl_local_checkout_v3_route()) return;
    global $wp_filter;
    $hook = 'woocommerce_before_checkout_form';
    if (!isset($wp_filter[$hook]) || !($wp_filter[$hook] instanceof WP_Hook)) return;
    foreach ($wp_filter[$hook]->callbacks as $priority => $callbacks) {
        foreach ($callbacks as $entry) {
            $callback = $entry['function'] ?? null;
            if (is_array($callback) && is_object($callback[0] ?? null)
                && is_a($callback[0], 'Wt_Smart_Coupon_Public')
                && ($callback[1] ?? '') === 'display_available_coupon_in_checkout') {
                remove_action($hook, $callback, (int) $priority);
            }
        }
    }
}
add_action('wp', 'byl_local_checkout_v3_remove_coupon_cards', 20);

/** The public bundle also services gift-coupon forms and clickable banners.
 * Preserve it only for carts/pages with these genuinely required UIs.
 * Fail closed on an unknown version of their interface.
 */
function byl_local_checkout_v3_coupon_ui_required(): bool {
    if (class_exists('Wt_Smart_Coupon_Gift_Coupon_Public', false)) {
        if (!is_callable(['Wt_Smart_Coupon_Gift_Coupon_Public', 'get_instance'])) return true;
        $gift = Wt_Smart_Coupon_Gift_Coupon_Public::get_instance();
        if (!is_callable([$gift, 'is_cart_has_coupons_enabled_products'])
            || !is_callable([$gift, 'is_show_gift_coupon_form'])) return true;
        if ($gift->is_cart_has_coupons_enabled_products() && $gift->is_show_gift_coupon_form()) return true;
    }
    if (class_exists('Wt_Smart_Coupon_Banner_Public', false)) {
        if (!is_callable(['Wt_Smart_Coupon_Banner_Public', 'get_current_banner_settings'])) return true;
        $settings = Wt_Smart_Coupon_Banner_Public::get_current_banner_settings();
        if (!is_array($settings)) return true;
        $inject = $settings['inject_coupon'] ?? [];
        if (!empty($inject['enable_inject_coupon']) && !empty($inject['inject_coupon'])
            && !empty($inject['inject_into_pages'])) {
            $pages = is_array($inject['inject_into_pages'])
                ? $inject['inject_into_pages'] : explode(',', (string) $inject['inject_into_pages']);
            if (in_array((int) get_queried_object_id(), array_map('intval', $pages), true)) return true;
        }
    }
    // Other coupon UI modules may depend on the shared public script even
    // without an explicit WordPress dependency. Keep those live UIs intact.
    foreach (['wt-smart-coupon-banner', 'wt-smart-coupon-giveaway'] as $handle) {
        if (wp_script_is($handle, 'enqueued')) return true;
    }
    return false;
}
add_action('wp_enqueue_scripts', static function (): void {
    if (!byl_local_checkout_v3_route() || !defined('WT_SC_PLUGIN_NAME')
        || WT_SC_PLUGIN_NAME !== 'wt-smart-coupon-for-woo'
        || !class_exists('Wt_Smart_Coupon_Public', false)
        || byl_local_checkout_v3_coupon_ui_required()) return;

    // The verified handle owns wt-smart-coupon-public.css / .js and localized
    // card configuration. Do not remove Woo's checkout or coupon scripts.
    wp_dequeue_style(WT_SC_PLUGIN_NAME);
    wp_dequeue_script(WT_SC_PLUGIN_NAME);
    // Smart Coupons public.js also requests a total refresh on payment method
    // changes. Preserve that business behavior through the native Woo event,
    // without bringing back the legacy card script or its repeated listeners.
    $payment_refresh = <<<'JS'
jQuery(function($){$('form.byl-checkout-form').on('change.bylCouponPayment','input[name="payment_method"]',function(){$(document.body).trigger('update_checkout');});});
JS;
    wp_add_inline_script('byl-local-checkout', $payment_refresh, 'after');
}, PHP_INT_MAX);

/** Display-only merchandise savings: current-currency regular line prices
 * less actual Woo pre-coupon line subtotals, plus applied coupon discounts.
 * Use Woo's cart tax-display convention. Never count hypothetical shipping
 * charges, and never write totals or change a coupon.
 */
function byl_local_checkout_v3_savings_amount(WC_Cart $cart): float {
    $inclusive = $cart->display_prices_including_tax();
    $amount = 0.0;
    foreach ($cart->get_cart() as $line) {
        $product = $line['data'] ?? null;
        $qty = (float) ($line['quantity'] ?? 0);
        if (!$product instanceof WC_Product || $qty <= 0
            || !isset($line['line_subtotal']) || !is_numeric($line['line_subtotal'])) continue;
        $regular = $product->get_regular_price();
        if (!is_numeric($regular) || (float) $regular <= 0) continue;
        $actual = (float) $line['line_subtotal'];
        if ($actual < 0) continue;
        if ($inclusive) $actual += (float) ($line['line_subtotal_tax'] ?? 0);
        $args = ['qty' => $qty, 'price' => (float) $regular];
        $reference = $inclusive ? wc_get_price_including_tax($product, $args)
            : wc_get_price_excluding_tax($product, $args);
        $amount += max(0.0, (float) $reference - $actual);
    }
    $amount += max(0.0, (float) $cart->get_discount_total()
        + ($inclusive ? (float) $cart->get_discount_tax() : 0.0));
    return round(max(0.0, $amount), wc_get_price_decimals());
}
function byl_local_checkout_v3_savings_html($cart): string {
    $amount = $cart instanceof WC_Cart ? byl_local_checkout_v3_savings_amount($cart) : 0.0;
    return '<div class="byl-summary-savings" aria-live="polite"' . ($amount > 0 ? '' : ' hidden') . '>'
        . '<span>' . esc_html__('You saved:', 'beyourlover-v3') . '</span> <strong>'
        . wp_kses_post(wc_price($amount)) . '</strong></div>';
}
// Native Woo review AJAX already recalculates coupons, tax and totals. Replace
// the savings fragment in the same response, including when savings reach zero.
add_filter('woocommerce_update_order_review_fragments', static function ($fragments) {
    if (!byl_local_checkout_v3_scope() || !is_array($fragments)
        || isset($fragments['form.woocommerce-checkout'])) return $fragments;
    $fragments['.byl-summary-savings'] = byl_local_checkout_v3_savings_html(WC()->cart);
    return $fragments;
}, 30);
