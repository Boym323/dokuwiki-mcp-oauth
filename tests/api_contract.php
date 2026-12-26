<?php
declare(strict_types=1);
require __DIR__.'/../src/ToolPolicy.php';
require __DIR__.'/../src/ResourceRegistry.php';
require __DIR__.'/../src/Upstream.php';
require __DIR__.'/../src/PageWriteHandler.php';
require __DIR__.'/../src/MediaInventory.php';
require __DIR__.'/../src/MediaReadHandler.php';
use DokuWikiMcpOAuth\ToolPolicy;

function ensure(bool $ok,string $label): void {
    if(!$ok) throw new RuntimeException($label);
}
// Explicit v0.8.0 baseline. Changes require deliberate contract review.
$groups=[
    ['scopes'=>['wiki:read'],'tools'=>['core_getAccessStatus','core_whoAmI','core_getWikiVersion','core_aclCheck',
        'core_listPages','core_searchPages','core_getPage','core_getPageInfo','core_getPageHistory','core_getPageLinks','core_getRecentPageChanges']],
    ['scopes'=>['wiki:read','wiki:write'],'tools'=>['core_savePage','core_appendPage']],
    ['scopes'=>['wiki:read','wiki:write','wiki:delete'],'tools'=>['core_deletePage']],
    ['scopes'=>['wiki:read','wiki:media:read'],'tools'=>['core_listMedia','core_getMediaInfo','core_getMediaHistory','core_getMediaUsage',
        'core_getMedia','core_searchMedia','core_getMediaInventory','core_auditMedia','core_getMediaDigest','core_getMediaDownloadLink',
        'core_probeMediaFile','core_openMediaPicker','core_pickerProbeMediaFile','core_inspectMediaFile','core_pickerExportMedia']],
    ['scopes'=>['wiki:read','wiki:media:write'],'tools'=>['core_preflightMediaUpload','core_uploadMedia','core_replaceMedia','core_deleteMedia',
        'core_restoreMedia','core_uploadMediaFile','core_replaceMediaFile','core_pickerUploadMediaFile','core_pickerReplaceMediaFile','core_uploadMediaFiles']],
    ['scopes'=>['wiki:read','wiki:media:read','wiki:media:write'],'tools'=>['core_copyMedia','core_moveMedia','core_preflightMediaMove']],
    ['scopes'=>['wiki:read','wiki:write','wiki:media:read'],'tools'=>['core_appendMediaLinks']],
];
$all=['wiki:read','wiki:write','wiki:delete','wiki:media:read','wiki:media:write'];
foreach($groups as $g) foreach($g['tools'] as $name) {
    $expected=$g['scopes'];$actual=ToolPolicy::requiredScopes($name);
    sort($expected);sort($actual);
    ensure($actual===$expected,'scope contract changed for '.$name);
}
for($mask=0;$mask<32;$mask++) {
    $scopes=[];
    foreach($all as $i=>$scope) if($mask&(1<<$i)) $scopes[]=$scope;
    $expected=[];
    foreach($groups as $g) if(!array_diff($g['scopes'],$scopes)) $expected=array_merge($expected,$g['tools']);
    $actual=ToolPolicy::allowedTools($scopes);
    sort($expected);sort($actual);
    ensure($actual===$expected,'discovery contract changed for scope mask '.$mask);
}
ensure(ToolPolicy::PICKER_URI==='ui://mcpoauth/media-picker.html','picker resource URI changed');
ensure(ToolPolicy::supportsMediaRead('Release 2026-07-14c "Mort"'),'known media ACL baseline changed');
ensure(ToolPolicy::supportsMediaRead('Release 2026-07-14d "Mort"'),'Mort d media compatibility regression');
foreach(ToolPolicy::MEDIA_RELEASES as $version=>$commit) {
    ensure(ToolPolicy::supportsMediaRead($version) && preg_match('/^[a-f0-9]{40}$/D',$commit)===1,'invalid reviewed release registry');
    ensure(!ToolPolicy::supportsMediaRead($version.' '),'non-exact reviewed version allowed');
}
foreach(ToolPolicy::MEDIA_ARCHIVE_SHA256 as $version=>$digest) {
    ensure(isset(ToolPolicy::MEDIA_RELEASES[$version]) && preg_match('/^[a-f0-9]{64}$/D',$digest)===1,'invalid archive pin');
}
foreach(['Release 2026-07-14 "Mort"','Release 2026-07-14b "Mort"','Release 9999-12-31z "Unreviewed"','Release 2026-07-14d "Mort" ','Git 2026-07-14d "Mort"',true,[], 'unreviewed',null] as $v)
    ensure(!ToolPolicy::supportsMediaRead($v),'unreviewed media version allowed');
