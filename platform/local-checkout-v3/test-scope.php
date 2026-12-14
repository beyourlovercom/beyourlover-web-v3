<?php
// Isolated adapter scope contract; no WP, order, payment, or database test.
define('ABSPATH',__DIR__);
$GLOBALS['host']='local.beyourlover.com';$GLOBALS['env']='staging';$GLOBALS['theme']='shoptimizer-child-theme';$GLOBALS['option']='no';$GLOBALS['www_option']='no';$GLOBALS['admin']=false;$GLOBALS['checkout']=true;$GLOBALS['endpoint']=false;
function wp_get_environment_type(){return $GLOBALS['env'];}
function home_url($path='/'){return 'https://'.$GLOBALS['host'].$path;}
function wp_parse_url($url,$part){return parse_url($url,$part);}
function get_stylesheet(){return $GLOBALS['theme'];}
function get_option($key,$default=false){return $key === 'byl_checkout_v3_www_enabled' ? $GLOBALS['www_option'] : $GLOBALS['option'];}
function is_admin(){return $GLOBALS['admin'];}
function is_checkout(){return $GLOBALS['checkout'];}
function is_wc_endpoint_url(){return $GLOBALS['endpoint'];}
function WC(){return (object)[];}
function wp_unslash($s){return $s;}
function wp_parse_str($s,&$out){parse_str($s,$out);}
function add_action($name,$callback,$priority=10,$args=1){$GLOBALS["hooks"][$name][$priority][]=$callback;}
function add_filter($name,$callback,$priority=10,$args=1){add_action($name,$callback,$priority,$args);}
require __DIR__.'/bootstrap.php';
function check($ok,$label){if(!$ok){fwrite(STDERR,"FAIL ".$label.PHP_EOL);exit(1);}echo "PASS ".$label.PHP_EOL;}
check(!byl_local_checkout_v3_route(),'default off');
$GLOBALS['option']='yes';check(byl_local_checkout_v3_route(),'exact Local checkout only');
$_GET['byl_native_checkout']='1';check(!byl_local_checkout_v3_route(),'native fallback');unset($_GET['byl_native_checkout']);
$GLOBALS['endpoint']=true;check(!byl_local_checkout_v3_route(),'order-pay/received endpoints excluded');$GLOBALS['endpoint']=false;
$GLOBALS['admin']=true;check(!byl_local_checkout_v3_route(),'admin excluded');$GLOBALS['admin']=false;
foreach(['www.beyourlover.com','dev.beyourlover.com','example.test'] as $host){$GLOBALS['host']=$host;check(!byl_local_checkout_v3_route(),'denied '.$host);}
$GLOBALS['host']='local.beyourlover.com';$GLOBALS['env']='production';check(!byl_local_checkout_v3_route(),'wrong env denied');$GLOBALS['env']='staging';
$GLOBALS['theme']='other';check(!byl_local_checkout_v3_route(),'wrong theme denied');$GLOBALS['theme']='shoptimizer-child-theme';
$GLOBALS['checkout']=false;check(!byl_local_checkout_v3_scope(),'ordinary page unaffected');
$_GET['wc-ajax']='update_order_review';$_POST['post_data']='byl_local_checkout_v3=1';check(byl_local_checkout_v3_ajax(),'native update_order_review marker');
$_POST['post_data']='billing_country=US';check(!byl_local_checkout_v3_ajax(),'native fallback AJAX untouched');
$_GET['wc-ajax']='checkout';$_POST['byl_local_checkout_v3']='1';check(byl_local_checkout_v3_ajax(),'native checkout marker scope');
$_POST['byl_local_checkout_v3']=['1'];check(!byl_local_checkout_v3_ajax(),'malformed marker denied');
$_POST['byl_local_checkout_v3']='1';$_GET['wc-ajax']='other';check(!byl_local_checkout_v3_ajax(),'unrelated AJAX denied');

$css=file_get_contents(__DIR__.'/assets/css/checkout.css');
check(strpos($css,'.woocommerce-form-coupon-toggle{display:none')===false,'native coupon toggle not suppressed');
check(strpos($css,'body.woocommerce-checkout form.checkout_coupon,')===false,'native coupon form not suppressed');
check(strpos($css,'.woocommerce-message:has(.wc-forward){display:none')===false,'native Woo notices not suppressed');

