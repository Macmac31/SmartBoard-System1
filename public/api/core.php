<?php
class ApiError extends Exception {}
function fail($m,$c=400){ throw new ApiError($m,$c); }

/* CREATIONAL: Singleton - one database connection per request */
final class Database {
  private static $i; private $pdo;
  private function __construct(){ $this->pdo=new PDO(DB_DSN,DB_USER,DB_PASS,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]); }
  static function get(){ return self::$i ?? (self::$i=new self()); }
  function run($sql,$p=[]){ $s=$this->pdo->prepare($sql); $s->execute($p); return $s; }
  function all($sql,$p=[]){ return array_map(function($r){ foreach(['a','v','rent','pe','ce','pw','cw'] as $k) if(isset($r[$k])) $r[$k]=(float)$r[$k]; return $r; },$this->run($sql,$p)->fetchAll()); }
  function one($sql,$p=[]){ return $this->all($sql,$p)[0]??null; }
  function id(){ return (int)$this->pdo->lastInsertId(); }
  function tx($f){ $this->pdo->beginTransaction(); try{ $r=$f(); $this->pdo->commit(); return $r; }catch(Throwable $e){ $this->pdo->rollBack(); throw $e; } }
}
function db(){ return Database::get(); }

class PasswordLogin {
  function authenticate(array $b){
    $r=db()->one('SELECT id,password_hash FROM users WHERE username=?',[strtolower(trim($b['u']??''))]);
    if(!$r || !password_verify((string)($b['p']??''),$r['password_hash'])) fail('Wrong username or password.',401);
    return $r['id'];
  }
}

/* STRUCTURAL: Adapter - wraps the Groq AI API behind one simple reply() method */
class AiAdapter {
  function reply(array $messages){
    if(!AI_API_KEY) fail('Add your AI API key in api/ai-config.php.',503);
    $c=curl_init('https://api.groq.com/openai/v1/chat/completions');
    curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30,
      CURLOPT_HTTPHEADER=>['Content-Type: application/json','Authorization: Bearer '.AI_API_KEY],
      CURLOPT_POSTFIELDS=>json_encode(['model'=>AI_MODEL,'messages'=>$messages,'max_completion_tokens'=>1024])]);
    $raw=curl_exec($c); $code=curl_getinfo($c,CURLINFO_HTTP_CODE);
    $text=json_decode((string)$raw,true)['choices'][0]['message']['content']??'';
    if($code!==200||!$text){ error_log('AI error '.$code.' '.curl_error($c).' '.$raw); fail($code===429?'The assistant is busy. Try again in a minute.':'The AI service did not answer (code '.$code.').',502); }
    return $text;
  }
}

/* BEHAVIORAL: Strategy - each role gives the assistant different data */
interface ChatContext { function data(array $u); }
class ManagerContext implements ChatContext {
  function data(array $u){ return ['rooms'=>db()->all('SELECT room_no,rent,capacity,rent_mode,(SELECT COUNT(*) FROM tenants t WHERE t.room_id=r.id AND t.move_out IS NULL) occupants FROM rooms r'),'rates'=>db()->all('SELECT type,rate_value,effective_month FROM rates')]; }
}
class TenantContext implements ChatContext {
  function data(array $u){ return ['room'=>db()->one('SELECT r.room_no,r.rent,r.rent_mode,t.move_in FROM tenants t JOIN rooms r ON r.id=t.room_id WHERE t.id=?',[$u['tid']]),'my_payments'=>db()->all('SELECT bill_month,amount,type,paid_on FROM ledger WHERE tenant_id=? ORDER BY id DESC LIMIT 12',[$u['tid']]),'rates'=>db()->all('SELECT type,rate_value,effective_month FROM rates')]; }
}
/* CREATIONAL: Factory - picks the context for the signed-in role */
class ContextFactory { static function make($role): ChatContext { return $role==='tenant'?new TenantContext:new ManagerContext; } }

/* BEHAVIORAL: Chain of Responsibility - each guard checks, then passes the request on */
abstract class Guard {
  private $next;
  function then(Guard $n){ $this->next=$n; return $n; }
  function handle(){ $this->check(); if($this->next) $this->next->handle(); }
  abstract protected function check();
}
class AuthGuard extends Guard { protected function check(){ if(!me()) fail('Please log in again.',401); } }
class RoleGuard extends Guard {
  function __construct(private array $roles){}
  protected function check(){ if(!in_array(me()['r'],$this->roles)) fail('You do not have permission to do that.',403); }
}
function me(){ return empty($_SESSION['uid'])?null:db()->one('SELECT id,username u,full_name n,role r,tenant_id tid FROM users WHERE id=?',[$_SESSION['uid']]); }
function createUser($u,$p,$n,$r,$code){
  if(!in_array($r,['tenant','staff','owner'])) fail('Choose a valid role.');
  if(($r==='staff'&&$code!==STAFF_CODE)||($r==='owner'&&$code!==OWNER_CODE)) fail('Wrong staff / owner access code.');
  db()->run('INSERT INTO users(username,password_hash,full_name,role) VALUES(?,?,?,?)',[$u,password_hash($p,PASSWORD_BCRYPT),$n,$r]);
  return db()->id();
}