<?php
declare(strict_types=1);
require __DIR__.'/../src/ToolPolicy.php';
require __DIR__.'/../src/Monitoring.php';
use DokuWikiMcpOAuth\Monitoring;
function check(bool $ok,string $label): void {if(!$ok) {fwrite(STDERR,"FAIL: $label\n");exit(1);}echo "PASS: $label\n";}
$dir=sys_get_temp_dir().'/mcp-monitor-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
try {
    $c=['state_dir'=>$dir,'monitor_retention_days'=>2];
    $r=['ts'=>time(),'method'=>'tools/call','tool'=>'core_getPage','outcome'=>'ok','http'=>200,'in'=>123,'out'=>456,'ms'=>30];
    check(Monitoring::record($c,$r),'record fixed metadata');
    $bad=$r;$bad['tool']='secret-user-input';
    check(!Monitoring::record($c,$bad),'reject unknown tool');
    $bad=$r;$bad['token']='secret';
    check(!Monitoring::record($c,$bad),'reject arbitrary fields');
    $old=$dir.'/monitor-'.gmdate('Y-m-d',time()-3*86400).'.txt';
    file_put_contents($old,'old');chmod($old,0600);
    $r['outcome']='guard_busy';$r['ms']=40;
    check(Monitoring::record($c,$r),'second record');
    check(!file_exists($old),'prune expired file');
    $s=Monitoring::summary($c);
    check($s['count']===2&&$s['errors']===1&&$s['guard_busy']===1&&$s['in']===246&&$s['out']===912&&$s['ms']===70&&$s['max_ms']===40,'summary counters');
    check(Monitoring::outcome(['result'=>['isError'=>true,'content'=>[['text'=>'media_guard_busy — retry']]]],200)==='guard_busy','tool guard error');
    check(Monitoring::outcome(['error'=>['code'=>-32602]],200)==='rpc_error','JSON RPC error');
    $f=fopen($dir.'/monitor.lock','r+b');flock($f,LOCK_EX);
    check(!Monitoring::record($c,$r),'nonblocking contention');fclose($f);
    check(!Monitoring::record(['state_dir'=>$dir,'monitor_retention_days'=>0],$r),'disabled');
    $p=$dir.'/monitor-'.gmdate('Y-m-d').'.txt';
    check((fileperms($p)&0777)===0600,'private file mode');
    unlink($p);symlink('/dev/null',$p);
    check(!Monitoring::record($c,$r),'reject symlink');
} finally {foreach(glob($dir.'/*')?:[] as $p) unlink($p);rmdir($dir);}