$resource=['uri'=>'ui://mcpoauth/media-picker.html','name'=>'DokuWiki attachment picker','mimeType'=>'text/html;profile=mcp-app'];
$registry=\DokuWikiMcpOAuth\ResourceRegistry::class;
ensure($registry::response('resources/list',7,false)===['jsonrpc'=>'2.0','id'=>7,'result'=>['resources'=>[]]],'unavailable list shape changed');
ensure($registry::response('resources/read','req',false)===['jsonrpc'=>'2.0','id'=>'req','error'=>['code'=>-32602,'message'=>'Resource unavailable']],'unavailable read error changed');
ensure($registry::response('resources/list',7,true)===['jsonrpc'=>'2.0','id'=>7,'result'=>['resources'=>[$resource]]],'resource list shape changed');
$resource['text']=file_get_contents(__DIR__.'/../src/media-picker.html');
$resource['_meta']=['ui'=>['prefersBorder'=>true,'csp'=>['connectDomains'=>[],'resourceDomains'=>[]]],
    'openai/widgetCSP'=>['connect_domains'=>[],'resource_domains'=>[]]];
ensure($registry::response('resources/read','req',true)===['jsonrpc'=>'2.0','id'=>'req','result'=>['contents'=>[$resource]]],'resource read shape or CSP changed');
try {$registry::response('tools/call',7,true);throw new RuntimeException('unexpected method allowed');}
catch(DomainException) {}
$pages=\DokuWikiMcpOAuth\PageWriteHandler::class;
$args=['page'=>'fixture:one','text'=>'fixture','expected_revision'=>1,'expected_hash'=>str_repeat('a',32)];
$calls=[];
$writer=static function(string $name,array $received) use (&$calls): void {$calls[]=[$name,$received];};
foreach(['core_savePage','core_appendPage','core_deletePage'] as $name) {
    $expected=['jsonrpc'=>'2.0','id'=>'page-request','result'=>['content'=>[['type'=>'text','text'=>$name==='core_deletePage'?
        'Page deletion confirmed. Historical revision retained.':'Page write confirmed. Re-read the page and its revision.']],'isError'=>false]];
    ensure($pages::response($name,$args,'page-request',$writer)===$expected,'page response shape changed '.$name);
}
ensure($calls===[['core_savePage',$args],['core_appendPage',$args],['core_deletePage',$args]],'writer invoked exactly once with unchanged arguments');
$failures=0;
$unconfirmed=static function() use (&$failures): void {
    $failures++;throw new \DokuWikiMcpOAuth\WikiToolException('write_confirmation_failed');
};
ensure($pages::response('core_appendPage',$args,42,$unconfirmed)===['jsonrpc'=>'2.0','id'=>42,'result'=>[
    'content'=>[['type'=>'text','text'=>'write_confirmation_failed — re-read before retrying; do not assume the previous write failed.']],'isError'=>true]],
    'uncertain page mutation response changed');
ensure($failures===1,'ambiguous write must never replay');
try {$pages::response('core_getPage',$args,1,$writer);throw new RuntimeException('unexpected page method allowed');}
catch(DomainException) {}
ensure(count($calls)===3,'unknown operation reached writer');
try {$pages::response('core_savePage',$args,1,static function(): void {throw new RuntimeException('fixture unexpected failure');});
    throw new RuntimeException('unexpected error swallowed');}
