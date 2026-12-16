// MODEL: app data (S), the server API client, and the billing rules (bill, status, balances).
let S=null,U=null,page='dash',MO=CUR,RF=addm(CUR,-2),RT=CUR,tab='in',LT=null;
/* ---- server connection (Node + MySQL) ---- */
const TK='sb_token',API='api';
async function api(m,u,b){let t=localStorage.getItem(TK),r;
try{r=await fetch(API+u,{method:m,headers:{'Content-Type':'application/json',...(t?{Authorization:'Bearer '+t}:{})},body:b?JSON.stringify(b):undefined})}catch(e){throw Error('Cannot reach the SmartBoard server. Start Apache and MySQL in XAMPP.')}
let j=await r.json().catch(()=>({}));
if(r.status==401&&t&&u!='/login'){localStorage.removeItem(TK);localStorage.removeItem('sb_user');U=null;S=null;tab='in';R();throw Error(j.error||'Please log in again.')}
if(!r.ok)throw Error(j.error||'Something went wrong.');return j}
const load=async()=>{S=await api('GET','/state')},
go=async f=>{try{await f();await load()}catch(x){alert(x.message)}R()};

const rnd=x=>Math.round(x*100)/100,
opt=(a,s)=>a.map(([v,l])=>`<option value="${v}"${v==s?' selected':''}>${E(l)}</option>`).join(''),tag=s=>`<span class="tag ${s}">${s}</span>`,
room=i=>S.rooms.find(r=>r.id==i),ten=i=>S.tenants.find(t=>t.id==i),act=m=>S.tenants.filter(t=>active(t,m)),
active=(t,m)=>t.in.slice(0,7)<=m&&(!t.out||t.out.slice(0,7)>=m),reading=(r,m)=>S.readings.find(x=>x.room==r&&x.m==m),
heads=(rid,m)=>S.stays.filter(x=>x.room==rid&&x.in.slice(0,7)<=m&&(!x.out||x.out.slice(0,7)>=m)).length,   // people living in a room that month
rate=(t,m)=>{let r=S.rates.filter(x=>x.t==t&&x.e<=m).sort((a,b)=>b.e.localeCompare(a.e))[0];return r?r.v:0},
sm=(L,t)=>L.filter(x=>x.t==t).reduce((s,x)=>s+x.a,0),sum2=(a,k)=>rnd(a.reduce((s,x)=>s+x[1][k],0)),
bal=(tid,k)=>{let L=S.ledger.filter(x=>x.tid==tid);return rnd(k=='adv'?sm(L,'advance')-sm(L,'apply'):sm(L,'deposit')-sm(L,'refund'))};
function bill(t,m){let r=room(t.room),n=Math.max(1,heads(t.room,m)),rd=reading(t.room,m),el=rd?rd.ce-rd.pe:0,wa=rd?rd.cw-rd.pw:0,er=rate('elec',m),wr=rate('water',m),
/* Shared rooms: electricity, water and one-off room charges are split equally between the people living there that month.
   Wi-Fi and garbage are charged per person. Rent is per person, or the room price split equally (room.mode). */
items=[['Wi-Fi',rate('wifi',m),n>1?'per person':''],['Garbage collection',rate('garbage',m),n>1?'per person':'']].filter(x=>x[1]>0).concat(S.misc.filter(x=>x.room==t.room&&x.m==m).map(x=>[x.desc,rnd(x.a/n),n>1?`${P(x.a)} ÷ ${n} people`:''])),
misc=rnd(items.reduce((s,x)=>s+x[1],0)),eT=rnd(el*er),wT=rnd(wa*wr),e=rnd(eT/n),w=rnd(wT/n),rent=r.mode=='room'?rnd(r.rent/n):r.rent,total=rnd(rent+e+w+misc),
L=S.ledger.filter(x=>x.tid==t.id&&x.m==m),credit=sm(L,'apply'),paid=sm(L,'rent');
return{r,n,rd,el,wa,e,w,eT,wT,er,wr,items,misc,total,credit,paid,rent,due:Math.max(0,rnd(total-credit-paid))}}
function status(t,m){let b=bill(t,m);return b.due<=0?'Paid':(m<CUR||(m==CUR&&new Date().getDate()>10))?'Overdue':'Unpaid'}