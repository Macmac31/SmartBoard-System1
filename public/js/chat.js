(function(){
  const el=(t,css,text)=>{const e=document.createElement(t);e.style.cssText=css||'';if(text)e.textContent=text;return e};
  const btn=el('button','position:fixed;right:24px;bottom:96px;z-index:60;background:#315f53;color:#fff;border:0;border-radius:30px;padding:13px 18px;cursor:pointer','Ask AI');
  const box=el('div','position:fixed;right:24px;bottom:152px;z-index:60;width:min(340px,calc(100vw - 48px));height:min(420px,60vh);display:none;flex-direction:column;background:#fff;color:#17251f;border:1px solid #ccd5d0;border-radius:14px;box-shadow:0 12px 40px #0003');
  const log=el('div','flex:1;overflow:auto;padding:12px;font-size:13px');
  const form=el('form','display:flex;gap:6px;padding:10px;border-top:1px solid #ccd5d0');
  const input=el('input','flex:1;min-width:0;padding:8px;border:1px solid #ccd5d0;border-radius:8px;background:#fff;color:#17251f');
  input.placeholder='Ask about rooms or payments';input.maxLength=1000;
  const send=el('button','background:#315f53;color:#fff;border:0;border-radius:8px;padding:8px 12px','Send');
  const say=(text,mine)=>{const m=el('div','white-space:pre-wrap;margin:6px 0;padding:8px 10px;border-radius:10px;background:'+(mine?'#dcebe4':'#f1f3f2'),text);log.append(m);log.scrollTop=log.scrollHeight;return m};
  form.append(input,send);box.append(log,form);document.body.append(box,btn);
  let owner=null;
  btn.onclick=()=>{box.style.display=box.style.display=='none'?'flex':'none';input.focus()};
  form.onsubmit=async e=>{e.preventDefault();const q=input.value.trim();if(!q||send.disabled)return;input.value='';say(q,true);const m=say('Thinking...');send.disabled=true;
    try{m.textContent=(await api('POST','/chat',{message:q})).reply}catch(x){m.textContent=x.message}send.disabled=false;log.scrollTop=log.scrollHeight};
  // show only when signed in, and clear the window when the account changes
  setInterval(()=>{const id=U?U.id:null;btn.hidden=!id;if(id!==owner){owner=id;log.textContent='';box.style.display='none'}},500);
})();
