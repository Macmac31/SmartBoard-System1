// CONTROLLER: reacts to clicks and forms, calls the model/API, then redraws the view. Also starts the app.
function applyAdv(tid,m){go(async()=>{let a=rnd(Math.min(bill(ten(tid),m).due,bal(tid,'adv')));if(a>0)await api('POST','/payments',{tid,m,a,d:today(),t:'apply'})}).then(()=>stmt(tid,m))}
function checkout(id){let dep=bal(id,'dep'),x=prompt(`Deposit held: ${P(dep)}\nAmount to deduct (damages, unpaid bills):`,'0');if(x===null)return;x=+x||0;if(x<0||x>dep)return alert('Deduction must be between 0 and the deposit held.');go(()=>api('POST','/tenants/'+id+'/checkout',{deduct:x}))}
function editRow(k,i){let x=(k=='misc'?S.misc:S.exp).find(r=>r.id==i),desc=prompt('Description',x.desc);if(desc===null)return;let a=prompt('Amount',x.a);if(a===null)return;go(()=>api('PUT','/'+k+'/'+i,{desc,a}))}
function delRoom(i){if(confirm('Delete this room?'))go(()=>api('DELETE','/rooms/'+i))}
function delMisc(i){go(()=>api('DELETE','/misc/'+i))}
function toast(t){let e=document.createElement('div');e.textContent=t;e.setAttribute('role','status');e.style.cssText='position:fixed;right:20px;bottom:20px;z-index:99;background:#274f45;color:#fff;padding:11px 18px;border-radius:9px;font:600 12.5px "DM Sans",sans-serif;box-shadow:0 10px 30px #17251f44';document.body.appendChild(e);setTimeout(()=>e.remove(),2600)}
/* Profile picture: the browser crops it square, shrinks it to 256x256 and sends it as a small JPEG; the server stores it in the database. */
function pickPhoto(inp){let f=inp.files[0];inp.value='';if(!f)return;if(!/^image\//.test(f.type))return alert('Choose a picture file (JPG, PNG or WebP).');
let im=new Image(),u=URL.createObjectURL(f);im.onload=async()=>{try{let c=document.createElement('canvas'),s=Math.min(im.width,im.height),x=c.getContext('2d');c.width=c.height=256;x.fillStyle='#fff';x.fillRect(0,0,256,256);x.drawImage(im,(im.width-s)/2,(im.height-s)/2,s,s,0,0,256,256);URL.revokeObjectURL(u);
U.img=(await api('PUT','/profile/avatar',{image:c.toDataURL('image/jpeg',.85)})).img;R();toast('Photo updated')}catch(e){alert(e.message)}};
im.onerror=()=>{URL.revokeObjectURL(u);alert('Could not read that picture. Try a JPG or PNG.')};im.src=u}
async function dropPhoto(){try{await api('DELETE','/profile/avatar');U.img=null;R();toast('Photo removed')}catch(e){alert(e.message)}}
function logout(){api('POST','/logout',{}).catch(()=>{});U=null;S=null;localStorage.removeItem('sb_user');localStorage.removeItem(TK);tab='in';R()}
function delExp(i){if(confirm('Remove this expense?'))go(()=>api('DELETE','/expenses/'+i))}
function setRole(id,r){go(()=>api('PUT','/users/'+id,{role:r}))}
function delUser(id){if(confirm('Remove this account?'))go(()=>api('DELETE','/users/'+id))}
function rejectAcc(id){if(confirm('Reject and delete this account?'))go(()=>api('DELETE','/pending/'+id))}
const A={
verify:d=>api('POST','/pending/'+d.uid,d),
async login(d){let r=await api('POST','/login',{u:d.u,p:d.p,keep:localStorage.getItem('sb_keep')!='0'});localStorage.setItem(TK,r.token);U=r.user;localStorage.setItem('sb_user',U.u)},
async reg(d){let r=await api('POST','/register',d);localStorage.setItem(TK,r.token);U=r.user;page='dash';localStorage.setItem('sb_user',U.u)},
checkin:d=>api('POST','/tenants',d),
room:d=>api('POST','/rooms',d),
async prof(d){U=(await api('PUT','/profile',{n:d.n,phone:d.phone,email:d.email})).user;toast('Profile saved')},
async pw(d){await api('PUT','/profile/password',{cur:d.cur,p:d.p,p2:d.p2});toast('Password changed')},
async resetPw(d){await api('PUT','/users/'+d.id+'/password',{p:d.p,p2:d.p2});closeM();toast('Password reset')},
async roomEdit(d){await api('PUT','/rooms/'+d.id,{rent:d.rent,cap:d.cap,mode:d.mode});closeM()},
reading:d=>api('POST','/readings',d),
misc:d=>api('POST','/misc',d),
pay:d=>api('POST','/payments',d),
async edit(d){await api('PUT','/tenants/'+d.id,d);closeM()},
exp:d=>api('POST','/expenses',d),
rate:d=>api('POST','/rates',d)};
/* Google sign-in callback: Google gives us an ID token; the server verifies it and returns our own session token. */
async function gCb(resp){try{let d={credential:resp.credential};
if(tab=='up'){let f=document.getElementById('rf').elements;d.r=f.r.value;d.code=f.code.value;d.n=f.n.value.trim();
if(d.r=='tenant'&&!d.n)return alert('Enter your full name first, then press the Google button again.')}
let x=await api('POST','/google',d);localStorage.setItem(TK,x.token);U=x.user;localStorage.setItem('sb_user',U.u);page='dash';await load();R()}
catch(e){alert(e.message);if(/Register/.test(e.message)&&tab=='in'){tab='up';R()}}}
function H(n,e){e.preventDefault();let d=Object.fromEntries(new FormData(e.target));(async()=>{try{await A[n](d);if(U)await load();R()}catch(x){alert(x.message)}})();return false}
(async()=>{if(location.hash=='#register')tab='up';if(localStorage.getItem(TK)){try{U=(await api('GET','/me')).user;await load()}catch(x){U=null;S=null;localStorage.removeItem(TK);localStorage.removeItem('sb_user')}}R()})();