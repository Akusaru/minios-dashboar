<?php
require __DIR__ . '/../app/bootstrap.php';
$action = $_GET['action'] ?? '';
if ($action === 'login' && $_SERVER['REQUEST_METHOD']==='POST') {
  $body=json_decode(file_get_contents('php://input'),true) ?: [];
  $stmt=$db->prepare('SELECT * FROM users WHERE username=?'); $stmt->execute([(string)($body['username']??'')]); $u=$stmt->fetch(PDO::FETCH_ASSOC);
  if (!$u || !password_verify((string)($body['password']??''),$u['password_hash'])) json_out(['error'=>'Неверный логин или пароль'],401);
  session_regenerate_id(true); $_SESSION['uid']=$u['id']; $_SESSION['username']=$u['username']; $_SESSION['csrf']=bin2hex(random_bytes(32)); json_out(['ok'=>true,'csrf'=>$_SESSION['csrf']]);
}
if ($action==='logout' && $_SERVER['REQUEST_METHOD']==='POST') { require_auth(); csrf_check(); session_destroy(); json_out(['ok'=>true]); }
if ($action==='session') json_out(['authenticated'=>!empty($_SESSION['uid']),'username'=>$_SESSION['username']??null,'csrf'=>csrf_token()]);
// Public read-only endpoints: system metrics and bookmark listing. All mutations and management APIs remain protected.
$isPublicRead = ($action === 'metrics' && $_SERVER['REQUEST_METHOD'] === 'GET') || ($action === 'bookmarks' && $_SERVER['REQUEST_METHOD'] === 'GET') || ($action === 'branding' && $_SERVER['REQUEST_METHOD'] === 'GET');
if (!$isPublicRead) require_auth();
if ($action==='branding' && $_SERVER['REQUEST_METHOD']==='GET') {
  $q=$db->query("SELECT key,value FROM settings WHERE key IN ('brand_name','brand_logo_data')")->fetchAll(PDO::FETCH_KEY_PAIR);
  json_out(['name'=>$q['brand_name'] ?? 'MiniOS Dashboard','logo'=>$q['brand_logo_data'] ?? '']);
}
if ($action==='settings' && $_SERVER['REQUEST_METHOD']==='POST') {
  csrf_check(); $b=json_decode(file_get_contents('php://input'),true)?:[];
  $name=trim((string)($b['brand_name']??'MiniOS Dashboard'));
  if ($name==='' || preg_match_all('/./us',$name)>48) json_out(['error'=>'Название должно содержать от 1 до 48 символов'],400);
  $logo=(string)($b['brand_logo_data']??'');
  if ($logo!=='' && strlen($logo)>700000) json_out(['error'=>'Логотип слишком большой (максимум 500 КБ)'],400);
  if ($logo!=='' && !preg_match('#^data:image/(png|jpeg|webp);base64,([A-Za-z0-9+/=]+)$#',$logo,$m)) json_out(['error'=>'Разрешены только PNG, JPG и WebP'],400);
  if ($logo!=='') { $bin=base64_decode($m[2],true); $info=$bin!==false?@getimagesizefromstring($bin):false; if (!$info || !in_array($info['mime'],['image/png','image/jpeg','image/webp'],true)) json_out(['error'=>'Файл логотипа не является корректным изображением'],400); }
  $st=$db->prepare('INSERT INTO settings(key,value) VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value');
  $st->execute(['brand_name',$name]); $st->execute(['brand_logo_data',$logo]); json_out(['ok'=>true,'name'=>$name,'logo'=>$logo]);
}
if ($action==='metrics' && $_SERVER['REQUEST_METHOD']==='GET') {
  $proc=getenv('HOST_PROC')?:'/proc'; $sys=getenv('HOST_SYS')?:'/sys'; $root=getenv('HOST_ROOT')?:'/';
  $cpuLine=@file($proc.'/stat')[0]??''; preg_match('/^cpu\s+(.*)$/',$cpuLine,$m); $vals=isset($m[1])?array_map('intval',preg_split('/\s+/',trim($m[1]))):[];
  $total=array_sum($vals); $idle=($vals[3]??0)+($vals[4]??0); $prev=$_SESSION['cpu_prev']??null; $_SESSION['cpu_prev']=[$total,$idle]; $cpu=0; if($prev && $total>$prev[0]) $cpu=round(100*(1-(($idle-$prev[1])/($total-$prev[0]))),1);
  $mem=@file_get_contents($proc.'/meminfo')?:''; preg_match('/MemTotal:\s+(\d+)/',$mem,$a); preg_match('/MemAvailable:\s+(\d+)/',$mem,$b); $ram=isset($a[1],$b[1])?(int)round(100*(1-$b[1]/$a[1])):0;
  $df=shell_run(['df','-P','-k',$root]); $disk=0; if(preg_match('/\n\S+\s+\d+\s+\d+\s+\d+\s+(\d+)%\s+/',$df['out'],$d)) $disk=(int)$d[1];
  $temp=null; foreach(glob($sys.'/class/thermal/thermal_zone*/temp')?:[] as $f){$v=@trim((string)@file_get_contents($f)); if(is_numeric($v)){ $n=(float)$v; $temp=round($n>1000?$n/1000:$n,1); break; }}
  $net=@file($proc.'/net/dev')?:[]; $rx=0;$tx=0; foreach(array_slice($net,2) as $line){if(!preg_match('/^\s*(\w+):\s*(.*)$/',$line,$n))continue; if($n[1]==='lo')continue; $x=preg_split('/\s+/',trim($n[2]));$rx+=(int)($x[0]??0);$tx+=(int)($x[8]??0);}
  $old=$_SESSION['net_prev']??null; $now=microtime(true); $rxRate=$txRate=0; if($old && $now>$old[2]){$dt=$now-$old[2];$rxRate=max(0,($rx-$old[0])/$dt);$txRate=max(0,($tx-$old[1])/$dt);} $_SESSION['net_prev']=[$rx,$tx,$now];
  $data=['cpu'=>$cpu,'ram'=>$ram,'disk'=>$disk,'temp'=>$temp,'rx'=>round($rxRate/1024,1),'tx'=>round($txRate/1024,1),'uptime'=>trim((string)@file_get_contents($proc.'/uptime'))];
  $stmt=$db->prepare('INSERT INTO samples(sampled_at,cpu,ram,disk,temp,rx,tx) VALUES(?,?,?,?,?,?,?)');$stmt->execute([time(),$cpu,$ram,$disk,$temp,$data['rx'],$data['tx']]);
  $db->exec('DELETE FROM samples WHERE sampled_at < '.(time()-8*86400)); json_out($data);
}
if ($action==='password' && $_SERVER['REQUEST_METHOD']==='POST') { csrf_check(); $b=json_decode(file_get_contents('php://input'),true)?:[]; $old=(string)($b['old']??''); $new=(string)($b['new']??''); $q=$db->prepare('SELECT password_hash FROM users WHERE id=?');$q->execute([$_SESSION['uid']]);$hash=$q->fetchColumn();if(!$hash||!password_verify($old,$hash))json_out(['error'=>'Текущий пароль неверен'],400);if(strlen($new)<12)json_out(['error'=>'Новый пароль должен содержать минимум 12 символов'],400);$u=$db->prepare('UPDATE users SET password_hash=? WHERE id=?');$u->execute([password_hash($new,PASSWORD_DEFAULT),$_SESSION['uid']]);json_out(['ok'=>true]);}
if ($action==='history') { $range=max(3600,min(604800,(int)($_GET['range']??86400)));$s=$db->prepare('SELECT sampled_at,cpu,ram,disk,temp,rx,tx FROM samples WHERE sampled_at>? ORDER BY sampled_at');$s->execute([time()-$range]);json_out($s->fetchAll(PDO::FETCH_ASSOC)); }
if ($action==='containers') { $r=shell_run(['docker','ps','-a','--no-trunc','--format','{{json .}}']);$items=[];foreach(explode("\n",trim($r['out'])) as $line){$v=json_decode($line,true);if($v)$items[]=$v;}json_out(['items'=>$items,'error'=>$r['err']]); }
if ($action==='container-action' && $_SERVER['REQUEST_METHOD']==='POST') {csrf_check();$b=json_decode(file_get_contents('php://input'),true)?:[];$id=(string)($b['id']??'');$op=(string)($b['op']??'');if(!preg_match('/^[a-f0-9]{12,64}$/i',$id)||!in_array($op,['start','stop','restart','remove'],true))json_out(['error'=>'Недопустимая операция'],400);$args=$op==='remove'?['docker','rm','-f','--',$id]:['docker',$op,$id];$r=shell_run($args,30);json_out(['ok'=>$r['code']===0,'output'=>$r['out'],'error'=>$r['err']],$r['code']===0?200:400);}
if ($action==='logs') { $id=(string)($_GET['id']??'');if(!preg_match('/^[a-f0-9]{12,64}$/i',$id))json_out(['error'=>'Неверный ID'],400);$r=shell_run(['docker','logs','--tail','200',$id]);json_out(['logs'=>substr($r['out']."\n".$r['err'],0,50000)]); }
if ($action==='stats') { $r=shell_run(['docker','stats','--no-stream','--format','{{json .}}']);$items=[];foreach(explode("\n",trim($r['out'])) as $line){$v=json_decode($line,true);if($v)$items[]=$v;}json_out(['items'=>$items]); }
if ($action==='images') { $r=shell_run(['docker','image','ls','--no-trunc','--format','{{json .}}']);$items=[];foreach(explode("\n",trim($r['out'])) as $line){$v=json_decode($line,true);if($v)$items[]=$v;}json_out(['items'=>$items,'error'=>$r['err']]); }
if ($action==='image-action' && $_SERVER['REQUEST_METHOD']==='POST') { csrf_check();$b=json_decode(file_get_contents('php://input'),true)?:[];$op=(string)($b['op']??'');$id=(string)($b['id']??'');if($op==='prune'){$r=shell_run(['docker','image','prune','-f'],120);}elseif($op==='remove'&&preg_match('/^(?:sha256:[a-f0-9]{64}|[a-f0-9]{12,64})$/i',$id)){$r=shell_run(['docker','image','rm','--',$id],60);}else json_out(['error'=>'Недопустимая операция или ID образа'],400);json_out(['ok'=>$r['code']===0,'output'=>$r['out'],'error'=>$r['err']],$r['code']===0?200:400); }
if ($action==='volumes') { $r=shell_run(['docker','volume','ls','--format','{{json .}}']);$items=[];foreach(explode("\n",trim($r['out'])) as $line){$v=json_decode($line,true);if($v){$name=(string)($v['Name']??'');$used=shell_run(['docker','ps','-aq','--filter','volume='.$name]);$v['InUse']=trim($used['out'])!=='';$inspect=shell_run(['docker','volume','inspect',$name]);$iv=json_decode($inspect['out'],true);$v['Mountpoint']=$iv[0]['Mountpoint']??'';$v['CreatedAt']=$iv[0]['CreatedAt']??'';$items[]=$v;}}json_out(['items'=>$items,'error'=>$r['err']]); }
if ($action==='volume-action' && $_SERVER['REQUEST_METHOD']==='POST') { csrf_check();$b=json_decode(file_get_contents('php://input'),true)?:[];$op=(string)($b['op']??'');$name=(string)($b['name']??'');if($op==='prune'){$r=shell_run(['docker','volume','prune','-f'],120);}elseif($op==='remove'&&preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.-]{0,127}$/',$name)){$used=shell_run(['docker','ps','-aq','--filter','volume='.$name]);if(trim($used['out'])!=='')json_out(['error'=>'Том используется существующим контейнером. Сначала удалите или перенастройте контейнер.'],409);$r=shell_run(['docker','volume','rm','--',$name],60);}else json_out(['error'=>'Недопустимая операция или имя тома'],400);json_out(['ok'=>$r['code']===0,'output'=>$r['out'],'error'=>$r['err']],$r['code']===0?200:400); }

if ($action==='bookmarks') { if($_SERVER['REQUEST_METHOD']==='GET')json_out($db->query('SELECT * FROM bookmarks ORDER BY category,sort_order,id')->fetchAll(PDO::FETCH_ASSOC));csrf_check();$b=json_decode(file_get_contents('php://input'),true)?:[];$op=$b['op']??'';if($op==='delete'){$s=$db->prepare('DELETE FROM bookmarks WHERE id=?');$s->execute([(int)$b['id']]);json_out(['ok'=>true]);}$title=trim((string)($b['title']??''));$url=trim((string)($b['url']??''));if($title===''||!filter_var($url,FILTER_VALIDATE_URL)||!in_array(parse_url($url,PHP_URL_SCHEME),['http','https'],true))json_out(['error'=>'Укажите название и корректный URL http/https'],400);$cat=trim((string)($b['category']??'Общее'));$icon=trim((string)($b['icon']??'🔗'));if(!empty($b['id'])){$s=$db->prepare('UPDATE bookmarks SET title=?,url=?,category=?,icon=? WHERE id=?');$s->execute([$title,$url,$cat,$icon,(int)$b['id']]);}else{$s=$db->prepare('INSERT INTO bookmarks(title,url,category,icon) VALUES(?,?,?,?)');$s->execute([$title,$url,$cat,$icon]);}json_out(['ok'=>true]); }
if ($action==='stacks') {
  $dir=getenv('APP_STACKS')?:dirname(__DIR__).'/stacks';@mkdir($dir,0770,true);
  if($_SERVER['REQUEST_METHOD']==='GET'){
    if(isset($_GET['id'])){$q=$db->prepare('SELECT id,name,compose_yaml,updated_at FROM stacks WHERE id=?');$q->execute([(int)$_GET['id']]);$one=$q->fetch(PDO::FETCH_ASSOC);if(!$one)json_out(['error'=>'Проект не найден'],404);json_out($one);}
    $items=$db->query('SELECT id,name,updated_at FROM stacks ORDER BY name')->fetchAll(PDO::FETCH_ASSOC);
    foreach($items as &$item){$path=$dir.'/'.$item['name'].'.yml';$r=is_file($path)?shell_run(['docker','compose','-p',$item['name'],'-f',$path,'ps','--format','json'],15):['out'=>'','err'=>''];$item['services']=[];foreach(preg_split('/\r?\n/',trim($r['out'])) as $line){$v=json_decode($line,true);if($v)$item['services'][]=$v;}}
    unset($item);json_out($items);
  }
  csrf_check();$b=json_decode(file_get_contents('php://input'),true)?:[];$op=(string)($b['op']??'');$id=(int)($b['id']??0);
  if(in_array($op,['start','stop','restart','down'],true)){$q=$db->prepare('SELECT name FROM stacks WHERE id=?');$q->execute([$id]);$name=$q->fetchColumn();if(!$name)json_out(['error'=>'Проект не найден'],404);$path=$dir.'/'.$name.'.yml';if(!is_file($path))json_out(['error'=>'Compose-файл не найден'],404);$r=shell_run(['docker','compose','-p',$name,'-f',$path,$op],$op==='down'?120:60);json_out(['ok'=>$r['code']===0,'output'=>$r['out'],'error'=>$r['err']],$r['code']===0?200:400);}
  if($op==='delete'){$q=$db->prepare('SELECT name FROM stacks WHERE id=?');$q->execute([$id]);$name=$q->fetchColumn();if(!$name)json_out(['error'=>'Проект не найден'],404);$path=$dir.'/'.$name.'.yml';if(is_file($path)){$r=shell_run(['docker','compose','-p',$name,'-f',$path,'down'],120);if($r['code']!==0)json_out(['error'=>'Не удалось остановить проект: '.$r['err']],400);@unlink($path);}$d=$db->prepare('DELETE FROM stacks WHERE id=?');$d->execute([$id]);json_out(['ok'=>true,'message'=>'Compose-проект удалён. Именованные volumes и образы сохранены.']);}
  $name=strtolower(trim((string)($b['name']??'')));$yaml=(string)($b['yaml']??'');$editId=(int)($b['id']??0);
  if(!preg_match('/^[a-z0-9][a-z0-9_-]{1,39}$/',$name)||strlen($yaml)>100000)json_out(['error'=>'Имя проекта: 2–40 символов a-z, 0-9, _ и -. Compose до 100 КБ.'],400);
  if($editId){$q=$db->prepare('SELECT name FROM stacks WHERE id=?');$q->execute([$editId]);$oldName=$q->fetchColumn();if(!$oldName)json_out(['error'=>'Проект для редактирования не найден'],404);if($oldName!==$name)json_out(['error'=>'Имя существующего Compose-проекта менять нельзя: оно используется Docker для группировки контейнеров и томов. Создайте новый проект, если нужно другое имя.'],400);}
  $path=$dir.'/'.$name.'.yml';$tmp=$path.'.tmp';if(file_put_contents($tmp,$yaml,LOCK_EX)===false)json_out(['error'=>'Не удалось записать Compose-файл'],500);$check=shell_run(['docker','compose','-p',$name,'-f',$tmp,'config','--quiet'],30);if($check['code']!==0){@unlink($tmp);json_out(['error'=>'Compose validation: '.$check['err']],400);}if(!rename($tmp,$path)){@unlink($tmp);json_out(['error'=>'Не удалось сохранить Compose-файл'],500);}
  if($editId){$s=$db->prepare('UPDATE stacks SET name=?,compose_yaml=?,updated_at=CURRENT_TIMESTAMP WHERE id=?');$s->execute([$name,$yaml,$editId]);}
  else{$s=$db->prepare('INSERT INTO stacks(name,compose_yaml,updated_at) VALUES(?,?,CURRENT_TIMESTAMP) ON CONFLICT(name) DO UPDATE SET compose_yaml=excluded.compose_yaml,updated_at=CURRENT_TIMESTAMP');$s->execute([$name,$yaml]);}
  if($op==='up'||$op==='save-up'){$r=shell_run(['docker','compose','-p',$name,'-f',$path,'up','-d'],180);json_out(['ok'=>$r['code']===0,'output'=>$r['out'],'error'=>$r['err']],$r['code']===0?200:400);}json_out(['ok'=>true]);
}
json_out(['error'=>'Неизвестное действие'],404);
