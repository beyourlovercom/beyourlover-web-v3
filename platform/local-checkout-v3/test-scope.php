<?php
// Isolated adapter scope contract; no WP, order, payment, or database test.
define('ABSPATH',__DIR__);
$GLOBALS['host']='local.beyourlover.com';$GLOBALS['env']='staging';$GLOBALS['theme']='shoptimizer-child-theme';$GLOBALS['option']='no';$GLOBALS['admin']=false;$GLOBALS['checkout']=true;$GLOBALS['endpoint']=false;
function wp_get_environment_type(){return $GLOBALS['env'];}
function home_url($path='/'){return 'https://'.$GLOBALS['host'].$path;}
function wp_parse_url($url,$part){return parse_url($url,$part);}
function get_stylesheet(){return $GLOBALS['theme'];}
function get_option($key,$default=false){return $GLOBALS['option'];}
function is_admin(){return $GLOBALS['admin'];}
function is_checkout(){return $GLOBALS['checkout'];}
function is_wc_endpoint_url(){return $GLOBALS['endpoint'];}
function WC(){return (object)[];}
function wp_unslash($s){return $s;}
function wp_parse_str($s,&$out){parse_str($s,$out);}
function add_action($name,$callback,$priority=10,$args=1){}
function add_filter($name,$callback,$priority=10,$args=1){}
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
