<?php
/** Checkout field contract. Applies to classic Woo checkout and wc-ajax processing alike. */
defined('ABSPATH') || exit;


/**
 * V3 uses the real billing_* controls for the delivery address. The native
 * separate shipping form is hidden; it must never become the address source.
 * Do not change the site's shipping destination option or native fallback.
 */
add_filter('woocommerce_ship_to_different_address_checked', static function ($checked) {
    return byl_local_checkout_v3_scope() ? 0 : $checked;
}, PHP_INT_MAX);

/** Run before Woo collects posted data, including its legacy posted-data copy. */
add_action('woocommerce_before_checkout_process', static function (): void {
    if (!byl_local_checkout_v3_ajax() || ($_GET['wc-ajax'] ?? '') !== 'checkout') return;
    // Woo treats "0" as false and copies validated billing_* into shipping_*.
    $_POST['ship_to_different_address'] = '0';
}, 1);

/** Backstop for gateway code that calls get_posted_data() independently. */
add_filter('woocommerce_checkout_posted_data', static function (array $data): array {
    if (!byl_local_checkout_v3_ajax() || ($_GET['wc-ajax'] ?? '') !== 'checkout') return $data;
    $data['ship_to_different_address'] = false;
    foreach (['first_name','last_name','company','country','address_1','address_2','city','state','postcode'] as $key) {
        $data['shipping_' . $key] = $data['billing_' . $key] ?? '';
    }
    // Never overwrite shipping_phone or the separate byl_invoice_* fields.
    return $data;
}, 10);

/**
 * Native Woo review AJAX derives s_* from the checkbox. Normalize the
 * destination even for a stale open V3 page, before Woo reads these fields.
 * This hook runs after Woo's update-order-review nonce verification.
 */
add_action('woocommerce_checkout_update_order_review', static function (): void {
    if (!byl_local_checkout_v3_ajax() || ($_GET['wc-ajax'] ?? '') !== 'update_order_review') return;
    foreach (['country','state','postcode','city','address','address_2'] as $key) {
        if (isset($_POST[$key]) && is_string($_POST[$key])) {
            $_POST['s_' . $key] = $_POST[$key];
        } else {
            unset($_POST['s_' . $key]);
        }
    }
}, 1);

add_filter('woocommerce_checkout_fields', static function (array $fields): array {
    unset($fields['billing']['billing_phone']);
    unset($fields['shipping']['shipping_phone']);
    // Personal checkout: shipping company is suppressed; billing organization is optional.
    // The organization field is optional and collapsed by the Theme.
    // It remains a real Woo field (not a fake front-end input).
    unset($fields['shipping']['shipping_company']);
    if (isset($fields['billing']['billing_company'])) {
        $fields['billing']['billing_company']['required'] = false;
        $fields['billing']['billing_company']['priority'] = 110;
        $fields['billing']['billing_company']['class'] = ['form-row-wide'];
    }

    if (isset($fields['billing']['billing_email'])) {
        $fields['billing']['billing_email']['priority'] = 1;
        $fields['billing']['billing_email']['label'] = 'Email Address';
        $fields['billing']['billing_email']['class'] = ['form-row-wide'];
    }

    // Owner-locked Shipping sequence. Woo field priorities control native
    // server markup; Woo native field order is authoritative for standard Checkout.
    // The original email stays a real Woo field and is reparented above rates.
    // Never clone a second field or override Woo validation / country data.
    foreach ([
        'billing_country' => 5,
        'billing_first_name' => 10,
        'billing_last_name' => 20,
        'billing_address_1' => 40,
        'billing_address_2' => 45,
        'billing_city' => 55,
        'billing_state' => 60,
        'billing_postcode' => 85,
    ] as $id => $priority) {
        if (isset($fields['billing'][$id])) {
            $fields['billing'][$id]['priority'] = $priority;
        }
    }

    $fields['billing']['shipping_phone'] = [
        'type' => 'tel',
        'label' => 'Phone',
        'description' => 'We will only use this number in case we need to contact you regarding delivery purposes.',
        'required' => true,
        'priority' => 70,
        'class' => ['form-row-wide'],
        'autocomplete' => 'tel',
        'validate' => ['phone'],
    ];

    return $fields;
}, 9999);