catch(RuntimeException $e) {ensure($e->getMessage()==='fixture unexpected failure','unexpected exception changed');}
echo "PASS scope, resource and page mutation response contract\n";
// Extracted media read responses preserve filtering, sorting, limits and failure boundaries.
$mediaArgs=['namespace'=>'docs','depth'=>2,'query'=>'PNG','offset'=>1,'limit'=>1];
$listCalls=[];
$list=static function(string $namespace,int $depth) use (&$listCalls): array {
    $listCalls[]=[$namespace,$depth];
    return [
        ['id'=>'docs:z.png','permission'=>1,'size'=>20],
        ['id'=>'docs:a.png','permission'=>1,'size'=>10],
        ['id'=>'docs:hidden.png','permission'=>0,'size'=>99],
        ['id'=>'docs:other.jpg','permission'=>1,'size'=>5],
    ];
};
$mediaRead=\\DokuWikiMcpOAuth\\MediaReadHandler::class;
$search=$mediaRead::searchResponse($mediaArgs,'media-request',$list);
ensure($search===['jsonrpc'=>'2.0','id'=>'media-request','result'=>['content'=>[['type'=>'text','text'=>json_encode([
    'total'=>2,'offset'=>1,'limit'=>1,'items'=>[['id'=>'docs:z.png','permission'=>1,'size'=>20]],
],JSON_THROW_ON_ERROR)]],'isError'=>false]],'media search response contract changed');
ensure($listCalls===[['docs',2]],'media search must use exact namespace and depth once');
$inventory=$mediaRead::inventoryResponse(['namespace'=>'docs','depth'=>2],9,
    static fn(string $namespace,int $depth)=>[['id'=>'docs:a.png','permission'=>1,'size'=>10]]);
$inventoryValue=json_decode($inventory['result']['content'][0]['text'],true,512,JSON_THROW_ON_ERROR);
ensure($inventory['result']['isError']===false&&$inventoryValue['count']===1&&$inventoryValue['bytes']===10,
    'media inventory response changed');
$invalid=$mediaRead::searchResponse(['query'=>'x'],10,static fn()=>[['id'=>'x','permission'=>0]]);
ensure($invalid['result']['isError']===true&&$invalid['result']['content'][0]['text']==='Media search unavailable.',
    'media search invalid listing response changed');
$busy=false;
try {$mediaRead::inventoryResponse([],11,static function(): void {throw new \\DokuWikiMcpOAuth\\WikiToolException('media_guard_busy');});}
catch(\\DokuWikiMcpOAuth\\WikiToolException $e) {$busy=$e->getMessage()==='media_guard_busy';}
ensure($busy,'media inventory must preserve guard busy propagation');
// Relative microbenchmark of the original inline response construction versus
// the extracted handler with a no-op writer; no native I/O or SLA assertion.
$noop=static function(): void {};
$inline=static function(string $name,array $args,int $id,callable $write): array {
    try {
        $write($name,$args);
        $result=['content'=>[['type'=>'text','text'=>($name==='core_deletePage'?'Page deletion confirmed. Historical revision retained.':'Page write confirmed. Re-read the page and its revision.')]],'isError'=>false];
    } catch(\DokuWikiMcpOAuth\WikiToolException $e) {
        $result=['content'=>[['type'=>'text','text'=>$e->getMessage().' — re-read before retrying; do not assume the previous write failed.']],'isError'=>true];
    }
    return ['jsonrpc'=>'2.0','id'=>$id,'result'=>$result];
};
$measure=static function(callable $fn) use ($args,$noop): float {
    $start=hrtime(true);
    for($i=0;$i<20000;$i++) $fn('core_savePage',$args,$i,$noop);
    return (hrtime(true)-$start)/20000/1000;
};
$before=[];$after=[];
for($i=0;$i<5;$i++) {
    if($i%2===0) {$before[]=$measure($inline);$after[]=$measure([$pages,'response']);}
    else {$after[]=$measure([$pages,'response']);$before[]=$measure($inline);}
}
sort($before);sort($after);
echo 'PASS page handler microbenchmark '.json_encode(['iterations_per_sample'=>20000,'samples'=>5,'before_median_us'=>$before[2],'after_median_us'=>$after[2]],JSON_THROW_ON_ERROR)."\n";
