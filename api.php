<?php
// PHP 8+. A shared calendar for a trusted group; use hosting access protection.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function fail($code,$message){http_response_code($code);echo json_encode(['error'=>$message],JSON_UNESCAPED_UNICODE);exit;}
function equalValue($a,$b){return json_encode($a)===json_encode($b);}
function mergeValue($base,$next,$current){
 if(equalValue($base,$next))return $current;
 if(equalValue($base,$current)||equalValue($next,$current))return $next;
 if(is_object($base)&&is_object($next)&&is_object($current)){
  $out=clone $current;
  foreach(array_unique(array_merge(array_keys(get_object_vars($base)),array_keys(get_object_vars($next)))) as $k){
   $b=property_exists($base,$k);$n=property_exists($next,$k);$c=property_exists($current,$k);
   if(!$b&&!$n)continue;
   if(!$b&&$n){if(!$c)$out->$k=$next->$k;elseif(is_object($next->$k)&&is_object($current->$k))$out->$k=mergeValue(new stdClass(),$next->$k,$current->$k);elseif(!equalValue($next->$k,$current->$k))throw new RuntimeException('Równoczesna zmiana tych samych danych');}
   elseif($b&&!$n){if($c&&!equalValue($base->$k,$current->$k))throw new RuntimeException('Równoczesna zmiana tych samych danych');unset($out->$k);}
   elseif(!equalValue($base->$k,$next->$k)){if(!$c)throw new RuntimeException('Dane zostały usunięte przez innego użytkownika');$out->$k=mergeValue($base->$k,$next->$k,$current->$k);}
  }return $out;
 }
 throw new RuntimeException('Równoczesna zmiana tych samych danych');
}
function valid($s){return is_object($s)&&isset($s->players,$s->campaigns,$s->availability,$s->disabled,$s->conflicts)&&is_array($s->players)&&is_array($s->campaigns)&&is_object($s->availability)&&is_array($s->disabled)&&is_array($s->conflicts);}
// Store outside the document root when RPG_DATA_FILE is configured. Default file is PHP-protected.
$path=getenv('RPG_DATA_FILE')?:__DIR__.'/.calendar-data.php';
$prefix="<?php exit; ?>\n";
$method=$_SERVER['REQUEST_METHOD'];if(!in_array($method,['GET','POST']))fail(405,'Niedozwolona metoda');
if($method==='POST'&&stripos($_SERVER['CONTENT_TYPE']??'','application/json')!==0)fail(415,'Wymagany JSON');
$lock=@fopen($path.'.lock','c');if(!$lock||!flock($lock,LOCK_EX))fail(500,'Brak dostępu do pliku danych');
$state=json_decode('{"players":[],"campaigns":[],"availability":{},"disabled":[],"conflicts":[]}');
if(file_exists($path)){$raw=file_get_contents($path);if($raw===false||!str_starts_with($raw,$prefix)||!valid($state=json_decode(substr($raw,strlen($prefix)))))fail(500,'Nieprawidłowy plik danych');}
if($method==='POST'){
 $raw=file_get_contents('php://input',false,null,0,4000001);if(strlen($raw)>4000000)fail(413,'Za duże dane');
 $req=json_decode($raw);if(!valid($req->base??null)||!valid($req->next??null))fail(400,'Nieprawidłowe dane');
 try{$state=mergeValue($req->base,$req->next,$state);}catch(RuntimeException $e){fail(409,$e->getMessage().'. Odśwież stronę po wykonaniu kopii.');}
 if(!valid($state))fail(400,'Nieprawidłowy wynik');
 $encoded=json_encode($state,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);$tmp=tempnam(dirname($path),'rpg-');
 if(!$tmp||file_put_contents($tmp,$prefix.$encoded)!==strlen($prefix.$encoded)||!rename($tmp,$path)){if($tmp&&file_exists($tmp))unlink($tmp);fail(500,'Nie udało się zapisać danych');}
}
flock($lock,LOCK_UN);fclose($lock);echo json_encode(['state'=>$state],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