add_filter('woocommerce_form_field_args', static function (array $args, string $key): array {
    if ($key === 'shipping_phone') {
        $args['label'] = 'Phone';
        $args['description'] = 'We will only use this number in case we need to contact you regarding delivery purposes.';
    }
    return $args;
}, 99999, 2);


/**
 * Local-only Cart Terms handoff UAT. Woo Classic Checkout normally renders a
 * required checkbox AND validates it on wc-ajax; hiding only the HTML would
 * cause blocked checkouts. Return no checkbox label in both request contexts.
 *
 * The Cart CTA now links directly to the actual Terms page and states the
 * assent disclosure. Scope strictly to Local candidate requests; production
 * retains its existing checkout consent behavior until separate review.
 */
function byl_v3_dev_checkout_terms_handoff_enabled(): bool {
    return function_exists('byl_checkout_v3_is_local_test') && byl_checkout_v3_is_local_test()
        && function_exists('byl_local_checkout_v3_scope') && byl_local_checkout_v3_scope();
}

add_filter('woocommerce_checkout_show_terms', static function ($show) {
    return byl_v3_dev_checkout_terms_handoff_enabled() ? false : $show;
}, 20);

add_filter('woocommerce_get_terms_and_conditions_checkbox_text', static function ($text) {
    // wc_terms_and_conditions_checkbox_enabled() also uses this server-side,
    // so only when dev opt-in is active can a checkbox-less order be valid.
    return byl_v3_dev_checkout_terms_handoff_enabled() ? '' : $text;
}, 20);


/**
 * A second, non-interactive Shipping choice is shown only when this package's
 * CURRENT Woo zone has an enabled amount-gated free rate not yet eligible.
 * The real Woo rate inputs, chosen methods, thresholds, discounts and totals
 * remain authoritative; this is display metadata, never a checkout rate.
 *
 * This hook is rendered inside the AJAX-refreshed review-order <tfoot>,
 * so moving Country/State also refreshes the honest locked-rate notice.
 */
add_action('woocommerce_review_order_after_shipping', static function (): void {
    if (!function_exists('is_checkout') || !is_checkout() || !class_exists('WC_Shipping_Zones')
        || !function_exists('WC') || !WC()->shipping()) {
        return;
    }

    $packages = WC()->shipping()->get_packages();
    if (!is_array($packages)) {
        return;
    }
    foreach ($packages as $package_index => $package) {
        if (!is_array($package) || empty($package['destination']['country'])) {
            continue;
        }
        $available_rates = isset($package['rates']) && is_array($package['rates'])
            ? $package['rates'] : [];
        $free_available = false;
        foreach ($available_rates as $rate) {
            if ($rate instanceof WC_Shipping_Rate && $rate->get_method_id() === 'free_shipping') {
                $free_available = true;
                break;
            }
        }
        if ($free_available) {
            continue; // Never duplicate an actually selectable Woo free rate.
        }

        $zone = WC_Shipping_Zones::get_zone_matching_package($package);
        if (!$zone instanceof WC_Shipping_Zone) {
            continue;
        }
        foreach ($zone->get_shipping_methods(true) as $method) {
            if ($method->id !== 'free_shipping'
                || $method->get_option('requires', '') !== 'min_amount') {
                continue;
            }
            $minimum = wc_format_decimal($method->get_option('min_amount', '0'));
            if (!is_numeric($minimum) || (float) $minimum <= 0) {
                continue;
            }
            $threshold = html_entity_decode(
                wp_strip_all_tags(wc_price((float) $minimum)),
                ENT_QUOTES,
                get_bloginfo('charset') ?: 'UTF-8'
            );
            // The free rate is not in the actual Woo rate list. A disabled
            // guidance card can therefore explain the genuine zone threshold.
            echo '<tr class="byl-locked-free-rate-source"'
               . ' data-byl-package-index="' . esc_attr((string) $package_index) . '"'
               . ' data-byl-free-threshold="' . esc_attr($threshold) . '">'
               . '<td colspan="2"><span class="screen-reader-text">'
               . esc_html(sprintf('Free shipping requires an eligible order subtotal of at least %s.', $threshold))
               . '</span></td></tr>';
            break;
        }
    }
}, 20);

/** Mexico RFC is a real native Woo field, not a visual-only placeholder. */
require_once __DIR__ . '/checkout-mx-rfc.php';

/** Real separate billing and consent-gated account address persistence. */
require_once __DIR__ . '/checkout-address-contract.php';
