(function(){
const css=document.createElement('style');
css.textContent=`
#ai{--ac:var(--forest,#315f53);--bg:#fff;--fg:#17251f;--soft:#f2f5f3;--line:#e1e7e4;font-family:'DM Sans',system-ui,sans-serif}
html[data-theme=dark] #ai{--bg:#18201d;--fg:#eef3f0;--soft:#232d29;--line:#33403a}
#ai [hidden]{display:none!important}
#ai button{font:inherit;cursor:pointer;box-shadow:none;margin:0}
#ai .fab{position:fixed;right:24px;bottom:96px;z-index:60;width:56px;height:56px;border-radius:50%;border:0;padding:0;background:var(--ac);color:#fff;display:grid;place-items:center;box-shadow:0 8px 24px #0004}
#ai .win{position:fixed;right:24px;bottom:164px;z-index:60;width:min(370px,calc(100vw - 32px));height:min(520px,calc(100vh - 190px));display:flex;flex-direction:column;overflow:hidden;background:var(--bg);color:var(--fg);border:1px solid var(--line);border-radius:18px;box-shadow:0 20px 60px #0004;animation:aiIn .2s ease}
@keyframes aiIn{from{opacity:0;transform:translateY(10px)}}
#ai header{display:flex;align-items:center;justify-content:space-between;padding:14px 16px;background:var(--ac);color:#fff}
#ai header b{display:block;font-size:14px}#ai header small{font-size:11px;opacity:.8}
#ai header button{background:none;border:0;color:#fff;font-size:22px;padding:0 4px}
#ai .log{flex:1;overflow-y:auto;padding:14px;display:flex;flex-direction:column;gap:10px;font-size:13px;line-height:1.5}
#ai .msg{max-width:85%;padding:9px 13px;border-radius:14px;white-space:pre-wrap;overflow-wrap:anywhere;background:var(--soft);align-self:flex-start;border-bottom-left-radius:4px}
#ai .me{background:var(--ac);color:#fff;align-self:flex-end;border-radius:14px 14px 4px 14px}
#ai .wait{opacity:.6;animation:aiP 1s infinite alternate}@keyframes aiP{to{opacity:.25}}
#ai .chips{display:flex;flex-wrap:wrap;gap:6px}
#ai .chips button{background:var(--bg);color:var(--fg);border:1px solid var(--line);border-radius:20px;padding:6px 11px;font-size:12px}
#ai form{display:flex;flex-direction:row;gap:8px;padding:12px;margin:0;border-top:1px solid var(--line)}
#ai input{flex:1;min-width:0;margin:0;padding:10px 14px;border:1px solid var(--line);border-radius:22px;background:var(--soft);color:var(--fg);font:inherit;font-size:13px}
#ai form button{background:var(--ac);color:#fff;border:0;border-radius:22px;padding:0 16px;font-size:13px}
#ai form button:disabled{opacity:.5}
@media print{#ai{display:none}}`;
document.head.appendChild(css);
const root=document.createElement('div');root.id='ai';root.hidden=true;
root.innerHTML=`<div class="win" role="dialog" aria-label="SmartBoard Assistant" hidden><header><div><b>SmartBoard Assistant</b><small>Powered by Gemini AI</small></div><button type="button" aria-label="Close chat">&times;</button></header><div class="log" aria-live="polite"></div><form><input maxlength="1000" placeholder="Type your question..." aria-label="Your question"><button>Send</button></form></div>
<button type="button" class="fab" aria-label="Open AI assistant"><svg width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linejoin="round"><path d="M10 4l1.8 5.2L17 11l-5.2 1.8L10 18l-1.8-5.2L3 11l5.2-1.8z" fill="currentColor"/><path d="M18 3v5M15.5 5.5h5M18 16v4M16 18h4"/></svg></button>`;
document.body.appendChild(root);
const $$=s=>root.querySelector(s),win=$$('.win'),log=$$('.log'),form=$$('form'),input=$$('input'),send=$$('form button');
let owner=null,busy=false;
const say=(text,cls)=>{const m=document.createElement('div');m.className='msg '+(cls||'');m.textContent=text;log.append(m);log.scrollTop=log.scrollHeight;return m};
async function ask(q){
  q=q.trim();if(!q||busy)return;busy=send.disabled=true;input.value='';log.querySelector('.chips')?.remove();
  say(q,'me');const m=say('Typing...','wait'),who=owner;
  try{const r=await api('POST','/chat',{message:q});if(who===owner)m.textContent=r.reply.replace(/\*\*/g,'')}catch(x){m.textContent=x.message}
  m.classList.remove('wait');busy=send.disabled=false;log.scrollTop=log.scrollHeight;
}
function welcome(){
  log.textContent='';say('Hi '+((U.n||'').split(' ')[0])+'! How can I help you today?');
  const c=document.createElement('div');c.className='chips';
  (U.r==='tenant'?['What is my room rent?','Show my recent payments','What are the utility rates?']:['Which rooms are vacant?','What are the current rates?','How many tenants do we have?']).forEach(t=>{const b=document.createElement('button');b.type='button';b.textContent=t;b.onclick=()=>ask(t);c.append(b)});
  log.append(c);
}
$$('.fab').onclick=()=>{win.hidden=!win.hidden;if(!win.hidden)input.focus()};
$$('header button').onclick=()=>win.hidden=true;
form.onsubmit=e=>{e.preventDefault();ask(input.value)};
setInterval(()=>{const id=U?U.id:null;root.hidden=!id;if(id!==owner){owner=id;win.hidden=true;if(id)welcome()}},500);
})();