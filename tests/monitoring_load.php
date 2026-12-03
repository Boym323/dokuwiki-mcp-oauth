<?php
declare(strict_types=1);
require __DIR__.'/../src/ToolPolicy.php';
require __DIR__.'/../src/Monitoring.php';
use DokuWikiMcpOAuth\Monitoring;

function ensure(bool $ok,string $label): void {
    if(!$ok) throw new RuntimeException($label);
}
function configFor(string $dir): array {
    return ['state_dir'=>$dir,'monitor_retention_days'=>2];
}
if(($argv[1]??'')==='worker') {
    $dir=$argv[2];$worker=(int)$argv[3];$mode=$argv[4];$n=(int)$argv[5];
    ensure(file_put_contents($dir.'/ready-'.$worker,'1')===1,'ready');
    $deadline=hrtime(true)+10000000000;
    while(!file_exists($dir.'/go')) {
        ensure(hrtime(true)<$deadline,'start barrier timeout');usleep(1000);
        clearstatcache(true,$dir.'/go');
    }
    $accepted=0;$busy=0;$last=0;
    $c=configFor($dir);
    $start=hrtime(true);
    for($i=0;$i<$n;$i++) {
        if($mode==='read') {
            try {
                $s=Monitoring::summary($c);
                ensure($s['count']>=$last,'summary count decreased');
                ensure($s['in']===$s['count']*17&&$s['out']===$s['count']*29,'inconsistent snapshot');
                $last=$s['count'];$accepted++;
            } catch(RuntimeException $e) {
                if($e->getMessage()!=='Monitoring busy') throw $e;
                $busy++;
            }
        } else {
            $r=['ts'=>time(),'method'=>'tools/call','tool'=>'core_getPage','outcome'=>'ok','http'=>200,
                'in'=>17,'out'=>29,'ms'=>5,'media_in'=>0,'media_out'=>0,'guard_hits'=>0,'hold_ms'=>0];
            if(Monitoring::record($c,$r)) $accepted++; else $busy++;
        }
        usleep(1000);
    }
    echo json_encode(['accepted'=>$accepted,'busy'=>$busy,'elapsed_ms'=>(hrtime(true)-$start)/1000000],JSON_THROW_ON_ERROR);
    exit;
}
$dir=sys_get_temp_dir().'/mcp-monitor-load-'.bin2hex(random_bytes(12));
ensure(mkdir($dir,0700),'fixture directory');
$workers=[];$writers=4;$writes=250;$reads=100;
try {
    for($i=0;$i<=$writers;$i++) {
        $mode=$i===$writers?'read':'write';
        $n=$mode==='read'?$reads:$writes;
        $proc=proc_open([PHP_BINARY,__FILE__,'worker',$dir,(string)$i,$mode,(string)$n],
            [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
        ensure(is_resource($proc),'worker process');
        fclose($pipes[0]);$workers[]=[$proc,$pipes[1],$pipes[2],$mode,$n];
    }
    $deadline=hrtime(true)+10000000000;
    while(count(glob($dir.'/ready-*')?:[])!==count($workers)) {
        ensure(hrtime(true)<$deadline,'worker readiness timeout');usleep(1000);
    }
    ensure(file_put_contents($dir.'/go','1')===1,'release barrier');
    $accepted=0;$dropped=0;$readerAccepted=0;$elapsed=0;
    foreach($workers as $i=>[$proc,$out,$err,$mode,$n]) {
        $raw=stream_get_contents($out);$stderr=stream_get_contents($err);
        fclose($out);fclose($err);
        $rc=proc_close($proc);unset($workers[$i]);
        ensure($rc===0&&$stderr==='','worker failed');
        $r=json_decode($raw,true,16,JSON_THROW_ON_ERROR);
        ensure($r['accepted']+$r['busy']===$n,'worker accounting');
        if($mode==='write') {$accepted+=$r['accepted'];$dropped+=$r['busy'];}
        else $readerAccepted=$r['accepted'];
        $elapsed=max($elapsed,$r['elapsed_ms']);
    }
    ensure($accepted>0&&$readerAccepted>0,'no successful concurrent samples');
    ensure($accepted+$dropped===$writers*$writes,'write accounting');
    $s=Monitoring::summary(configFor($dir));
    ensure($s['count']===$accepted&&$s['in']===$accepted*17&&$s['out']===$accepted*29&&
        $s['ms']===$accepted*5&&$s['errors']===0,'accepted records lost or duplicated');
    $lines=0;
    foreach(glob($dir.'/monitor-????-??-??.txt')?:[] as $path) {
        ensure((fileperms($path)&0777)===0600&&filesize($path)<=Monitoring::MAX_DAY_BYTES,'file protection/cap');
        foreach(file($path) as $line) {
            $r=json_decode($line,true,16,JSON_THROW_ON_ERROR);
            ensure($r['tool']==='core_getPage'&&$r['in']===17&&$r['out']===29,'corrupt concurrent record');
            $lines++;
        }
    }
    ensure($lines===$accepted,'record line count');
    printf("PASS concurrent monitoring: attempted=%d accepted=%d dropped=%d reader_snapshots=%d elapsed_ms=%.1f\n",
        $writers*$writes,$accepted,$dropped,$readerAccepted,$elapsed);
    // Drop rate is observational; best-effort collection intentionally skips
    // busy locks. This test proves integrity of accepted records, not an SLA.
} finally {
    foreach($workers as [$proc,$out,$err]) {
        proc_terminate($proc);fclose($out);fclose($err);proc_close($proc);
    }
    foreach(glob($dir.'/*')?:[] as $p) @unlink($p);
    @rmdir($dir);
}
