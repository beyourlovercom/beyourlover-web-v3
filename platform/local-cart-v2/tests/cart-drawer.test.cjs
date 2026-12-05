'use strict';
/**
 * Execute the actual Drawer browser JS inside an isolated Node VM with fake
 * Woo Store API responses. No network, browser, Woo orders, payments or DB.
 * This is a state-machine regression, NOT a replacement for real Dev UAT.
 */
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const assert = require('node:assert/strict');

const source = fs.readFileSync(path.join(__dirname, '../assets/cart-drawer.js'), 'utf8');
const events = {};
function domElement() {
  return {
    hidden: false, value: '', textContent: '', innerHTML: '', dataset: {},
    attrs: {},
    classList: {add(){}, remove(){}, toggle(){}, contains(){return false;}},
    setAttribute(k,v){this.attrs[k]=v;},
    removeAttribute(k){delete this.attrs[k];},
    focus(){},
    querySelector(){return null;},
    querySelectorAll(){return [];},
    getClientRects(){return [1];}
  };
}
function fixture(href='https://dev.example.invalid/?byl_cart_drawer_preview=1') {
  const root=domElement();root.hidden=true;
  const keys=[
    '.byl-drawer__panel','[data-drawer-count]','[data-drawer-feedback]',
    '[data-drawer-delivery]','[data-drawer-empty]','[data-drawer-items]',
    '[data-drawer-coupon-section]','[data-drawer-coupon-form]',
    '[data-drawer-active-coupons]','[data-drawer-totals]',
    '[data-drawer-footer]','[data-drawer-footer-total]',
    '[data-drawer-recommendations]','[data-drawer-mobile-recs]',
    '[data-drawer-checkout]','[data-drawer-marketing-slots]'
  ];
  const el=Object.fromEntries(keys.map(k=>[k,domElement()]));
  el['[data-drawer-recommendations]'].innerHTML='<div class="byl-drawer__rec">Demo</div>';
  const input=domElement();
  el['[data-drawer-coupon-form]'].querySelector=()=>input;
  el['[data-drawer-coupon-form]'].addEventListener=(kind,fn)=>{events['coupon.'+kind]=fn;};
  root.querySelector=selector=>el[selector]||null;
  root.addEventListener=(kind,fn)=>{events['root.'+kind]=fn;};
  const document={
    activeElement:domElement(),
    documentElement:domElement(),
    querySelector:selector=>selector==='[data-byl-cart-drawer]'?root:null,
    querySelectorAll:()=>[],
    addEventListener:(kind,fn)=>{events['document.'+kind]=fn;}
  };
  const window={
    BYLCartDrawerPreview:{
      cartApi:'https://dev.example.invalid/wp-json/wc/store/v1/cart',
      cartUrl:'https://dev.example.invalid/cart/',
      checkoutUrl:'https://dev.example.invalid/checkout/',
      nonce:'synthetic-nonce',giftEnabled:'',marketingEnabled:''
    },
    location:{href},
    setTimeout,clearTimeout
  };
  return {root,el,input,document,window};
}
function makeCart(q=1,coupons=[]) {
  const amount=q*5999;
  return {
    items:q?[{key:'line-one',id:71,name:'Safe Product',quantity:q,permalink:'javascript:alert(1)',
      quantity_limits:{minimum:1,maximum:9,editable:true},variation:[],images:[],
      prices:{price:'5999',regular_price:'5999'},totals:{line_total:String(amount)}}]:[],
    coupons:coupons.map(code=>({code})),
    shipping_address:{country:'US',state:'CA',postcode:'90001',city:'Los Angeles',address_1:'123 Test Street'},
    has_calculated_shipping:true,
    shipping_rates:[],
    totals:{currency_code:'USD',currency_minor_unit:2,total_items:String(amount),
      total_discount:'0',total_shipping:'0',total_price:String(amount)}
  };
}
async function waitFor(test,ms=2500) {
  const start=Date.now();
  while(Date.now()-start<ms) {
    if(test())return;
    await new Promise(resolve=>setTimeout(resolve,10));
  }
  throw new Error('Timed out waiting for mocked Woo Cart operation');
}
function qtyClick(row,delta) {
  const qtyBtn={dataset:{drawerQty:String(delta)},closest(sel){
    return sel==='[data-drawer-qty]'?this:sel==='[data-drawer-key]'?row:null;
  }};
  events['root.click']({target:qtyBtn});
}
async function main() {
  const {root,el,input,document,window}=fixture();
  let server=makeCart(),failNextUpdate=true,failAfterCommit=false;
  const calls=[];
  const fetch=async(url,init={})=>{
    const endpoint=new URL(url).pathname.split('/').pop();
    const method=init.method||'GET';
    const body=init.body?JSON.parse(init.body):{};
    calls.push({endpoint,method,body});
    if(method==='POST'&&endpoint==='apply-coupon'){
      if(body.code==='BAD')return {ok:false,headers:{get(){return null;}},json:async()=>({message:'Coupon &quot;BAD&quot; is invalid'})};
      server=makeCart(server.items[0]?.quantity||0,[body.code]);
    }else if(method==='POST'&&endpoint==='update-item'){
      if(failNextUpdate){failNextUpdate=false;return {ok:false,headers:{get(){return null;}},json:async()=>({message:'Quantity rejected by Woo'})};}
      server=makeCart(Number(body.quantity),server.coupons.map(c=>c.code));
      if(failAfterCommit){failAfterCommit=false;throw Error('Network interrupted after Woo commit');}
    }
    return {ok:true,headers:{get(){return null;}},json:async()=>structuredClone(server)};
  };
  const context=vm.createContext({window,document,fetch,URL,Intl,Math,Number,String,
    Promise,Set,Map,Array,Object,Error,setTimeout,clearTimeout,console});
  vm.runInContext(source,context,{filename:'cart-drawer.js'});
  await waitFor(()=>window.BYL_Cart_Drawer_Preview && el['[data-drawer-items]'].innerHTML.includes('Safe Product'));
  assert.equal(root.hidden,false,'explicit preview must open the Drawer');
  assert.equal(el['[data-drawer-marketing-slots]'].hidden,true,
    'marketing slots remain OFF with no visible markup/advertisements');
  assert.ok(!el['[data-drawer-items]'].innerHTML.includes('href="javascript:'),'unsafe Woo product permalink scheme must be rejected');
  assert.ok(!el['[data-drawer-items]'].innerHTML.includes('<img '),'empty Woo thumbnail must not trigger homepage image requests');
  assert.ok(el['[data-drawer-items]'].innerHTML.includes('https://dev.example.invalid/cart/'),'unsafe href falls back to cart URL');
  assert.equal(el['[data-drawer-footer-total]'].textContent,'$59.99','the server Woo total remains a numeric estimate');
  assert.ok(el['[data-drawer-totals]'].innerHTML.includes('$59.99'),'the Woo-authoritative item subtotal stays visible');
  assert.match(el['[data-drawer-delivery]'].textContent,/Estimated shipping shown/,
    'no fabricated free shipping when Woo returns no rates');
  server.shipping_address={country:'US',state:'CA',postcode:'90001',city:'Los Angeles',address_1:'123 Test Street'};
  server.has_calculated_shipping=true;
  server.shipping_rates=[{shipping_rates:[
    {rate_id:'flat_rate:1',selected:false},
    {rate_id:'free_shipping:2',selected:true}
  ]}];
  await window.BYL_Cart_Drawer_Preview.refresh();
  assert.match(el['[data-drawer-delivery]'].textContent,/Free shipping confirmed/,
    'free shipping claim only after selected Woo confirmed free rate');
  server.shipping_rates[0].shipping_rates[0].selected=true;
  server.shipping_rates[0].shipping_rates[1].selected=false;
  await window.BYL_Cart_Drawer_Preview.refresh();
  assert.match(el['[data-drawer-delivery]'].textContent,/Free shipping available/,
    'eligible but non-selected free shipping rate must not claim applied');
  server.shipping_rates=[];
  await window.BYL_Cart_Drawer_Preview.refresh();

  // Invalid coupon stays in form. A subsequent successful request still works.
  input.value='BAD';
  events['coupon.submit']({preventDefault(){}});
  await waitFor(()=>el['[data-drawer-feedback]'].textContent==='Coupon "BAD" is invalid');
  assert.equal(input.value,'BAD','failed coupon not silently cleared');
  assert.ok(!el['[data-drawer-feedback]'].textContent.includes('&quot;'),
    'WordPress/Woo entity-encoded feedback should be rendered naturally without HTML markup');
  input.value='GOOD';
  events['coupon.submit']({preventDefault(){}});
  await waitFor(()=>el['[data-drawer-active-coupons]'].innerHTML.includes('GOOD'));
  assert.equal(input.value,'','accepted coupon cleared');
  assert.equal(server.coupons[0].code,'GOOD');
  const beforeSecondCoupon=calls.filter(c=>c.endpoint==='apply-coupon').length;
  input.value='SECOND';
  events['coupon.submit']({preventDefault(){}});
  assert.match(el['[data-drawer-feedback]'].textContent,/Only one promo code/);
  assert.equal(calls.filter(c=>c.endpoint==='apply-coupon').length,beforeSecondCoupon,
    'second coupon must not reach Woo API while first one is applied');
  assert.equal(input.value,'SECOND','unapplied second promo stays editable');

  // API rejects first optimistic quantity change -> restore Woo response.
  const label=domElement(),row={dataset:{drawerKey:'line-one'},querySelector:()=>label};
  qtyClick(row,1);
  assert.equal(label.textContent,'2','quantity uses a short debounce for two rapid taps');
  const checkout=el['[data-drawer-checkout]'];
  assert.equal(checkout.attrs['aria-disabled'],'true','pending quantity must disable checkout');
  assert.equal(checkout.attrs.href,undefined,'pending checkout has no navigation href');
  let checkoutPrevented=false;
  events['root.click']({target:{closest:s=>s==='[data-drawer-checkout]'?checkout:null},preventDefault(){checkoutPrevented=true;}});
  assert.equal(checkoutPrevented,true,'checkout must not navigate before Woo confirms');
  const removeBefore=calls.filter(c=>c.endpoint==='remove-item').length;
  events['root.click']({target:{closest:s=>s==='[data-drawer-remove]'?{closest:()=>row}:null}});
  assert.equal(calls.filter(c=>c.endpoint==='remove-item').length,removeBefore,'remove cannot conflict with pending quantity');
  await waitFor(()=>el['[data-drawer-feedback]'].textContent==='Quantity rejected by Woo',3500);
  assert.equal(server.items[0].quantity,1,'server quantity stayed unchanged on rejection');
  assert.ok(el['[data-drawer-items]'].innerHTML.includes('<span aria-live="off">1</span>'),
    'rejected optimistic quantity must visibly rollback to last Woo-confirmed 1');

  // Retry succeeds; rapid 2 taps submit ONE +2 request, not two stale state requests.
  qtyClick(row,1);qtyClick(row,1);
  assert.equal(label.textContent,'3');
  await waitFor(()=>server.items[0].quantity===3,3500);
  assert.equal(calls.filter(c=>c.endpoint==='update-item').length,2,
    'one rejected update + one coalesced success');
  assert.equal(el['[data-drawer-footer-total]'].textContent,'$179.97',
    'Woo order total is shown as an estimate before shipping confirmation');
  assert.ok(el['[data-drawer-totals]'].innerHTML.includes('$179.97'),'quantity subtotal still uses Woo result');

  await waitFor(()=>checkout.attrs.href===window.BYLCartDrawerPreview.checkoutUrl);
  assert.equal(checkout.attrs['aria-disabled'],undefined,'checkout restored after authoritative response');

  // Woo quantity steps and applicable fee/tax lines remain authoritative.
  server=makeCart(2, ['GOOD']);
  server.items[0].quantity_limits.multiple_of=2;
  server.totals.total_fees='500';server.totals.total_tax='900';
  server.totals.total_price=String(2*5999+500+900);
  await window.BYL_Cart_Drawer_Preview.refresh();
  assert.match(el['[data-drawer-totals]'].innerHTML,/Fees/);
  assert.match(el['[data-drawer-totals]'].innerHTML,/Tax/);
  const oldGetCount=calls.filter(c=>c.method==='GET').length;
  failAfterCommit=true;
  qtyClick(row,1);
  assert.equal(label.textContent,'4','Woo step of two is respected');
  await waitFor(()=>el['[data-drawer-feedback]'].textContent==='Network interrupted after Woo commit',3500);
  assert.equal(server.items[0].quantity,4,'Woo accepted mutation before network error');
  assert.ok(calls.filter(c=>c.method==='GET').length>oldGetCount,'ambiguous mutation requires fresh GET');
  assert.match(el['[data-drawer-items]'].innerHTML,/<span aria-live="off">4<\/span>/);
  await waitFor(()=>checkout.attrs.href===window.BYLCartDrawerPreview.checkoutUrl);

  // Escape works globally, including after focus vanishes during a rerender.
  events['document.keydown']({key:'Escape',preventDefault(){}});
  assert.equal(root.hidden,true);
  assert.ok(!calls.some(c=>/checkout|place-order|payment/i.test(c.endpoint)),
    'state test must never call Checkout mutations');

  // Normal Dev pages must not auto-open or make a Store API request.
  // Clicking the existing header cart icon should open the Drawer instead of
  // navigating to the legacy /cart/ fallback.
  const normal=fixture('https://dev.example.invalid/');
  const beforeNormalCalls=calls.length;
  vm.runInContext(source,vm.createContext({window:normal.window,
    document:normal.document,fetch,URL,Intl,Math,Number,String,
    Promise,Set,Map,Array,Object,Error,setTimeout,clearTimeout,console}),
    {filename:'cart-drawer-normal-dev.js'});
  assert.equal(normal.root.hidden,true,'normal Dev Drawer starts closed');
  assert.equal(calls.length,beforeNormalCalls,'normal page must not fetch cart until opened');
  let prevented=false;
  const headerLink={href:'https://dev.example.invalid/cart/',target:'',
    hasAttribute:()=>false,matches:s=>s.includes('a.byl-shell-cart')};
  events['document.click']({
    target:{closest:s=>s==='a[href]'?headerLink:null},
    preventDefault(){prevented=true;}
  });
  await waitFor(()=>normal.el['[data-drawer-items]'].innerHTML.includes('Safe Product'));
  assert.equal(prevented,true,'header cart click must prevent /cart/ navigation');
  assert.equal(normal.root.hidden,false,'header cart click must open Drawer');
  assert.ok(calls.length>beforeNormalCalls,'opening Drawer fetches Woo-authoritative cart');
  events['document.keydown']({key:'Escape',preventDefault(){}});
  assert.equal(normal.root.hidden,true,'Escape closes normal Dev Drawer');

  // The real /cart/ route defaults to Drawer, but the native full-cart query
  // must remain a working manual recovery page even with scripts enabled.
  const onCart=fixture('https://dev.example.invalid/cart/');
  vm.runInContext(source,vm.createContext({window:onCart.window,
    document:onCart.document,fetch,URL,Intl,Math,Number,String,
    Promise,Set,Map,Array,Object,Error,setTimeout,clearTimeout,console}));
  await waitFor(()=>onCart.root.hidden===false);
  assert.equal(onCart.root.hidden,false,'/cart/ defaults to Drawer');
  const fallback=fixture('https://dev.example.invalid/cart/?byl_native_cart=1');
  vm.runInContext(source,vm.createContext({window:fallback.window,
    document:fallback.document,fetch,URL,Intl,Math,Number,String,
    Promise,Set,Map,Array,Object,Error,setTimeout,clearTimeout,console}));
  assert.equal(fallback.root.hidden,true,'native full-cart bypass keeps original page');
  let intercepted=false;
  const mutationLink={href:'https://dev.example.invalid/cart/?add-to-cart=71',
    target:'',hasAttribute:()=>false,matches:()=>false};
  events['document.click']({target:{closest:s=>s==='a[href]'?mutationLink:null},
    preventDefault(){intercepted=true;}});
  assert.equal(intercepted,false,'add-to-cart links must remain native');
  const plainCartLink={href:'https://dev.example.invalid/cart/',
    target:'',hasAttribute:()=>false,matches:()=>false};
  events['document.click']({ctrlKey:true,target:{closest:s=>s==='a[href]'?plainCartLink:null},
    preventDefault(){intercepted=true;}});
  assert.equal(intercepted,false,'modified click must preserve browser navigation');

  // Direct route seeds the real Woo response once; no duplicate initial GET.
  const seeded=fixture('https://dev.example.invalid/cart/');
  seeded.window.BYLCartDrawerPreview.directPage='1';
  seeded.window.BYLCartDrawerPreview.initialCart=makeCart(2);
  seeded.window.BYLCartDrawerPreview.restNonce='test-rest-nonce';
  const beforeSeed=calls.length;
  vm.runInContext(source,vm.createContext({window:seeded.window,document:seeded.document,fetch,URL,Intl,Math,Number,String,Promise,Set,Map,Array,Object,Error,setTimeout,clearTimeout,console}));
  assert.equal(seeded.root.hidden,false);
  assert.match(seeded.el['[data-drawer-items]'].innerHTML,/Safe Product/);
  assert.equal(seeded.el['[data-drawer-footer-total]'].textContent,'$119.98');
  assert.equal(calls.length,beforeSeed,'seeded direct Cart must avoid duplicate initial GET');
  // Direct route with no server snapshot must still open the new template
  // and obtain exactly one authoritative GET before enabling Checkout.
  const unseeded=fixture('https://dev.example.invalid/cart/');
  unseeded.window.BYLCartDrawerPreview.directPage='1';
  unseeded.window.BYLCartDrawerPreview.initialCart=null;
  const beforeUnseeded=calls.length;
  vm.runInContext(source,vm.createContext({window:unseeded.window,
    document:unseeded.document,fetch,URL,Intl,Math,Number,String,
    Promise,Set,Map,Array,Object,Error,setTimeout,clearTimeout,console}));
  assert.equal(unseeded.root.hidden,false,'unseeded direct Cart must still open');
  assert.equal(unseeded.el['[data-drawer-checkout]'].attrs.href,undefined,'checkout waits for the real Woo response');
  await waitFor(()=>unseeded.el['[data-drawer-checkout]'].attrs.href===unseeded.window.BYLCartDrawerPreview.checkoutUrl);
  assert.match(unseeded.el['[data-drawer-items]'].innerHTML,/Safe Product/);
  assert.equal(calls.length,beforeUnseeded+1,'unseeded direct Cart issues exactly one GET');
  assert.equal(calls[beforeUnseeded].method,'GET');
  const failedTemplate=fixture('https://dev.example.invalid/cart/');
  failedTemplate.window.BYLCartDrawerPreview.directPage='';
  vm.runInContext(source,vm.createContext({window:failedTemplate.window,document:failedTemplate.document,fetch,URL,Intl,Math,Number,String,Promise,Set,Map,Array,Object,Error,setTimeout,clearTimeout,console}));
  assert.equal(failedTemplate.root.hidden,true,'native template fallback cannot auto-open an invalid direct route');

  // Cached ordinary pages contain no personalized markup or nonce. The
  // on-demand response must be private, same-origin and Woo-authoritative.
  function lazyFixture() {
    const f=fixture('https://dev.example.invalid/product/');
    const privateConfig={...f.window.BYLCartDrawerPreview,directPage:false,
      initialCart:makeCart(2),restNonce:'fresh-private-rest-nonce'};
    f.window.BYLCartDrawerPreview={lazyDrawer:'1',cartUrl:privateConfig.cartUrl,
      fragmentUrl:privateConfig.cartUrl+'?byl_cart_drawer_fragment=1'};
    let mounted=false;
    f.root.matches=s=>s==='[data-byl-cart-drawer]';
    f.document.querySelector=s=>s==='[data-byl-cart-drawer]'&&mounted?f.root:null;
    f.document.createElement=tag=>{
      assert.equal(tag,'template');
      return {innerHTML:'',content:{firstElementChild:f.root,childElementCount:1}};
    };
    f.document.body={appendChild(root){assert.equal(root,f.root);mounted=true;}};
    const navigations=[];
    f.window.location.assign=url=>navigations.push(url);
    return {...f,privateConfig,navigations};
  }
  const lazy=lazyFixture(),lazyCalls=[];
  const fragmentFetch=async(url,init)=>{
    lazyCalls.push({url,init});
    assert.equal(new URL(url).pathname,'/cart/');
    assert.equal(init.credentials,'same-origin');
    assert.equal(init.cache,'no-store');
    assert.equal(init.headers['X-BYL-Cart-Fragment'],'1');
    return {ok:true,redirected:false,headers:{get(k){return k==='Content-Type'?'application/json':k==='Cache-Control'?'private, no-store, max-age=0':null;}},
      json:async()=>({html:'<div data-byl-cart-drawer></div>',config:lazy.privateConfig})};
  };
  const lazyContext=vm.createContext({window:lazy.window,document:lazy.document,fetch:fragmentFetch,URL,Intl,Math,Number,String,Promise,Set,Map,Array,Object,Error,setTimeout,clearTimeout,console});
  vm.runInContext(source,lazyContext);
  assert.equal(lazyCalls.length,0,'cacheable page never prefetches session data');
  assert.equal(lazy.window.BYL_Cart_Drawer_Preview,undefined);
  const clickLazy=()=>events['document.click']({target:{closest:s=>s==='a[href]'?headerLink:null},preventDefault(){}});
  clickLazy();clickLazy();
  await waitFor(()=>lazy.window.BYL_Cart_Drawer_Preview&&lazy.root.hidden===false);
  assert.equal(lazyCalls.length,1,'rapid open uses one private fragment request, no initial Store API duplicate');
  assert.equal(lazy.el['[data-drawer-footer-total]'].textContent,'$119.98');
  assert.equal(lazy.navigations.length,0);
  assert.equal(lazy.window.BYLCartDrawerPreview.nonce,undefined,'public config not replaced by private data');
  // Refuse a response that has lost the no-store protection.
  const badLazy=lazyFixture();
  vm.runInContext(source,vm.createContext({window:badLazy.window,document:badLazy.document,
    fetch:async()=>({ok:true,redirected:false,headers:{get(k){return k==='Content-Type'?'application/json':'public, max-age=60';}},
    json:async()=>({html:'<div data-byl-cart-drawer></div>',config:badLazy.privateConfig})}),
    URL,Intl,Math,Number,String,Promise,Set,Map,Array,Object,Error,setTimeout,clearTimeout,console}));
  clickLazy();
  await waitFor(()=>badLazy.navigations.length===1);
  assert.equal(badLazy.navigations[0],badLazy.privateConfig.cartUrl);
  assert.equal(badLazy.window.BYL_Cart_Drawer_Preview,undefined);
  // Empty authoritative Cart renders the empty view rather than a checkout CTA.
  const empty=fixture('https://dev.example.invalid/cart/');
  empty.window.BYLCartDrawerPreview.directPage='1';
  empty.window.BYLCartDrawerPreview.initialCart=makeCart(0);
  const beforeEmpty=calls.length;
  vm.runInContext(source,vm.createContext({window:empty.window,document:empty.document,fetch,URL,Intl,Math,Number,String,Promise,Set,Map,Array,Object,Error,setTimeout,clearTimeout,console}));
  assert.equal(empty.el['[data-drawer-empty]'].hidden,false);
  assert.equal(empty.el['[data-drawer-footer]'].hidden,true);
  assert.equal(calls.length,beforeEmpty,'empty snapshot remains authoritative without duplicate request');

  // Explicitly active Free Gift remains a hard stop, not a way to launch gifts.
  const forbidden=fixture();
  forbidden.window.BYLCartDrawerPreview.giftEnabled=true;
  vm.runInContext(source,vm.createContext({window:forbidden.window,
    document:forbidden.document,fetch,URL,Intl,Math,Number,String,
    Promise,Set,Map,Array,Object,Error,setTimeout,clearTimeout,console}),
    {filename:'cart-drawer-gift-off-gate.js'});
  assert.equal(forbidden.root.hidden,true,'gift-enabled configuration must fail closed');
  assert.equal(forbidden.window.BYL_Cart_Drawer_Preview,undefined,
    'unapproved gift config must not expose an active Drawer');

  console.log('PASS Drawer Woo mocked runtime: explicit preview auto-open, normal Dev closed until header click, gift guard, safe href, coupon fail/retry, qty rollback, debounce, totals, Escape, no payments');
}
main().catch(error=>{console.error(error);process.exitCode=1;});
