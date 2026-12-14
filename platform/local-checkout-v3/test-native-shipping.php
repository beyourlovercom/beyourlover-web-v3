<?php
/** Disposable Woo integration only. Never invoke process_checkout or a gateway. */
if (!defined('WP_CLI') || !WP_CLI || DB_NAME !== 'checkout_v3_disposable'
    || wp_parse_url(home_url('/'), PHP_URL_HOST) !== 'checkout-v3.invalid'
    || wp_get_environment_type() !== 'staging' || !class_exists('WooCommerce')) {
    throw new RuntimeException('Not the dedicated disposable checkout sandbox');
}
function must($condition, $message) {
    if (!$condition) throw new RuntimeException('FAIL ' . $message);
    echo 'PASS ' . $message . PHP_EOL;
}
$variant = getenv('BYL_CHECKOUT_VARIANT');
must(in_array($variant, ['before','after'], true), 'known test variant');
$source = getenv('BYL_CHECKOUT_SOURCE');
must(is_file($source . '/bootstrap.php') && is_file($source . '/inc/checkout.php'), 'exact adapter source');
// No network route to any live site. The virtual host below is a scope fixture
// in this disposable process only; no persisted home/theme change.
add_filter('pre_option_home', static fn() => 'https://local.beyourlover.com');
add_filter('stylesheet', static fn() => 'shoptimizer-child-theme');
add_filter('pre_option_byl_local_checkout_v3_enabled', static fn() => 'yes');
update_option('woocommerce_ship_to_destination', 'shipping');
update_option('woocommerce_allowed_countries', 'all');
update_option('woocommerce_ship_to_countries', '');
update_option('woocommerce_default_country', 'US:CA');
// A clean Woo installation has no enabled shipping rates; establish a
// genuine flat-rate fixture so needs_shipping_address() is true.
$zone = new WC_Shipping_Zone(0);
$instance = $zone->add_shipping_method('flat_rate');
must($instance > 0, 'disposable shipping method created');
update_option('woocommerce_flat_rate_' . $instance . '_settings',
    ['enabled'=>'yes','title'=>'Fixture flat rate','cost'=>'10','tax_status'=>'none']);
if (!WC()->session || !WC()->cart) wc_load_cart();
must(WC()->cart->is_empty(), 'new disposable cart empty');
WC()->customer->set_billing_country('US');
WC()->customer->set_billing_state('CA');
WC()->customer->set_shipping_country('US');
WC()->customer->set_shipping_state('CA');

$product = new WC_Product_Simple();
$product->set_name('Disposable checkout fixture');
$product->set_regular_price('69');
$product->set_status('publish');
$product->set_virtual(false);
$product->save();
must((bool) WC()->cart->add_to_cart($product->get_id(), 1), 'isolated physical cart');
echo wp_json_encode(['shipping_enabled'=>wc_shipping_enabled(),
    'billing_only'=>wc_ship_to_billing_address_only(),
    'needs_shipping'=>WC()->cart->needs_shipping(),
    'methods'=>array_keys(WC()->shipping()->get_shipping_methods())]) . PHP_EOL;
must(WC()->cart->needs_shipping_address(), 'real Woo needs shipping address');
$ordersBefore = count(wc_get_orders(['limit'=>-1,'return'=>'ids']));
require $source . '/bootstrap.php';
$_GET = ['wc-ajax'=>'checkout']; $_POST = ['byl_local_checkout_v3'=>'1'];
must(byl_local_checkout_v3_ajax(), 'real V3 AJAX scope');
require $source . '/inc/checkout.php';
$checkout = WC()->checkout();
$fields = new ReflectionProperty(WC_Checkout::class, 'fields');
$validate = new ReflectionMethod(WC_Checkout::class, 'validate_posted_data');
$fields->setAccessible(true);$validate->setAccessible(true);
$deliveryKeys = ['first_name','last_name','address_1','city','postcode'];
foreach (['NL'=>'1234 AB','DE'=>'10115','US'=>'91767'] as $country=>$postcode) {
    $make = static function () use ($country,$postcode) {
        return ['byl_local_checkout_v3'=>'1','ship_to_different_address'=>'1',
            'billing_first_name'=>'Test','billing_last_name'=>'Shopper',
            'billing_country'=>$country,'billing_address_1'=>'100 Fixture Street',
            'billing_city'=>'Fixture City','billing_postcode'=>$postcode,
            'billing_state'=>$country==='US'?'CA':'','billing_email'=>'uat@example.invalid',
            'billing_phone'=>'2025550100','shipping_phone'=>'2025550100',
            'shipping_country'=>$country,'shipping_state'=>$country==='US'?'CA':'',
            'shipping_first_name'=>'','shipping_last_name'=>'','shipping_address_1'=>'',
            'shipping_city'=>'','shipping_postcode'=>'','byl_use_shipping_for_billing'=>'1',
            'woocommerce-process-checkout-nonce'=>'fixture-only-no-checkout-request'];
    };
    WC()->customer->set_billing_country($country);
    WC()->customer->set_shipping_country($country);
    $_GET=['wc-ajax'=>'checkout'];$_POST=$make();$fields->setValue($checkout,null);
    // Deliberately only invoke data collection and protected validation,
    // never process_checkout(), create_order() or a payment callback.
    do_action('woocommerce_before_checkout_process');
    $data=$checkout->get_posted_data();
    $errors=new WP_Error();
    $validate->invokeArgs($checkout,[&$data,&$errors]);
    $codes=$errors->get_error_codes();
    if ($variant==='before') {
        foreach ($deliveryKeys as $key) must(in_array('shipping_'.$key.'_required',$codes,true),$country.' prepatch native error shipping_'.$key);
        continue;
    }
    must(!$data['ship_to_different_address'],$country.' native same-address flag');
    must(!$codes,$country.' real native validation accepts complete delivery: '.implode(',',$codes));
    foreach ($deliveryKeys as $key) must($data['shipping_'.$key]===$data['billing_'.$key],$country.' actual native canonical '.$key);
    // Negative case must still fail on the visible, required billing field.
    $_POST=$make();$_POST['billing_postcode']='';$fields->setValue($checkout,null);
    do_action('woocommerce_before_checkout_process');
    $data=$checkout->get_posted_data();$errors=new WP_Error();
    $validate->invokeArgs($checkout,[&$data,&$errors]);
    must(in_array('billing_postcode_required',$errors->get_error_codes(),true),$country.' actual missing postcode rejected');
    // Simulate stale update_order_review input without calling the endpoint.
    $_GET=['wc-ajax'=>'update_order_review'];$_POST=['post_data'=>'byl_local_checkout_v3=1&ship_to_different_address=1','country'=>$country,'postcode'=>$postcode,'city'=>'Fixture City','address'=>'100 Fixture Street','state'=>$country==='US'?'CA':'','address_2'=>'','s_country'=>'US','s_postcode'=>'stale'];
    do_action('woocommerce_checkout_update_order_review',$_POST['post_data']);
    must($_POST['s_country']===$country && $_POST['s_postcode']===$postcode,$country.' native review hook destination normalized');
}
WC()->cart->empty_cart();$product->delete(true);
must(WC()->cart->is_empty(),'disposable cart cleared');
must(count(wc_get_orders(['limit'=>-1,'return'=>'ids']))===$ordersBefore,'zero orders created');
echo 'NATIVE_WOO_' . strtoupper($variant) . '_PASS version=' . WC_VERSION . PHP_EOL;
