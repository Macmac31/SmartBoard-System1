<?php
/* Online payment through PayMongo Checkout (GCash, Maya, card) */
$k=__DIR__.'/pay-key.local.php';
define('PAY_KEY', is_file($k) ? require $k : '');

function paymongo($method,$path,$body=null){
  if(!PAY_KEY) fail('Online payment is not set up yet. Add your key in api/pay-key.local.php.',503);
  $c=curl_init('https://api.paymongo.com/v1/'.$path);
  curl_setopt_array($c,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30,CURLOPT_CUSTOMREQUEST=>$method,
    CURLOPT_USERPWD=>PAY_KEY.':',CURLOPT_HTTPHEADER=>['Content-Type: application/json']]);
  if($body) curl_setopt($c,CURLOPT_POSTFIELDS,json_encode($body));
  $raw=curl_exec($c); $code=curl_getinfo($c,CURLINFO_HTTP_CODE);
  if($code!==200){ error_log("PayMongo $code ".curl_error($c)." $raw"); fail("Payment service error (code $code).",502); }
  return json_decode($raw,true)['data'];
}
function payTable(){
  db()->run('CREATE TABLE IF NOT EXISTS online_payments(id VARCHAR(80) PRIMARY KEY, tenant_id INT NOT NULL, bill_month CHAR(7) NOT NULL, paid TINYINT NOT NULL DEFAULT 0, created TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
}
function payStart($U){
  if($U['r']!=='tenant'||!$U['tid']) fail('Only verified tenants can pay online.',403);
  $m=month('m'); $a=money('a'); if($a<20||$a>100000) fail('Online payment must be from 20 to 100,000 pesos.');
  $dir=dirname(dirname($_SERVER['SCRIPT_NAME'])); $dir=rtrim(str_replace('\\','/',$dir),'/');
  $back=(empty($_SERVER['HTTPS'])?'http':'https').'://'.$_SERVER['HTTP_HOST'].$dir.'/portal.html';
  $d=paymongo('POST','checkout_sessions',['data'=>['attributes'=>[
    'line_items'=>[['name'=>"SmartBoard bill $m",'amount'=>(int)round($a*100),'currency'=>'PHP','quantity'=>1]],
    'payment_method_types'=>['gcash','paymaya','card'],'description'=>"SmartBoard bill $m",
    'success_url'=>"$back?paid=1",'cancel_url'=>$back]]]);
  payTable();
  db()->run('INSERT INTO online_payments(id,tenant_id,bill_month) VALUES(?,?,?)',[$d['id'],$U['tid'],$m]);
  return ['url'=>$d['attributes']['checkout_url']];
}
/* Ask PayMongo what was really paid, then record it in the ledger only once */
function payVerify($U){
  if($U['r']!=='tenant'||!$U['tid']) fail('Only tenants can do this.',403);
  payTable(); $added=0;
  foreach(db()->all('SELECT id,bill_month m FROM online_payments WHERE tenant_id=? AND paid=0 ORDER BY created DESC LIMIT 5',[$U['tid']]) as $p){
    $d=paymongo('GET','checkout_sessions/'.rawurlencode($p['id'])); $sum=0;
    foreach($d['attributes']['payments']??[] as $x) if($x['attributes']['status']==='paid') $sum+=$x['attributes']['amount']/100;
    if($sum<=0) continue;
    db()->tx(function() use($U,$p,$sum,&$added){
      if(db()->run('UPDATE online_payments SET paid=1 WHERE id=? AND paid=0',[$p['id']])->rowCount()!==1) return;
      ledger($U['tid'],$p['m'],$sum,date('Y-m-d'),'rent','Online payment (PayMongo)'); $added+=$sum;
    });
  }
  return ['added'=>$added];
}
