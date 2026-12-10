(()=>{
'use strict';
const root=document.querySelector('[data-rugos-sf036c]');if(!root)return;
const reduce=matchMedia('(prefers-reduced-motion: reduce)').matches;
// Original R2 clip: use the design's action frame before the first play.
const previewVideo=root.querySelector('.section2 video');
if(previewVideo){
 const previewTime=matchMedia('(max-width: 768px)').matches?20.76:20.84;
 let previewPending=false,started=false;
 const showPreview=()=>{if(started||!previewVideo.paused||!Number.isFinite(previewVideo.duration)||previewVideo.duration<=previewTime)return;previewPending=true;previewVideo.currentTime=previewTime;};
 previewVideo.addEventListener('seeked',()=>{if(previewPending){previewPending=false;previewVideo.removeAttribute('poster');}});
 previewVideo.addEventListener('play',()=>{started=true;previewPending=false;if(Math.abs(previewVideo.currentTime-previewTime)<.8)previewVideo.currentTime=0;},{once:true});
 if(previewVideo.readyState>=1)showPreview();else previewVideo.addEventListener('loadedmetadata',showPreview,{once:true});
}

const heroTitle=root.querySelector('.section1 .txt1');
const fitHeroTitle=()=>{root.style.setProperty('--rugos-page-width',document.documentElement.clientWidth+'px');if(!heroTitle)return;const width=heroTitle.clientWidth;if(!width)return;const lines=[...heroTitle.querySelectorAll('.hero-line')].filter(line=>line.offsetWidth>0);lines.forEach(line=>line.style.transform='none');const widest=Math.max(0,...lines.map(line=>line.offsetWidth));if(!widest)return;const ratio=Math.min(1.3,width/widest);lines.forEach(line=>line.style.transform='scaleX('+ratio+')');};
fitHeroTitle();window.addEventListener('resize',fitHeroTitle,{passive:true});document.fonts?.ready.then(fitHeroTitle);

root.querySelectorAll('.media-carousel').forEach(c=>{
 const track=c.querySelector('.media-carousel__swiper');if(!track)return;
 const slides=[...track.querySelectorAll('.swiper-slide')];if(!slides.length)return;
 const prev=c.querySelector('[data-carousel-prev]'),next=c.querySelector('[data-carousel-next]'),dots=c.querySelector('.media-carousel__pagination');
 const buttons=[],start=i=>slides[i].offsetLeft-slides[0].offsetLeft,max=()=>Math.max(0,track.scrollWidth-track.clientWidth);
 const go=i=>track.scrollTo({left:Math.min(max(),start(i)),behavior:reduce?'auto':'smooth'});
 if(dots){dots.replaceChildren();slides.forEach((_,i)=>{const b=document.createElement('button');b.type='button';b.className='swiper-pagination-bullet';b.setAttribute('aria-label','Show slide '+(i+1));b.addEventListener('click',()=>go(i));dots.appendChild(b);buttons.push(b);});}
 const active=()=>{let idx=0,best=Infinity;slides.forEach((s,i)=>{const d=Math.abs(track.scrollLeft-Math.min(max(),start(i)));if(d<best){idx=i;best=d;}});return idx;};
 const sync=()=>{const i=active();buttons.forEach((b,j)=>{b.classList.toggle('swiper-pagination-bullet-active',i===j);b.setAttribute('aria-current',i===j?'true':'false');});if(prev)prev.disabled=track.scrollLeft<2;if(next)next.disabled=track.scrollLeft>=max()-2;};
 prev?.addEventListener('click',()=>go(Math.max(0,active()-1)));
 next?.addEventListener('click',()=>go(Math.min(slides.length-1,active()+1)));
 track.addEventListener('scroll',sync,{passive:true});window.addEventListener('resize',sync);sync();
});
/* FAQ */
			(function() {
				var root = document.querySelector('[data-rugos-sf036c] #rugos-module');
				if (!root) return;
				var items = root.querySelectorAll('.rugos-acc');

				function setPanel(item, open) {
					var panel = item.querySelector('.rugos-acc__panel');
					var inner = item.querySelector('.rugos-acc__inner');
					var btn = item.querySelector('.rugos-acc__trigger');
					item.classList.toggle('is-open', open);
					btn.setAttribute('aria-expanded', open ? 'true' : 'false');
					panel.style.maxHeight = open ? inner.offsetHeight + 'px' : '0px';
				}

				root.addEventListener('click', function(e) {
					var trigger = e.target.closest('.rugos-acc__trigger');
					if (!trigger || !root.contains(trigger)) return;
					var item = trigger.closest('.rugos-acc');
					var willOpen = !item.classList.contains('is-open');
					items.forEach(function(other) {
						if (other !== item && other.classList.contains('is-open')) setPanel(other, false);
					});
					setPanel(item, willOpen);
				});

				window.addEventListener('resize', function() {
					items.forEach(function(item) {
						if (item.classList.contains('is-open')) {
							var panel = item.querySelector('.rugos-acc__panel');
							var inner = item.querySelector('.rugos-acc__inner');
							panel.style.maxHeight = inner.offsetHeight + 'px';
						}
					});
				});
			})();


const app=root.querySelector('.app-img-swiper');
if(app){const slides=[...app.querySelectorAll('.swiper-slide')];let index=0;const show=i=>{index=(i+slides.length)%slides.length;slides.forEach((s,j)=>s.hidden=j!==index);};
 if(slides.length){show(0);if(!reduce&&slides.length>1){let paused=false;app.addEventListener('pointerenter',()=>paused=true);app.addEventListener('pointerleave',()=>paused=false);setInterval(()=>{if(!paused&&!document.hidden)show(index+1);},3000);}let x=0;app.addEventListener('touchstart',e=>{x=e.changedTouches[0].clientX},{passive:true});app.addEventListener('touchend',e=>{const d=e.changedTouches[0].clientX-x;if(Math.abs(d)>30)show(index+(d<0?1:-1));},{passive:true});}}
})();