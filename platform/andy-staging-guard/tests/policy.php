<?php
// Isolated policy tests only: no WordPress boot, database, credentials or network.
$base = sys_get_temp_dir() . '/andy-guard-test-' . bin2hex(random_bytes(8));
$production = in_array('--production', $argv, true);
$root = $base . ($production ? '/www.beyourlover.com/public_html' : '/local.beyourlover.com/public_html');
mkdir($root, 0700, true);
define('ABSPATH', $root . '/');
define('WP_HOME', 'https://local.beyourlover.com');
define('WP_SITEURL', WP_HOME);
define('WP_ENVIRONMENT_TYPE', 'staging');
define('DISABLE_WP_CRON', true);
define('WP_HTTP_BLOCK_EXTERNAL', true);
define('WP_CACHE', false);
$locked = in_array('--locked', $argv, true);
define('ANDY_STAGING_GUARD_RELEASED', true);
define('ANDY_STAGING_EGRESS_VERIFIED', !$locked);
define('ANDY_STAGING_ACCESS_VERIFIED', true);
register_shutdown_function(static function() use ($root, $base) {
    rmdir($root); rmdir(dirname($root)); rmdir($base);
});
$GLOBALS['hooks'] = [];
function add_filter($tag, $callback, $priority=10, $args=1) { $GLOBALS['hooks'][$tag] = $callback; }
function add_action($tag, $callback, $priority=10, $args=1) { add_filter($tag,$callback,$priority,$args); }
function status_header($status) { echo "STATUS=$status\n"; }
function is_user_logged_in() { return false; }
class WP_Error {
    public $code;
    public function __construct($code, $message, $data=[]) { $this->code=$code; }
}
class WC_Order {
    public $id, $meta=[], $method='andy_staging_test', $needs=true, $paid=false;
    public function __construct($id=0) { $this->id=$id; }
    public function get_id() { return $this->id; }
    public function get_meta($key,$single=true) { return $this->meta[$key] ?? ''; }
    public function update_meta_data($key,$val) { $this->meta[$key]=$val; }
    public function get_payment_method() { return $this->method; }
    public function needs_payment() { return $this->needs; }
    public function payment_complete($reference) { $this->paid=true; }
}
class WC_Payment_Gateway {
    public $id,$method_title,$method_description,$title,$description,$enabled,$has_fields,$supports;
    public function get_return_url($order) { return WP_HOME.'/test-order'; }
}
function wc_get_order($id) { return $GLOBALS['order']; }
function WC() { return (object)['cart'=>null]; }
class Guard_Request {
    private $route;
    public function __construct($route){$this->route=$route;}
    public function get_route(){return $this->route;}
}
require dirname(__DIR__).'/andy-staging-guard.php';
if ($production) {
    if (Andy_Staging_Guard::target() || $GLOBALS['hooks']) { fwrite(STDERR,"FAIL production inertness\n"); exit(1); }
    echo "PRODUCTION_INERT_PASS\n"; exit(0);
}
if ($locked) { fwrite(STDERR,"FAIL: unlocked without egress verification\n"); exit(1); }
$n=0;
function check($ok,$label) {
    if (!$ok) { fwrite(STDERR,"FAIL $label\n"); exit(1); }
    echo "PASS $label\n"; $GLOBALS['n']++;
}
check(Andy_Staging_Guard::target(),'local root');
check(Andy_Staging_Guard::configured(),'staging configuration');
check(Andy_Staging_Guard::released(),'verified release flags');
check(Andy_Staging_Guard::plugins(['woocommerce/woocommerce.php','airwallex/x.php','stripe/x.php','paypal/x.php','wp-mail-smtp-pro/x.php','advanced-media-offloader/x.php','unknown/x.php']) === ['woocommerce/woocommerce.php'],'unsafe plugins excluded');
check(Andy_Staging_Guard::block_http(false,[],'https://example.invalid') instanceof WP_Error,'HTTP blocked (no network)');
check(Andy_Staging_Guard::block_mail(null,[]) === false,'mail blocked (no send)');
check(Andy_Staging_Guard::rest(null,null,new Guard_Request('/wc/v3/orders')) instanceof WP_Error,'integration API blocked');
check(Andy_Staging_Guard::rest(null,null,new Guard_Request('/wc/store/v1/checkout')) instanceof WP_Error,'unverified Blocks checkout blocked');
check(Andy_Staging_Guard::rest(null,null,new Guard_Request('/wc/store/v1/cart')) === null,'cart API preserved');
check(Andy_Staging_Guard::rest(null,null,new Guard_Request('/wp/v2/users')) instanceof WP_Error,'public REST blocked');
check(Andy_Staging_Guard::gateway_classes(['LiveGateway']) === ['Andy_Staging_Test_Payment'],'only test gateway class');
check(array_keys(Andy_Staging_Guard::available_gateways(['stripe'=>1,'andy_staging_test'=>2])) === ['andy_staging_test'],'only test gateway available');
$g=new Andy_Staging_Test_Payment();
$GLOBALS['order']=new WC_Order(99);
Andy_Staging_Guard::mark_new_order($GLOBALS['order']);
check(!$GLOBALS['order']->meta,'cloned existing order not marked');
check($g->process_payment(99)['result']==='failure' && !$GLOBALS['order']->paid,'cloned order refused');
$GLOBALS['order']=new WC_Order();
Andy_Staging_Guard::mark_new_order($GLOBALS['order']);
$GLOBALS['order']->id=100;
check(Andy_Staging_Guard::is_test_order($GLOBALS['order']),'new test order marked');
$GLOBALS['order']->method='stripe';
check($g->process_payment(100)['result']==='failure','live method refused');
$GLOBALS['order']->method='andy_staging_test';
$GLOBALS['order']->needs=false;
check($g->process_payment(100)['result']==='failure','already paid order refused');
$GLOBALS['order']->needs=true;
check($g->process_payment(100)['result']==='success' && $GLOBALS['order']->paid,'simulated payment on mock object only');
try { Andy_Staging_Guard::abort_scheduled_action(); check(false,'scheduled action'); }
catch (RuntimeException $e) { check(true,'scheduled action refused'); }
check(isset($GLOBALS['hooks']['woocommerce_webhook_should_deliver'],$GLOBALS['hooks']['pre_wp_mail'],$GLOBALS['hooks']['pre_http_request'],$GLOBALS['hooks']['wp_robots']), 'guard hooks registered');
echo "ISOLATED_PASS=$n\n";
