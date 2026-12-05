<?php
declare(strict_types=1);
// Exercise the production projector against Woo's native PHP schema shape.
define('ABSPATH', __DIR__);
function add_action(...$args): void {}
function add_filter(...$args): void {}
require dirname(__DIR__).'/bootstrap.php';
function check(bool $condition, string $message): void {
    if (!$condition) throw new RuntimeException($message);
}
$totals = ['currency_code'=>'USD','currency_minor_unit'=>2,
    'total_items'=>'19800','total_discount'=>'0','total_shipping'=>'0',
    'total_fees'=>'0','total_tax'=>'0','total_price'=>'19800','private'=>'drop'];
$cart = ['items'=>[['key'=>'test','id'=>12,'name'=>'Test product','quantity'=>2,
    'prices'=>(object)['price'=>'9900','regular_price'=>'9900'],
    'totals'=>(object)['line_total'=>'19800'],
    'quantity_limits'=>(object)['minimum'=>1,'maximum'=>5,'multiple_of'=>1,'editable'=>true],
    'images'=>[['src'=>'https://example.invalid/image.jpg','thumbnail'=>'https://example.invalid/thumb.jpg']]]],
    'totals'=>(object)$totals,'shipping_address'=>(object)['country'=>'US','postcode'=>'10001','address_1'=>'private'],
    'billing_address'=>(object)['email'=>'private@example.invalid'],'coupons'=>[],
    'has_calculated_shipping'=>true];
$projected = byl_local_cart_v2_project($cart);
check(is_array($projected),'Native stdClass totals must be accepted');
check($projected['totals']['total_price']==='19800','Authoritative total preserved');
check($projected['items'][0]['totals']['line_total']==='19800','Item object totals preserved');
check($projected['items'][0]['quantity_limits']['maximum']===5,'Quantity limits preserved');
check($projected['byl_initial_destination_confirmed']===true,'Destination flag preserved');
check(!isset($projected['totals']['private'],$projected['shipping_address'],$projected['billing_address']),'Private fields not projected');
$cart['totals']=$totals;
check(byl_local_cart_v2_project($cart)===$projected,'Array and object totals equivalent');
$cart['totals']=(object)['total_price'=>'19800'];
check(byl_local_cart_v2_project($cart)===null,'Incomplete totals must fall back');
$cart['totals']='19800';
check(byl_local_cart_v2_project($cart)===null,'Invalid totals must fall back');
$cart['totals']=(object)$totals;
$cart['items']=[];
check(byl_local_cart_v2_project($cart)['items']===[],'Empty cart supported');
echo "PASS Woo PHP projection: native object totals, privacy, invalid/empty fallback\n";

check(byl_cart_v2_activation_option('local.beyourlover.com','staging')==='byl_local_cart_v2_enabled','Local retains independent switch');
check(byl_cart_v2_activation_option('www.beyourlover.com','production')==='byl_cart_v2_www_enabled','WWW explicit release switch');
foreach ([['www.beyourlover.com','staging'],['local.beyourlover.com','production'],['dev.beyourlover.com','production'],['beyourlover.com','production'],['example.invalid','production']] as [$host,$env]) {
    check(byl_cart_v2_activation_option($host,$env)===null,'Unknown or mismatched environment must stay disabled');
}
echo "PASS explicit Local/WWW activation targets; unrelated hosts and environment mismatches excluded\n";

function add_query_arg($key,$value,$url) { return $url . '?' . rawurlencode($key) . '=' . rawurlencode($value); }
$public = byl_cart_v2_public_config('https://example.invalid/cart/');
check(array_keys($public)===['lazyDrawer','cartUrl','fragmentUrl'],'Public pages contain no private cart fields or nonces');
check($public['fragmentUrl']==='https://example.invalid/cart/?byl_cart_drawer_fragment=1','Fragment is bound to the existing Cart route');
echo "PASS public launcher has no personalized data or nonce\n";
