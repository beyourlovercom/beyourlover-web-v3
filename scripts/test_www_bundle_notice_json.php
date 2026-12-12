<?php
require $argv[2];
class CartFixture {
 public $qty=1; public $discount=false; public $applied=0; public $removed=0;
 function is_empty(){return false;}
 function get_cart(){return [['product_id'=>1,'quantity'=>$this->qty]];}
 function has_discount($code){if($code!=='bundle20off')throw new Exception('coupon changed');return $this->discount;}
 function apply_coupon($code){$this->discount=true;$this->applied++;}
 function remove_coupon($code){$this->discount=false;$this->removed++;}
}
$fixture=(object)['cart'=>new CartFixture()];
function WC(){global $fixture;return $fixture;}
function has_term($cat,$tax,$id){if($cat!=='free-match-bundle'||$tax!=='product_cat')throw new Exception('scope changed');return true;}
function wc_print_notice($msg,$type){echo "NOTICE:".$msg;}
define('REST_REQUEST',$argv[1]==='rest');
function check($cond,$msg){if(!$cond)throw new Exception($msg);}
$c=WC()->cart;
foreach([1,2,2,1] as $qty){
 $prev=$c->discount;$c->qty=$qty;ob_start();apply_bundle_discount_logic();$out=ob_get_clean();
 check($c->discount===($qty>=2),'coupon condition changed');
 if(REST_REQUEST)check($out==='','REST contains direct notice output');
 if(!REST_REQUEST)check(($out!=='')===($prev!==$c->discount),'native transition notice changed');
}
check($c->applied===1 && $c->removed===1,'coupon mutation count');
echo 'PASS '.(REST_REQUEST?'REST clean output':'native notice')." coupon threshold and application/removal preserved\n";