unset($_GET['wc-ajax'],$_POST['byl_local_checkout_v3'],$_POST['post_data']);
$GLOBALS['checkout']=true;
$GLOBALS['host']='www.beyourlover.com';$GLOBALS['env']='production';
check(!byl_local_checkout_v3_route(),'WWW default off even with Local on');
$GLOBALS['www_option']='yes';$GLOBALS['option']='no';
check(byl_local_checkout_v3_route(),'WWW explicit independent on');
check(!byl_checkout_v3_is_local_test(),'WWW not subject to Local order fence');
$_GET['byl_native_checkout']='1';check(!byl_local_checkout_v3_route(),'WWW native fallback');unset($_GET['byl_native_checkout']);
$GLOBALS['endpoint']=true;check(!byl_local_checkout_v3_route(),'WWW order-pay/received excluded');$GLOBALS['endpoint']=false;
$GLOBALS['checkout']=false;$_GET['wc-ajax']='update_order_review';$_POST['post_data']='byl_local_checkout_v3=1';
check(byl_local_checkout_v3_ajax(),'WWW native AJAX marker scope');
$_POST['post_data']='billing_country=US';check(!byl_local_checkout_v3_ajax(),'WWW native AJAX untouched');
unset($_GET['wc-ajax'],$_POST['post_data']);$GLOBALS['checkout']=true;
$GLOBALS['env']='staging';check(!byl_local_checkout_v3_route(),'WWW staging denied');
$GLOBALS['host']='local.beyourlover.com';check(!byl_local_checkout_v3_route(),'Local does not inherit WWW option');
$GLOBALS['option']='yes';check(byl_local_checkout_v3_route() && byl_checkout_v3_is_local_test(),'Local fence still required');
$GLOBALS['env']='production';check(!byl_local_checkout_v3_route(),'Local wrong environment denied');
$GLOBALS['host']='dev.beyourlover.com';check(!byl_local_checkout_v3_route(),'Dev remains excluded');

function wp_strip_all_tags($s){return strip_tags($s);}
function _n($singular,$plural,$count,$domain){return $count===1?$singular:$plural;}
function wc_get_notices(){return $GLOBALS['notice_fixture'];}
function wc_set_notices($notices){$GLOBALS['notice_fixture']=$notices;}
$GLOBALS['host']='www.beyourlover.com';$GLOBALS['env']='production';$GLOBALS['www_option']='yes';$GLOBALS['checkout']=true;
$add=['notice'=>'&ldquo;Fixture&rdquo; has been added to your cart. <a href="/shop/" class="button wc-forward">Continue shopping</a>','data'=>[]];
$plural=['notice'=>'&ldquo;A&rdquo; and &ldquo;B&rdquo; have been added to your cart.','data'=>[]];
$coupon=['notice'=>'Coupon code applied successfully.','data'=>[]];
$error=['notice'=>'Item cannot be added to your cart.','data'=>[]];
$info=['notice'=>'Your address is required.','data'=>[]];
$all=['success'=>[$add,$plural,$coupon],'error'=>[$error],'notice'=>[$info]];
$GLOBALS['notice_fixture']=$all;
$_GET['byl_native_checkout']='1';byl_checkout_v3_remove_stale_add_notices();check($GLOBALS['notice_fixture']===$all,'native fallback keeps notices');unset($_GET['byl_native_checkout']);
byl_checkout_v3_remove_stale_add_notices();
check($GLOBALS['notice_fixture']===['success'=>[$coupon],'error'=>[$error],'notice'=>[$info]],'V3 checkout removes only native added-product success notices');

check(preg_match('~\.byl-progressive-checkout \.byl-checkout-stages > \.wcpay-express-checkout-wrapper\s*\{\s*display:none!important;\s*\}~', $css)===1,'duplicate top WooPayments presentation only hidden on V3');


