<?php
define('ABSPATH', __DIR__);
$GLOBALS['host']=$argv[1]??'https://local.beyourlover.com/';
$GLOBALS['env']=$argv[2]??'staging';
$GLOBALS['hooks']=[];
function home_url($path='/'){return $GLOBALS['host'];}
function wp_get_environment_type(){return $GLOBALS['env'];}
function add_filter($name,$callback,$priority=10,$args=1){$GLOBALS['hooks'][$name]=$callback;}
function add_action($name,$callback,$priority=10,$args=1){$GLOBALS['hooks'][$name]=$callback;}
function wc_add_notice($text,$type){$GLOBALS['notice']=$type;}
class WP_Error{public $code;public function __construct($code='',$msg='',$data=[]){$this->code=$code;}public function add($code,$msg){$this->code=$code;}}
class Request{private $route;public function __construct($route){$this->route=$route;}public function get_route(){return $this->route;}}
require __DIR__.'/byl-local-uat-safety.php';
function check($ok,$label){if(!$ok){fwrite(STDERR,"FAIL ".$label.PHP_EOL);exit(1);}echo "PASS ".$label.PHP_EOL;}
$h=$GLOBALS['hooks'];
if($GLOBALS['host']!=='https://local.beyourlover.com/' || $GLOBALS['env']!=='staging'){
  check(count($h)===0,'non-Local or non-staging has zero hooks');exit(0);
}
check($h['pre_wp_mail'](null)===false,'mail denied');
check($h['pre_wp_mail'](true)===false,'prior success cannot allow mail');
check($h['woocommerce_webhook_should_deliver'](true)===false,'webhook denied');
check($h['woocommerce_available_payment_gateways'](['example'=>true])===[],'payment unavailable');
check($h['pre_http_request'](false,[],'https://example.invalid/')->code==='byl_local_uat_http_denied','WP HTTP denied');
foreach(['/wc/v3/orders','/wc/v2/customers/1','/wc/store/v1/checkout','/wc/store/v1/checkout/123'] as $route){
  check($h['rest_pre_dispatch'](null,null,new Request($route))->code==='byl_local_uat_rest_denied','REST denied '.$route);
}
foreach(['/wc/store/v1/cart','/wc/store/v1/cart/update-item','/wc/store/v1/products'] as $route){
  check($h['rest_pre_dispatch'](null,null,new Request($route))===null,'native cart/product route retained '.$route);
}
$h['woocommerce_checkout_process']();check($GLOBALS['notice']==='error','classic checkout denied');
$e=new WP_Error();$h['woocommerce_after_checkout_validation']([],$e);check($e->code==='byl_local_uat_order_denied','validation fence');
