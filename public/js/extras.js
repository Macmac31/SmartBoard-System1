/* Google Maps finder + online payment button */
(function(){
const css=document.createElement('style');
css.textContent=`#mapbtn{position:fixed;right:24px;bottom:164px;z-index:55;border:0;border-radius:30px;padding:12px 18px;background:#315f53;color:#fff;font:600 14px sans-serif;cursor:pointer}
#mapbox{position:fixed;inset:0;z-index:80;background:#0009;display:grid;place-items:center}#mapbox[hidden]{display:none}
#mapbox>div{width:min(900px,94vw);background:#fff;color:#17251f;border-radius:16px;padding:14px;font-family:sans-serif}
#mapbox form{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px}#mapbox input{flex:1;min-width:180px;padding:10px;border:1px solid #ccc;border-radius:8px}
#mapbox button,#mapbox a{padding:10px 14px;border:0;border-radius:8px;background:#315f53;color:#fff;text-decoration:none;cursor:pointer;margin:0;width:auto}
#mapbox iframe{width:100%;height:65vh;border:0;border-radius:10px}`;
document.head.append(css);
document.body.insertAdjacentHTML('beforeend',`<button id="mapbtn" type="button">📍 Map</button>
<div id="mapbox" hidden><div><form><input aria-label="Place to search" value="boarding house in Mati City, Davao Oriental"><button>Search</button><a target="_blank" rel="noopener">Open in Google Maps</a><button type="button" data-x>Close</button></form><iframe title="Google Map" loading="lazy"></iframe></div></div>`);
const box=document.getElementById('mapbox'),f=box.querySelector('form'),i=f.querySelector('input');
function show(){const q=encodeURIComponent(i.value.trim()||'boarding house in Philippines');
  box.querySelector('iframe').src='https://maps.google.com/maps?q='+q+'&output=embed';
  box.querySelector('a').href='https://www.google.com/maps/search/?api=1&query='+q;}
document.getElementById('mapbtn').onclick=()=>{box.hidden=false;show()};
f.onsubmit=e=>{e.preventDefault();show()};
box.querySelector('[data-x]').onclick=()=>box.hidden=true;

if(typeof api!=='function')return;   // home page: map only
let checked=false;
async function verify(){
  try{const r=await api('POST','/pay/verify',{});
    if(r.added>0){alert('Payment received: ₱'+r.added.toFixed(2));await load();R();}
    else if(location.search.includes('paid=1'))alert('Payment not confirmed yet. Reload in a moment.');
  }catch(e){if(location.search.includes('paid=1'))alert(e.message)}
}
function addPay(){
  const s=document.getElementById('stmt');
  if(!s||!U||U.r!=='tenant')return;
  if(!checked){checked=true;verify()}
  if(document.getElementById('paybtn'))return;
  const t=ten(U.tid),due=t?bill(t,MO).due:0;
  if(due<20)return;
  const b=document.createElement('button');b.id='paybtn';b.type='button';b.textContent='Pay ₱'+due.toFixed(2)+' online';
  b.onclick=async()=>{b.disabled=true;try{location.href=(await api('POST','/pay',{m:MO,a:due})).url}catch(e){alert(e.message);b.disabled=false}};
  s.append(b);
}
new MutationObserver(addPay).observe(document.body,{childList:true,subtree:true});addPay();
})();