// Regression for #43344: model native Woo fieldset selection from the
// installed Woo source (get_posted_data/maybe_skip_fieldset). No order POST.
require __DIR__.'/inc/checkout.php';
$default=$GLOBALS['hooks']['woocommerce_ship_to_different_address_checked'][PHP_INT_MAX][0];
$before=$GLOBALS['hooks']['woocommerce_before_checkout_process'][1][0];
$posted=$GLOBALS['hooks']['woocommerce_checkout_posted_data'][10][0];
$review=$GLOBALS['hooks']['woocommerce_checkout_update_order_review'][1][0];
check($default(1)===0,'V3 hidden separate shipping checkbox unchecked');
$_GET['byl_native_checkout']='1';
check($default(1)===1,'native fallback keeps configured checkbox');
unset($_GET['byl_native_checkout']);
$deliveryKeys=['first_name','last_name','address_1','city','postcode'];
$requiredErrors=static function(array $d) use ($deliveryKeys): array {
    $out=[];
    foreach (['billing','shipping'] as $prefix) {
        if ($prefix==='shipping' && empty($d['ship_to_different_address'])) continue;
        foreach ($deliveryKeys as $key) {
            if (trim((string)($d[$prefix.'_'.$key] ?? ''))==='') $out[]=$prefix.'_'.$key.'_required';
        }
    }
    return $out;
};
foreach (['NL'=>'1234 AB','DE'=>'10115','US'=>'91767'] as $country=>$postcode) {
    $data=['ship_to_different_address'=>true,'billing_country'=>$country,
        'billing_first_name'=>'Test','billing_last_name'=>'Shopper','billing_address_1'=>'100 Fixture Street',
        'billing_city'=>'Fixture City','billing_postcode'=>$postcode,'billing_state'=>$country==='US'?'CA':'',
        'billing_address_2'=>'','shipping_country'=>'US','shipping_phone'=>'2025550100',
        'byl_use_shipping_for_billing'=>0,'byl_invoice_country'=>'DE','byl_invoice_address_1'=>'Invoice Street',
        'payment_method'=>'woocommerce_payments_ideal','shipping_method'=>['free_shipping:1']];
    foreach ($deliveryKeys as $key) $data['shipping_'.$key]='';
    check(count($requiredErrors($data))===5,$country.' baseline reproduces five hidden required fields (Woo contract fixture)');
    $_GET=['wc-ajax'=>'checkout'];$_POST=['byl_local_checkout_v3'=>'1','ship_to_different_address'=>'1'];
    $before();
    check($_POST['ship_to_different_address']==='0',$country.' native collection receives same-address flag');
    $fixed=$posted($data);
    check($fixed['ship_to_different_address']===false && !$requiredErrors($fixed),$country.' complete visible address accepted by fieldset contract');
    foreach ($deliveryKeys as $key) check($fixed['shipping_'.$key]===$data['billing_'.$key],$country.' canonical '.$key);
    check($fixed['shipping_country']===$country && $fixed['shipping_state']===$data['billing_state'],$country.' country and state follow visible address');
    foreach (['shipping_phone','byl_use_shipping_for_billing','byl_invoice_country','byl_invoice_address_1','payment_method','shipping_method'] as $key) check($fixed[$key]===$data[$key],$country.' preserve '.$key);
    $missing=$data; $missing['billing_postcode']='';
    check(in_array('billing_postcode_required',$requiredErrors($posted($missing)),true),$country.' genuinely missing postcode remains invalid');
    unset($_POST['byl_local_checkout_v3']);$_POST['ship_to_different_address']='1';$before();
    check($_POST['ship_to_different_address']==='1' && $posted($data)===$data,$country.' unmarked native submit untouched');
    $_GET=['wc-ajax'=>'update_order_review'];$_POST=['post_data'=>'byl_local_checkout_v3=1&ship_to_different_address=1','country'=>$country,'state'=>$data['billing_state'],'postcode'=>$postcode,'city'=>'Fixture City','address'=>'100 Fixture Street','address_2'=>'','s_country'=>'US','s_postcode'=>'wrong','s_address'=>'','payment_method'=>'woocommerce_payments_ideal','shipping_method'=>['free_shipping:1']];
    $review();
    foreach (['country','state','postcode','city','address','address_2'] as $key) check($_POST['s_'.$key]===$_POST[$key],$country.' review canonical '.$key);
    check($_POST['payment_method']==='woocommerce_payments_ideal' && $_POST['shipping_method']===['free_shipping:1'],$country.' review keeps payment and rates');
    unset($_POST['postcode']);$review();check(!isset($_POST['s_postcode']),$country.' missing postcode not filled from stale data');
    $_POST=['post_data'=>'billing_country=US','country'=>'US','s_country'=>'NL'];$review();check($_POST['s_country']==='NL',$country.' native review untouched');
}
unset($_GET['wc-ajax']);$_POST=[];
