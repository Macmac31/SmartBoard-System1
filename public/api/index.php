<?php
require 'config.php'; require 'ai-config.php'; require 'core.php'; require 'pay.php';
header('Content-Type: application/json'); header('X-Content-Type-Options: nosniff'); header('Cache-Control: no-store');
/* PHP sessions */
$dir=sys_get_temp_dir().'/sb_sessions'; if(!is_dir($dir)) mkdir($dir,0700);
session_save_path($dir); ini_set('session.gc_maxlifetime','604800'); ini_set('session.use_strict_mode','1');
session_name('SBSESSID'); session_set_cookie_params(['lifetime'=>0,'path'=>'/','httponly'=>true,'samesite'=>'Strict']); session_start();

$M=$_SERVER['REQUEST_METHOD']; $path=trim($_GET['route']??'','/');
$B=json_decode(file_get_contents('php://input'),true)?:[];
function s($k){ global $B; return trim((string)($B[$k]??'')); }
function money($k,$opt=false){ $v=s($k); if($opt&&$v==='') return 0; if(!is_numeric($v)||$v<0||$v>1e8) fail('Enter a valid number.'); return round((float)$v,2); }
function month($k){ if(!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/',s($k))) fail('Choose a valid month.'); return s($k); }
function day($k){ if(!preg_match('/^\d{4}-\d\d-\d\d$/',s($k))) fail('Enter a valid date.'); return s($k); }
function need($v,$m){ if($v===''||!$v) fail($m); return $v; }
function newPass(){ global $B; $p=(string)($B['p']??''); if(strlen($p)<6||strlen($p)>72) fail('Password must be 6 to 72 characters.'); if($p!==($B['p2']??'')) fail('Passwords do not match.'); return $p; }
function profile($id){ return db()->one('SELECT u.id,u.username u,u.full_name n,u.role r,u.tenant_id tid,u.phone,u.email,a.image img FROM users u LEFT JOIN user_avatars a ON a.user_id=u.id WHERE u.id=?',[$id]); }
function signIn($id){
  global $B; session_regenerate_id(true); $_SESSION['uid']=$id; $_SESSION['since']=date('c'); $u=profile($id);
  if(!empty($B['keep'])) setcookie(session_name(),session_id(),['expires'=>time()+604800,'path'=>'/','httponly'=>true,'samesite'=>'Strict']);
  setcookie('sb_last_user',$u['u'],['expires'=>time()+2592000,'path'=>'/','samesite'=>'Strict']);   // PHP cookie: set
  return ['token'=>'session','user'=>$u];
}
function throttle(){
  $f=sys_get_temp_dir().'/sb_rl_'.md5($_SERVER['REMOTE_ADDR']); $t=is_file($f)?json_decode(file_get_contents($f),true):[];
  $t=array_values(array_filter($t?:[],fn($x)=>$x>time()-900)); if(count($t)>=40) fail('Too many attempts. Try again later.',429);
  $t[]=time(); file_put_contents($f,json_encode($t));
}
const ROOMS='SELECT id,room_no `no`,floor f,rent,capacity cap,rent_mode `mode` FROM rooms';
const TEN="SELECT id,name n,phone ph,contact em,room_id room,move_in `in`,IFNULL(move_out,'') `out` FROM tenants";
const STAY="SELECT id,room_id room,move_in `in`,IFNULL(move_out,'') `out` FROM tenants";
const LED='SELECT id,tenant_id tid,bill_month m,amount a,paid_on d,type t,note FROM ledger';
const READ='SELECT room_id room,bill_month m,prev_elec pe,curr_elec ce,prev_water pw,curr_water cw FROM readings';
const MISC='SELECT id,room_id room,bill_month m,description `desc`,amount a FROM misc_charges';
const EXP='SELECT id,spent_on d,category cat,description `desc`,amount a FROM expenses';
const PEND="SELECT id,username u,full_name n,phone,email FROM users WHERE role='tenant' AND tenant_id IS NULL";
function ledger($tid,$m,$a,$d,$t,$note){ db()->run('INSERT INTO ledger(tenant_id,bill_month,amount,paid_on,type,note) VALUES(?,?,?,?,?,?)',[$tid,$m,$a,$d,$t,$note]); }
function net($tid,$in,$out){ return (float)db()->one("SELECT COALESCE(SUM(CASE type WHEN ? THEN amount WHEN ? THEN -amount ELSE 0 END),0) x FROM ledger WHERE tenant_id=?",[$in,$out,$tid])['x']; }
function checkIn($room){
  $n=need(s('n'),'Enter the tenant name.'); $in=day('in'); $dep=money('dep',true); $adv=money('adv',true);
  return db()->tx(function() use($n,$room,$in,$dep,$adv){
    $r=db()->one('SELECT capacity FROM rooms WHERE id=? FOR UPDATE',[$room]); if(!$r) fail('Choose a room.');
    if(db()->one('SELECT COUNT(*) c FROM tenants WHERE room_id=? AND move_out IS NULL',[$room])['c']>=$r['capacity']) fail('That room is full.');
    db()->run('INSERT INTO tenants(name,phone,contact,room_id,move_in) VALUES(?,?,?,?,?)',[$n,s('ph'),s('em'),$room,$in]); $id=db()->id();
    if($dep>0) ledger($id,substr($in,0,7),$dep,$in,'deposit','Security deposit');
    if($adv>0) ledger($id,substr($in,0,7),$adv,$in,'advance','Advance payment');
    return $id;
  });
}

try{
  if($M!=='GET' && stripos($_SERVER['CONTENT_TYPE']??'','application/json')!==0) fail('Bad request.');   // blocks cross-site form posts
  $public=['POST login','POST register','GET session','POST logout'];
  $seg=explode('/',$path); $id=0;
  foreach($seg as $i=>$x) if(ctype_digit($x)){ $id=(int)$x; $seg[$i]='{id}'; }
  $route="$M ".implode('/',$seg);
  if(!in_array($route,$public)){
    $g=new AuthGuard;
    $owner=preg_match('#^(POST|PUT|DELETE) (rooms|misc|expenses|rates|users)|^GET (expenses|users)#',$route);
    $staff=preg_match('#(tenants|pending|readings|payments)|^GET (rooms|misc)#',$route);
    if($owner) $g->then(new RoleGuard(['owner'])); elseif($staff) $g->then(new RoleGuard(['owner','staff']));
    $g->handle();
  }
  $U=me(); $out=['ok'=>true];
  switch($route){
    case 'POST login': throttle(); $out=signIn((new PasswordLogin)->authenticate($B)); break;
    case 'POST chat': throttle(); $q=s('message'); if($q===''||strlen($q)>1000) fail('Type a question under 1000 characters.');
      $sys='You are the SmartBoard boarding house assistant. Answer briefly in plain text, in the language of the user. Use only this data for facts about the account: '.json_encode(ContextFactory::make($U['r'])->data($U)).' Amounts are Philippine pesos. You cannot change records. For the exact amount due, point to the billing statement. Today is '.date('Y-m-d').'.';
      $hist=$_SESSION['chat'][$U['id']]??[]; $ask=['role'=>'user','content'=>$q];
      $a=(new AiAdapter)->reply(array_merge([['role'=>'system','content'=>$sys]],$hist,[$ask]));
      $_SESSION['chat'][$U['id']]=array_slice(array_merge($hist,[$ask,['role'=>'assistant','content'=>$a]]),-6); $out=['reply'=>$a]; break;
    case 'GET session': $out=['lastUser'=>$_COOKIE['sb_last_user']??'','signedIn'=>!!$U,'since'=>$_SESSION['since']??null]; break;   // retrieve cookie + session
    case 'POST logout': $_SESSION=[]; session_destroy(); setcookie(session_name(),'',time()-3600,'/'); break;
    case 'POST register': throttle(); $u=strtolower(s('u'));
      if(strlen($u)<3||strlen($u)>40||str_starts_with($u,'g.')) fail('Choose a username of 3-40 characters.');
      $out=signIn(createUser($u,newPass(),need(s('n'),'Enter your full name.'),s('r'),s('code'))); break;
    case 'GET me': $out=['user'=>profile($U['id'])]; break;
    case 'GET state':
      $S=['users'=>[],'exp'=>[],'rates'=>db()->all('SELECT id,type t,rate_value v,effective_month e FROM rates')];
      if($U['r']!=='tenant') $S+=['tenants'=>db()->all(TEN.' ORDER BY id'),'rooms'=>db()->all(ROOMS.' ORDER BY room_no'),'ledger'=>db()->all(LED.' ORDER BY id'),'readings'=>db()->all(READ),'misc'=>db()->all(MISC),'stays'=>db()->all(STAY),'pending'=>db()->all(PEND)];
      else{ $rid=db()->one('SELECT room_id r FROM tenants WHERE id=?',[$U['tid']])['r']??0;
        $S+=['tenants'=>db()->all(TEN.' WHERE id=?',[$U['tid']]),'rooms'=>db()->all(ROOMS.' WHERE id=?',[$rid]),'ledger'=>db()->all(LED.' WHERE tenant_id=?',[$U['tid']]),'readings'=>db()->all(READ.' WHERE room_id=?',[$rid]),'misc'=>db()->all(MISC.' WHERE room_id=?',[$rid]),'stays'=>db()->all(STAY.' WHERE room_id=?',[$rid])]; }
      if($U['r']==='owner'){ $S['users']=db()->all('SELECT u.id,u.username u,u.full_name n,u.role r,u.tenant_id tid,u.phone,u.email,a.image img FROM users u LEFT JOIN user_avatars a ON a.user_id=u.id'); $S['exp']=db()->all(EXP.' ORDER BY spent_on DESC'); }
      $out=$S; break;
    case 'PUT profile': db()->run('UPDATE users SET full_name=?,phone=?,email=? WHERE id=?',[need(s('n'),'Enter your name.'),s('phone')?:null,s('email')?:null,$U['id']]);
      if($U['tid']) db()->run('UPDATE tenants SET phone=? WHERE id=?',[s('phone'),$U['tid']]); $out=['user'=>profile($U['id'])]; break;
    case 'PUT profile/password': throttle();
      if(!password_verify($B['cur']??'',db()->one('SELECT password_hash h FROM users WHERE id=?',[$U['id']])['h'])) fail('Your current password is wrong.');
      db()->run('UPDATE users SET password_hash=? WHERE id=?',[password_hash(newPass(),PASSWORD_BCRYPT),$U['id']]); break;
    case 'PUT profile/avatar': $img=s('image');
      if(strlen($img)>210000||!preg_match('#^data:image/(jpeg|png|webp);base64,[A-Za-z0-9+/]+=*$#',$img)) fail('Choose a smaller JPG, PNG or WebP picture.');
      db()->run('REPLACE INTO user_avatars(user_id,image) VALUES(?,?)',[$U['id'],$img]); $out=['img'=>$img]; break;
    case 'DELETE profile/avatar': db()->run('DELETE FROM user_avatars WHERE user_id=?',[$U['id']]); break;
    /* Rooms CRUD */
    case 'GET rooms': $out=db()->all(ROOMS); break;
    case 'GET rooms/{id}': $out=db()->one(ROOMS.' WHERE id=?',[$id])?:fail('Room not found.',404); break;
    case 'POST rooms': case 'PUT rooms/{id}':
      $cap=(int)(s('cap')?:1); $mode=s('mode')?:'person'; if($cap<1||$cap>20||!in_array($mode,['person','room'])) fail('Check the beds and rent type.');
      if($M==='POST'){ db()->run('INSERT INTO rooms(room_no,floor,rent,capacity,rent_mode) VALUES(?,?,?,?,?)',[need(s('no'),'Enter a room number.'),(int)s('f'),money('rent'),$cap,$mode]); $out=['id'=>db()->id()]; }
      else{ if(db()->one('SELECT COUNT(*) c FROM tenants WHERE room_id=? AND move_out IS NULL',[$id])['c']>$cap) fail('More tenants live there than that many beds.'); db()->run('UPDATE rooms SET rent=?,capacity=?,rent_mode=? WHERE id=?',[money('rent'),$cap,$mode,$id]); } break;
    case 'DELETE rooms/{id}': if(db()->one('SELECT 1 x FROM tenants WHERE room_id=?',[$id])) fail('This room has tenant history, so it cannot be deleted.'); db()->run('DELETE FROM rooms WHERE id=?',[$id]); break;
    /* Extra charges CRUD */
    case 'GET misc': $out=db()->all(MISC); break;
    case 'POST misc': db()->run('INSERT INTO misc_charges(room_id,bill_month,description,amount) VALUES(?,?,?,?)',[(int)s('room'),month('m'),need(s('desc'),'Enter a description.'),money('a')]); break;
    case 'PUT misc/{id}': db()->run('UPDATE misc_charges SET description=?,amount=? WHERE id=?',[need(s('desc'),'Enter a description.'),money('a'),$id]); break;
    case 'DELETE misc/{id}': db()->run('DELETE FROM misc_charges WHERE id=?',[$id]); break;
    /* Expenses CRUD */
    case 'GET expenses': $out=db()->all(EXP); break;
    case 'POST expenses': db()->run('INSERT INTO expenses(spent_on,category,description,amount) VALUES(?,?,?,?)',[day('d'),need(s('cat'),'Choose a category.'),s('desc'),money('a')]); break;
    case 'PUT expenses/{id}': db()->run('UPDATE expenses SET description=?,amount=? WHERE id=?',[s('desc'),money('a'),$id]); break;
    case 'DELETE expenses/{id}': db()->run('DELETE FROM expenses WHERE id=?',[$id]); break;
    case 'POST rates': if(!in_array(s('t'),['elec','water','wifi','garbage'])) fail('Choose a rate type.'); db()->run('INSERT INTO rates(type,rate_value,effective_month) VALUES(?,?,?)',[s('t'),money('v'),month('e')]); break;
    case 'POST readings': $v=[(int)s('room'),month('m'),money('pe'),money('ce'),money('pw'),money('cw')]; if($v[3]<$v[2]||$v[5]<$v[4]) fail('Current reading cannot be lower than previous.');
      db()->run('REPLACE INTO readings(room_id,bill_month,prev_elec,curr_elec,prev_water,curr_water) VALUES(?,?,?,?,?,?)',$v); break;
    case 'POST payments': $tid=(int)s('tid'); $a=money('a'); $t=s('t'); $m=month('m');
      if($a<=0||!in_array($t,['rent','advance','deposit','apply'])) fail('Check the amount and type.');
      if($t==='apply'&&$a>net($tid,'advance','apply')+0.001) fail('That is more than the advance balance.');
      ledger($tid,$m,$a,day('d'),$t,['rent'=>'Rent & utilities','advance'=>'Advance payment','deposit'=>'Security deposit','apply'=>"Advance applied to $m bill"][$t]); break;
    case 'POST tenants': $out=['id'=>checkIn((int)s('room'))]; break;
    case 'PUT tenants/{id}': db()->run('UPDATE tenants SET name=?,phone=?,contact=?,move_in=? WHERE id=?',[need(s('n'),'Enter the tenant name.'),s('ph'),s('em'),day('in'),$id]); break;
    case 'POST tenants/{id}/checkout': if(!db()->one('SELECT 1 x FROM tenants WHERE id=? AND move_out IS NULL',[$id])) fail('Tenant not found or already checked out.');
      $held=net($id,'deposit','refund'); $x=money('deduct',true); if($x>$held) fail('Deduction is more than the deposit held.');
      db()->tx(function() use($id,$held,$x){ db()->run('UPDATE tenants SET move_out=CURDATE() WHERE id=?',[$id]); if($held>0) ledger($id,date('Y-m'),$held,date('Y-m-d'),'refund','Check-out: refunded '.number_format($held-$x,2).', deducted '.number_format($x,2)); }); break;
    case 'POST pending/{id}':
      if(!db()->one(PEND.' AND id=?',[$id])||!preg_match('/^([rt]):(\d+)$/',s('to'),$m)) fail('Choose a waiting account and a room.');
      $tid=(int)$m[2];
      if($m[1]==='r') $tid=checkIn($tid);
      elseif(!db()->one('SELECT 1 x FROM tenants WHERE id=? AND move_out IS NULL',[$tid])||db()->one('SELECT 1 x FROM users WHERE tenant_id=?',[$tid])) fail('That tenant record cannot be linked.');
      db()->run('UPDATE users SET tenant_id=? WHERE id=?',[$tid,$id]); break;
    case 'DELETE pending/{id}': db()->run("DELETE FROM users WHERE id=? AND role='tenant' AND tenant_id IS NULL",[$id]); break;
    case 'PUT users/{id}': if($id===$U['id']||!in_array(s('role'),['owner','staff','tenant'])) fail('That role change is not allowed.');
      if(s('role')==='tenant'&&!db()->one('SELECT 1 x FROM users WHERE id=? AND tenant_id IS NOT NULL',[$id])) fail('Link a tenant record first.');
      db()->run('UPDATE users SET role=? WHERE id=?',[s('role'),$id]); break;
    case 'PUT users/{id}/password': if($id===$U['id']) fail('Use My profile for your own password.'); db()->run('UPDATE users SET password_hash=? WHERE id=?',[password_hash(newPass(),PASSWORD_BCRYPT),$id]); break;
    case 'DELETE users/{id}': if($id===$U['id']) fail("You can't remove your own account."); db()->run('DELETE FROM users WHERE id=?',[$id]); break;
    case 'POST pay': throttle(); $out=payStart($U); break;
    case 'POST pay/verify': $out=payVerify($U); break;
    default: fail('Not found.',404);
  }
  echo json_encode($out);
}catch(ApiError $e){ http_response_code($e->getCode()); echo json_encode(['error'=>$e->getMessage()]); }
catch(Throwable $e){ $dup=$e->getCode()=='23000'; if(!$dup) error_log($e); http_response_code($dup?409:500); echo json_encode(['error'=>$dup?'That record already exists or is in use.':'Server error. Check the Apache error log.']); }