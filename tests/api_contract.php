<?php
declare(strict_types=1);
require __DIR__.'/../src/ToolPolicy.php';
require __DIR__.'/../src/ResourceRegistry.php';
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
echo "PASS v0.8.0 API scope/discovery contract for all 32 scope combinations and resource response contract\n";
