<?php
declare(strict_types=1);
require __DIR__ . '/../src/ToolPolicy.php';
require __DIR__ . '/../src/MediaInventory.php';
require __DIR__ . '/../src/Upstream.php';
require __DIR__ . '/../src/MediaAudit.php';

use DokuWikiMcpOAuth\ToolPolicy;

$baseRead = ['wiki:read'];
$read = ['wiki:read','wiki:media:read'];
$write = ['wiki:read', 'wiki:write'];
$mediaWrite=['wiki:read','wiki:media:write'];
$sha=str_repeat('a',64);
$call = static fn(string $name, array $args = []) => (object)[
    'jsonrpc' => '2.0', 'method' => 'tools/call',
    'params' => (object)['name' => $name, 'arguments' => (object)$args],
];
$method = static fn(string $name) => (object)['jsonrpc' => '2.0', 'method' => $name];
$file=(object)['download_url'=>'https://example.com/file','file_id'=>'file_fixture'];
$batch=['media_ids'=>['ppstudio:a.pdf','ppstudio:b.pdf'],'files'=>[$file,$file]];
$links=['page'=>'ppstudio:test','media_ids'=>['ppstudio:a.pdf','ppstudio:b.pdf'],'expected_revision'=>123,'expected_hash'=>str_repeat('a',32)];
$linkScopes=['wiki:read','wiki:write','wiki:media:read'];
$delete=['page'=>'playground:test','expected_revision'=>123,'expected_hash'=>str_repeat('a',32),'confirm'=>true];
$deleteScopes=['wiki:read','wiki:write','wiki:delete'];
// Wildcard policy never grants scope or permits wildcard as a tool target.
foreach([
    [[],true,['*'],true],
    [['*'],true,['*'],true],
    [['*'],false,['*'],false],
    [['*'],true,['playground:test'],false],
    [['*','playground:test'],true,['*'],false],
    [['playground:test','*'],true,['*'],false],
    [['playground:*'],true,['*'],false],
] as [$ids,$writes,$writeIds,$expected]) {
    if(ToolPolicy::validDeletePages($ids,$writes,$writeIds)!==$expected)
        throw new RuntimeException('Wildcard delete configuration failed');
}
foreach([
    ['playground:test',true,['*'],['*'],true],
    ['playground:test',false,['*'],['*'],false],
    ['playground:test',true,['*'],[],false],
    ['playground:test',true,['playground:test'],['*'],false],
    ['playground:test',true,['*'],['other'],false],
    ['playground:test',true,['*'],['playground:test'],true],
    ['playground:test',true,['other'],['playground:test'],false],
    ['playground:test',true,['*'],['*','playground:test'],false],
    ['*',true,['*'],['*'],false],
    ['playground:*',true,['*'],['*'],false],
] as [$id,$enabled,$writeIds,$deleteIds,$expected]) {
    if(ToolPolicy::deleteTargetAllowed($id,['enable_writes'=>$enabled,'write_pages'=>$writeIds,'delete_pages'=>$deleteIds])!==$expected)
        throw new RuntimeException('Wildcard deletion target policy failed');
}
echo "PASS wildcard deletion configuration and independent write boundary\n";
$inventoryItems=[
    ['id'=>'wiki:a.pdf','size'=>12,'permission'=>1,'author'=>'private'],
    ['id'=>'wiki:sub:b.pdf','size'=>7,'permission'=>8],
    ['id'=>'wiki:c.txt','size'=>1,'permission'=>1],
];
$report=\DokuWikiMcpOAuth\MediaInventory::summarize($inventoryItems,'wiki',2);
if($report['count']!==3||$report['bytes']!==20||
    $report['by_extension']!==[['extension'=>'pdf','count'=>2,'bytes'=>19],['extension'=>'txt','count'=>1,'bytes'=>1]]||
    $report['by_namespace']!==[['namespace'=>'wiki','count'=>2,'bytes'=>13],['namespace'=>'wiki:sub','count'=>1,'bytes'=>7]]||
    str_contains(json_encode($report),'private')) throw new RuntimeException('Inventory totals or metadata minimization failed');
foreach([
    [['id'=>'secret:a.pdf','size'=>1,'permission'=>1]],
    [['id'=>'wiki:a.pdf','size'=>1,'permission'=>0]],
    [['id'=>'wiki:a.pdf','size'=>-1,'permission'=>1]],
    [$inventoryItems[0],$inventoryItems[0]],
    array_fill(0,10001,$inventoryItems[0]),
    array_map(static fn($n)=>['id'=>'wiki:ns'.$n.':a.pdf','size'=>1,'permission'=>1],range(1,201)),
] as $bad) {
    try {
        \DokuWikiMcpOAuth\MediaInventory::summarize($bad,'wiki',2);
        throw new RuntimeException('Invalid inventory accepted');
    } catch (DomainException) {}
}
echo "PASS inventory totals, minimization and bounds\n";
$audit=\DokuWikiMcpOAuth\MediaAudit::run(['wiki:a.pdf','wiki:b.pdf','wiki:c.pdf'],'duplicates',
    static fn($id,$mode,$cap)=>['ok'=>true,'id'=>$id,'revision'=>123,'size'=>10,'sha256'=>str_repeat($id==='wiki:c.pdf'?'b':'a',64)]);
if(!$audit['complete']||count($audit['duplicate_groups'])!==1||count($audit['duplicate_groups'][0]['members'])!==2)
    throw new RuntimeException('Audit exact duplicates failed');
$audit=\DokuWikiMcpOAuth\MediaAudit::run(['wiki:a.pdf','wiki:b.pdf'],'references',
    static fn($id,$mode,$cap)=>$id==='wiki:a.pdf'?[]:['wiki:example']);
if($audit['items'][0]['reference_state']!=='no_visible_indexed_references'||
    $audit['items'][1]['visible_indexed_reference_count']!==1) throw new RuntimeException('Reference audit failed');
$audit=\DokuWikiMcpOAuth\MediaAudit::run(['wiki:a.pdf','wiki:b.pdf','wiki:c.pdf'],'duplicates',
    static fn($id,$mode,$cap)=>['ok'=>true,'id'=>$id,'revision'=>123,'size'=>$cap,'sha256'=>str_repeat('a',64)]);
if($audit['complete']||$audit['items'][2]['status']!=='not_attempted') throw new RuntimeException('Audit byte bound failed');
$audit=\DokuWikiMcpOAuth\MediaAudit::run(['wiki:a.pdf','wiki:b.pdf'],'duplicates',
    static fn($id,$mode,$cap)=>['ok'=>false,'error'=>'media_guard_busy']);
if($audit['complete']||$audit['items'][0]['status']!=='busy'||$audit['items'][1]['status']!=='not_attempted')
    throw new RuntimeException('Audit busy stop failed');
echo "PASS bounded duplicate and reference audit\n";
$transfer=['media'=>'wiki:copy.pdf','source_media'=>'wiki:source.pdf','source_revision'=>123,'source_sha256'=>$sha];
$transferScopes=['wiki:read','wiki:media:read','wiki:media:write'];
$cases = [
    ['preflight valid',$call('core_preflightMediaUpload',['media'=>'wiki:copy.pdf']),$mediaWrite,true],
    ['preflight read only denied',$call('core_preflightMediaUpload',['media'=>'wiki:copy.pdf']),$read,false],
    ['strict batch flag',$call('core_uploadMediaFiles',$batch+['strict_preflight'=>true]),$mediaWrite,true],
    ['strict batch flag string denied',$call('core_uploadMediaFiles',$batch+['strict_preflight'=>'true']),$mediaWrite,false],
    ['copy valid',$call('core_copyMedia',$transfer),$transferScopes,true],
    ['copy requires read',$call('core_copyMedia',$transfer),$mediaWrite,false],
    ['copy requires write',$call('core_copyMedia',$transfer),$read,false],
    ['copy source equals target',$call('core_copyMedia',array_replace($transfer,['source_media'=>'wiki:copy.pdf'])),$transferScopes,false],
    ['copy source extension differs',$call('core_copyMedia',array_replace($transfer,['source_media'=>'wiki:source.png'])),$transferScopes,false],
    ['copy source traversal',$call('core_copyMedia',array_replace($transfer,['source_media'=>'wiki:../source.pdf'])),$transferScopes,false],
    ['copy 3mf restricted',$call('core_copyMedia',array_replace($transfer,['source_media'=>'wiki:source.3mf','media'=>'wiki:copy.3mf'])),$transferScopes,false],
    ['copy source revision required',$call('core_copyMedia',array_replace($transfer,['source_revision'=>0])),$transferScopes,false],
    ['move preflight valid',$call('core_preflightMediaMove',$transfer),$transferScopes,true],
    ['move preflight requires read',$call('core_preflightMediaMove',$transfer),$mediaWrite,false],
    ['move preflight requires write',$call('core_preflightMediaMove',$transfer),$read,false],
    ['move preflight rejects confirm',$call('core_preflightMediaMove',$transfer+['confirm'=>true]),$transferScopes,false],
    ['move preflight rejects traversal',$call('core_preflightMediaMove',array_replace($transfer,['source_media'=>'wiki:../source.pdf'])),$transferScopes,false],
    ['move explicit',$call('core_moveMedia',$transfer+['confirm'=>true]),$transferScopes,true],
    ['move confirmation required',$call('core_moveMedia',$transfer),$transferScopes,false],
    ['move false confirmation denied',$call('core_moveMedia',$transfer+['confirm'=>false]),$transferScopes,false],
    ['audit read',$call('core_auditMedia',['media_ids'=>['wiki:a.pdf','wiki:b.pdf'],'mode'=>'duplicates']),$read,true],
    ['audit read scope denied',$call('core_auditMedia',['media_ids'=>['wiki:a.pdf'],'mode'=>'references']),$baseRead,false],
    ['audit duplicate IDs denied',$call('core_auditMedia',['media_ids'=>['wiki:a.pdf','wiki:a.pdf'],'mode'=>'duplicates']),$read,false],
    ['audit traversal denied',$call('core_auditMedia',['media_ids'=>['../a.pdf'],'mode'=>'duplicates']),$read,false],
    ['audit invalid mode denied',$call('core_auditMedia',['media_ids'=>['wiki:a.pdf'],'mode'=>'delete']),$read,false],
    ['audit oversized selection denied',$call('core_auditMedia',['media_ids'=>['wiki:a.pdf','wiki:b.pdf','wiki:c.pdf','wiki:d.pdf'],'mode'=>'duplicates']),$read,false],
    ['ten links valid',$call('core_appendMediaLinks',array_replace($links,['media_ids'=>array_map(static fn($n)=>'wiki:a'.$n.'.pdf',range(1,10))])),$linkScopes,true],
    ['eleven links denied',$call('core_appendMediaLinks',array_replace($links,['media_ids'=>array_map(static fn($n)=>'wiki:a'.$n.'.pdf',range(1,11))])),$linkScopes,false],
    ['inventory read',$call('core_getMediaInventory',['namespace'=>'wiki','depth'=>2]),$read,true],
    ['inventory denied without media read',$call('core_getMediaInventory',[]),$baseRead,false],
    ['inventory depth bound',$call('core_getMediaInventory',['depth'=>4]),$read,false],
    ['inventory traversal denied',$call('core_getMediaInventory',['namespace'=>'../secret']),$read,false],
    ['inventory extra arg denied',$call('core_getMediaInventory',['hash'=>true]),$read,false],
    ['explicit delete valid',$call('core_deletePage',$delete),$deleteScopes,true],
    ['delete denied without delete scope',$call('core_deletePage',$delete),$write,false],
    ['delete denied without write scope',$call('core_deletePage',$delete),['wiki:read','wiki:delete'],false],
    ['delete denied without read scope',$call('core_deletePage',$delete),['wiki:write','wiki:delete'],false],
    ['delete confirmation required',$call('core_deletePage',array_replace($delete,['confirm'=>false])),$deleteScopes,false],
    ['delete revision zero denied',$call('core_deletePage',array_replace($delete,['expected_revision'=>0])),$deleteScopes,false],
    ['delete malformed hash denied',$call('core_deletePage',array_replace($delete,['expected_hash'=>''])),$deleteScopes,false],
    ['delete wildcard denied',$call('core_deletePage',array_replace($delete,['page'=>'*'])),$deleteScopes,false],
    ['delete traversal denied',$call('core_deletePage',array_replace($delete,['page'=>'../test'])),$deleteScopes,false],
    ['delete cannot supply text',$call('core_deletePage',$delete+['text'=>'']),$deleteScopes,false],
    ['blank save valid preconditions denied',$call('core_savePage',['page'=>'playground:test','text'=>'','expected_revision'=>123,'expected_hash'=>str_repeat('a',32)]),$deleteScopes,false],
    ['whitespace save valid preconditions denied',$call('core_savePage',['page'=>'playground:test','text'=>" \n",'expected_revision'=>123,'expected_hash'=>str_repeat('a',32)]),$deleteScopes,false],
    ['batch upload valid',$call('core_uploadMediaFiles',$batch),$mediaWrite,true],
    ['batch denied without media write',$call('core_uploadMediaFiles',$batch),$read,false],
    ['batch mismatched counts',$call('core_uploadMediaFiles',array_replace($batch,['files'=>[$file]])),$mediaWrite,false],
    ['batch duplicate target',$call('core_uploadMediaFiles',array_replace($batch,['media_ids'=>['ppstudio:a.pdf','ppstudio:a.pdf']])),$mediaWrite,false],
    ['batch invalid descriptor',$call('core_uploadMediaFiles',array_replace($batch,['files'=>[$file,'file_fixture']])),$mediaWrite,false],
    ['batch traversal',$call('core_uploadMediaFiles',array_replace($batch,['media_ids'=>['ppstudio:a.pdf','../b.pdf']])),$mediaWrite,false],
    ['batch oversized',$call('core_uploadMediaFiles',['media_ids'=>['a:a.pdf','a:b.pdf','a:c.pdf','a:d.pdf'],'files'=>[$file,$file,$file,$file]]),$mediaWrite,false],
    ['link append valid',$call('core_appendMediaLinks',$links),$linkScopes,true],
    ['link append requires media read',$call('core_appendMediaLinks',$links),$write,false],
    ['link append requires page write',$call('core_appendMediaLinks',$links),$read,false],
    ['link append requires existing page',$call('core_appendMediaLinks',array_replace($links,['expected_revision'=>0,'expected_hash'=>''])),$linkScopes,false],
    ['link append rejects markup injection',$call('core_appendMediaLinks',array_replace($links,['media_ids'=>['ppstudio:a.pdf}}']])), $linkScopes,false],
    ['link append rejects free text',$call('core_appendMediaLinks',$links+['text'=>'injected']),$linkScopes,false],
    ['read', $call('core_getPage', ['page' => 'nodered']), $read, true],
    ['list', $method('tools/list'), $read, true],
    ['no scope', $method('tools/list'), [], false],
    ['write-only scope', $call('core_getPage'), ['wiki:write'], false],
    ['read cannot write', $call('core_savePage', ['page' => 'test', 'text' => 'x','expected_revision'=>0,'expected_hash'=>'']), $read, false],
    ['valid write', $call('core_savePage', ['page' => 'test', 'text' => 'x','expected_revision'=>0,'expected_hash'=>'']), $write, true],
    ['append', $call('core_appendPage', ['page' => 'test', 'text' => 'x','expected_revision'=>0,'expected_hash'=>'']), $write, true],
    ['empty write', $call('core_savePage', ['page' => 'test', 'text' => '']), $write, false],
    ['whitespace write', $call('core_savePage', ['page' => 'test', 'text' => " \n\t"]), $write, false],
    ['unicode whitespace', $call('core_savePage', ['page' => 'test', 'text' => "\u{00a0}"]), $write, false],
    ['missing page', $call('core_savePage', ['text' => 'x','expected_revision'=>0,'expected_hash'=>'']), $write, false],
    ['invalid text type', $call('core_savePage', ['page' => 'test', 'text' => 42]), $write, false],
    ['missing expected revision', $call('core_savePage', ['page'=>'test','text'=>'x']), $write, false],
    ['extra ACL user', $call('core_aclCheck', ['page'=>'test','user'=>'admin']), $read, false],
    ['extra RPC arg', $call('core_getPage', ['page'=>'test','unknown'=>true]), $read, false],
    ['existing page write', $call('core_savePage', ['page'=>'test','text'=>'x','expected_revision'=>123,'expected_hash'=>str_repeat('a',32)]), $write, true],
    ['raw RPC bypass', $method('core.savePage'), $write, false],
    ['admin method', $call('plugin_acl_addAcl'), $write, false],
    ['media list', $call('core_listMedia', ['namespace'=>'ppstudio','depth'=>2]), $read, true],
    ['media root', $call('core_listMedia'), $read, true],
    ['media info', $call('core_getMediaInfo', ['media'=>'ppstudio:logo.png','hash'=>true]), $read, true],
    ['media no scope', $call('core_listMedia'), [], false],
    ['page-only read cannot list media', $call('core_listMedia'), $baseRead, false],
    ['page-only read cannot download media', $call('core_getMedia',['media'=>'wiki:fixture.png']), $baseRead, false],
    ['page-only read cannot open picker', $call('core_openMediaPicker'), $baseRead, false],
    ['page-only grant can discover static picker template', $method('resources/list'), $baseRead, true],
    ['page-only grant can read exact static picker template', (object)['jsonrpc'=>'2.0','method'=>'resources/read','params'=>(object)['uri'=>ToolPolicy::PICKER_URI]], $baseRead, true],
    ['no scope cannot read static picker template', (object)['jsonrpc'=>'2.0','method'=>'resources/read','params'=>(object)['uri'=>ToolPolicy::PICKER_URI]], [], false],
    ['page-only grant cannot read arbitrary resource', (object)['jsonrpc'=>'2.0','method'=>'resources/read','params'=>(object)['uri'=>'file:///etc/passwd']], $baseRead, false],
    ['media read scope can list resources', $method('resources/list'), $read, true],
    ['media-write scope alone cannot read media', $call('core_getMedia',['media'=>'wiki:fixture.png']), $mediaWrite, false],
    ['media-read scope cannot upload', $call('core_uploadMedia',['media'=>'ppstudio:logo.png','base64'=>'YWJj','sha256'=>$sha]),$read,false],
    ['access status base read', $call('core_getAccessStatus'), $baseRead, true],
    ['access status extra args denied', $call('core_getAccessStatus',['token'=>'fixture']), $baseRead, false],
    ['media traversal', $call('core_getMediaInfo', ['media'=>'ppstudio:../logo.png']), $read, false],
    ['media wildcard', $call('core_listMedia', ['namespace'=>'ppstudio:*']), $read, false],
    ['media url encoded', $call('core_getMediaInfo', ['media'=>'ppstudio:%2e%2e']), $read, false],
    ['media missing ID', $call('core_getMediaInfo'), $read, false],
    ['media regex denied', $call('core_listMedia', ['pattern'=>'.*']), $read, false],
    ['media unbounded depth', $call('core_listMedia', ['depth'=>0]), $read, false],
    ['media excessive depth', $call('core_listMedia', ['depth'=>4]), $read, false],
    ['media author denied', $call('core_getMediaInfo', ['media'=>'ppstudio:logo.png','author'=>true]), $read, false],
    ['media binary read', $call('core_getMedia', ['media'=>'ppstudio:logo.png']), $read, true],
    ['media binary no scope', $call('core_getMedia', ['media'=>'ppstudio:logo.png']), [], false],
    ['media binary extra arg', $call('core_getMedia', ['media'=>'ppstudio:logo.png','path'=>'/tmp']), $read, false],
    ['media history', $call('core_getMediaHistory', ['media'=>'ppstudio:logo.png','first'=>1]), $read, true],
    ['media history excessive offset', $call('core_getMediaHistory', ['media'=>'ppstudio:logo.png','first'=>10001]), $read, false],
    ['media usage', $call('core_getMediaUsage', ['media'=>'ppstudio:logo.png']), $read, true],
    ['media usage permission override denied', $call('core_getMediaUsage', ['media'=>'ppstudio:logo.png','ignore_perms'=>true]), $read, false],
    ['media literal search', $call('core_searchMedia', ['namespace'=>'ppstudio','query'=>'logo','depth'=>2,'limit'=>10,'offset'=>0]), $read, true],
    ['media search regex denied', $call('core_searchMedia', ['query'=>'a.*']), $read, false],
    ['media search query required', $call('core_searchMedia'), $read, false],
    ['media search whitespace denied', $call('core_searchMedia', ['query'=>' ']), $read, false],
    ['media search result limit', $call('core_searchMedia', ['query'=>'png','limit'=>101]), $read, false],
    ['media search offset limit', $call('core_searchMedia', ['query'=>'png','offset'=>10001]), $read, false],
    ['media search depth limit', $call('core_searchMedia', ['query'=>'png','depth'=>0]), $read, false],
    ['dedicated media scope upload', $call('core_uploadMedia',['media'=>'ppstudio:logo.png','base64'=>'YWJj','sha256'=>$sha]),$mediaWrite,true],
    ['page scope cannot upload', $call('core_uploadMedia',['media'=>'ppstudio:logo.png','base64'=>'YWJj','sha256'=>$sha]),$write,false],
    ['media scope cannot edit page', $call('core_savePage',['page'=>'test','text'=>'x','expected_revision'=>0,'expected_hash'=>'']),$mediaWrite,false],
    ['media scope requires read', $call('core_uploadMedia',['media'=>'ppstudio:logo.png','base64'=>'YWJj','sha256'=>$sha]),['wiki:media:write'],false],
    ['media upload root denied', $call('core_uploadMedia',['media'=>'logo.png','base64'=>'YWJj','sha256'=>$sha]),$mediaWrite,false],
    ['media double extension denied', $call('core_uploadMedia',['media'=>'ppstudio:logo.php.png','base64'=>'YWJj','sha256'=>$sha]),$mediaWrite,false],
    ['media upload hash required', $call('core_uploadMedia',['media'=>'ppstudio:logo.png','base64'=>'YWJj']),$mediaWrite,false],
    ['media upload bound', $call('core_uploadMedia',['media'=>'ppstudio:logo.png','base64'=>str_repeat('A',87388),'sha256'=>$sha]),$mediaWrite,false],
    ['media replace precondition required', $call('core_replaceMedia',['media'=>'ppstudio:logo.png','base64'=>'YWJj','sha256'=>$sha]),$mediaWrite,false],
    ['media replace valid', $call('core_replaceMedia',['media'=>'ppstudio:logo.png','base64'=>'YWJj','sha256'=>$sha,'expected_revision'=>123,'expected_sha256'=>$sha]),$mediaWrite,true],
    ['media deletion absent denied', $call('core_deleteMedia',['media'=>'ppstudio:logo.png','expected_revision'=>0,'expected_sha256'=>'']),$mediaWrite,false],
    ['media delete valid', $call('core_deleteMedia',['media'=>'ppstudio:logo.png','expected_revision'=>123,'expected_sha256'=>$sha]),$mediaWrite,true],
    ['media restore valid', $call('core_restoreMedia',['media'=>'ppstudio:logo.png','source_revision'=>123,'source_sha256'=>$sha,'expected_revision'=>0,'expected_sha256'=>'']),$mediaWrite,true],
    ['media restore source hash required', $call('core_restoreMedia',['media'=>'ppstudio:logo.png','source_revision'=>123,'expected_revision'=>0,'expected_sha256'=>'']),$mediaWrite,false],
    ['shape inspector accepts object',$call('core_inspectMediaFile',['file'=>(object)['unexpected'=>'fixture']]),$read,true],
    ['shape inspector accepts array',$call('core_inspectMediaFile',['file'=>[(object)['fileId'=>'fixture']]]),$read,true],
    ['shape inspector accepts null',$call('core_inspectMediaFile',['file'=>null]),$read,true],
    ['shape inspector missing file denied',$call('core_inspectMediaFile',[]),$read,false],
    ['shape inspector extra argument denied',$call('core_inspectMediaFile',['file'=>'file_fixture','media'=>'wiki:fixture.png']),$read,false],
    ['shape inspector no scope denied',$call('core_inspectMediaFile',['file'=>'file_fixture']),[],false],
    ['malformed upload remains denied',$call('core_uploadMediaFile',['media'=>'ppstudio:logo.png','file'=>[(object)['fileId'=>'fixture']]]),$mediaWrite,false],
    ['bare file ID diagnostic only',$call('core_probeMediaFile',['file'=>'file_fixture']),$read,true],
    ['bare URL diagnostic denied',$call('core_probeMediaFile',['file'=>'https://example.com/file']),$read,false],
    ['bare ID picker probe denied',$call('core_pickerProbeMediaFile',['file'=>'file_fixture']),$read,false],
    ['private export requires media read',$call('core_pickerExportMedia',['media'=>'wiki:fixture.png']),$baseRead,false],
    ['private export read scope',$call('core_pickerExportMedia',['media'=>'wiki:fixture.png','rev'=>0]),$read,true],
    ['private export traversal denied',$call('core_pickerExportMedia',['media'=>'wiki:../fixture.png']),$read,false],
    ['private export extra argument denied',$call('core_pickerExportMedia',['media'=>'wiki:fixture.png','limit'=>999999]),$read,false],
    ['picker opening read scope',$call('core_openMediaPicker',[]),$read,true],
    ['picker probe read',$call('core_pickerProbeMediaFile',['file'=>(object)['download_url'=>'https://example.com/file','file_id'=>'file_fixture']]),$read,true],
    ['picker upload scope denied',$call('core_pickerUploadMediaFile',['media'=>'ppstudio:logo.png','file'=>(object)['download_url'=>'https://example.com/file','file_id'=>'file_fixture']]),$read,false],
    ['picker upload dedicated scope',$call('core_pickerUploadMediaFile',['media'=>'ppstudio:logo.png','file'=>(object)['download_url'=>'https://example.com/file','file_id'=>'file_fixture']]),$mediaWrite,true],
    ['picker upload bare ID denied',$call('core_pickerUploadMediaFile',['media'=>'ppstudio:logo.png','file'=>'file_fixture']),$mediaWrite,false],
    ['picker replace preconditions required',$call('core_pickerReplaceMediaFile',['media'=>'ppstudio:logo.png','file'=>(object)['download_url'=>'https://example.com/file','file_id'=>'file_fixture']]),$mediaWrite,false],
    ['file origin probe read',$call('core_probeMediaFile',['file'=>(object)['download_url'=>'https://example.com/file','file_id'=>'file_123']]),$read,true],
    ['file origin probe missing file',$call('core_probeMediaFile',[]),$read,false],
    ['file origin probe unexpected argument',$call('core_probeMediaFile',['file'=>(object)['download_url'=>'https://example.com/file','file_id'=>'file_123'],'media'=>'ppstudio:logo.png']),$read,false],
    ['file input valid',$call('core_uploadMediaFile',['media'=>'ppstudio:logo.png','file'=>(object)['download_url'=>'https://example.com/file','file_id'=>'file_123']]),$mediaWrite,true],
    ['opaque provider ID accepted',$call('core_uploadMediaFile',['media'=>'ppstudio:logo.png','file'=>(object)['download_url'=>'https://example.com/file','file_id'=>'opaque:provider/file.id=+']]),$mediaWrite,true],
    ['empty provider metadata accepted',$call('core_probeMediaFile',['file'=>(object)['download_url'=>'https://example.com/file','file_id'=>'']]),$read,true],
    ['long opaque provider ID accepted',$call('core_probeMediaFile',['file'=>(object)['download_url'=>'https://example.com/file','file_id'=>str_repeat('x',1024)]]),$read,true],
    ['oversized provider metadata denied',$call('core_probeMediaFile',['file'=>(object)['download_url'=>'https://example.com/file','file_id'=>str_repeat('x',8193)]]),$read,false],
    ['nonstring provider metadata denied',$call('core_uploadMediaFile',['media'=>'ppstudio:logo.png','file'=>(object)['download_url'=>'https://example.com/file','file_id'=>123]]),$mediaWrite,false],
    ['file input missing id',$call('core_uploadMediaFile',['media'=>'ppstudio:logo.png','file'=>(object)['download_url'=>'https://example.com/file']]),$mediaWrite,false],
    ['file input extra field',$call('core_uploadMediaFile',['media'=>'ppstudio:logo.png','file'=>(object)['download_url'=>'https://example.com/file','file_id'=>'file_123','headers'=>'bad']]),$mediaWrite,false],
    ['file input page scope denied',$call('core_uploadMediaFile',['media'=>'ppstudio:logo.png','file'=>(object)['download_url'=>'https://example.com/file','file_id'=>'file_123']]),$write,false],
    ['file input replace requires preconditions',$call('core_replaceMediaFile',['media'=>'ppstudio:logo.png','file'=>(object)['download_url'=>'https://example.com/file','file_id'=>'file_123']]),$mediaWrite,false],
    ['digest read',$call('core_getMediaDigest',['media'=>'ppstudio:logo.png']),$read,true],
    ['download link read',$call('core_getMediaDownloadLink',['media'=>'ppstudio:logo.png']),$read,true],
    ['internal digest denied',$call('plugin_mcpoauth_mediaDigest',['media'=>'ppstudio:logo.png']),$read,false],
    ['internal deleted history denied',$call('plugin_mcpoauth_deletedMediaHistory',['media'=>'ppstudio:logo.png']),$read,false],
    ['internal intent denied', $call('plugin_mcpoauth_executeMediaIntent',['nonce'=>$sha]),$mediaWrite,false],
    ['media upload denied', $call('core_saveMedia', ['media'=>'ppstudio:logo.png']), $write, false],
    ['media deletion', $call('core_deleteMedia'), $write, false],
    ['rename', $call('plugin_move_renamePage'), $write, false],
    ['unknown tool', $call('other'), $write, false],
    ['batch', [$call('core_getPage')], $read, false],
    ['malformed params', (object)['jsonrpc' => '2.0', 'method' => 'tools/call', 'params' => []], $read, false],
];
foreach ($cases as [$label, $request, $scopes, $expected]) {
    try {
        ToolPolicy::assertAllowed($request, $scopes);
        $actual = true;
    } catch (DomainException) {
        $actual = false;
    }
    if ($actual !== $expected) {
        fwrite(STDERR, "FAIL: $label\n");
        exit(1);
    }
    echo "PASS: $label\n";
}
if (in_array('core_savePage', ToolPolicy::allowedTools($read), true)
    || !in_array('core_savePage', ToolPolicy::allowedTools($write), true)) {
    fwrite(STDERR, "FAIL: tool list scopes\n");
    exit(1);
}
echo "PASS: tool list scopes\n";

if (!ToolPolicy::supportsMediaRead('Release 2026-07-14c "Mort"')
    || !ToolPolicy::supportsMediaRead('Release 2026-07-14d "Mort"')
    || ToolPolicy::supportsMediaRead('Release 9999-12-31z "Unreviewed"')
    || ToolPolicy::supportsMediaRead('Release 2026-07-14d "Mort" ')
    || ToolPolicy::supportsMediaRead('Release 2026-07-14b "Mort"')
    || ToolPolicy::supportsMediaRead(null)
    || ToolPolicy::supportsMediaRead('unknown')) {
    fwrite(STDERR, "FAIL: media version gate\n");
    exit(1);
}
echo "PASS: media version gate\n";

foreach(range(0,31) as $mask) {
    $all=['wiki:read','wiki:write','wiki:media:read','wiki:media:write','wiki:delete'];$scopes=[];
    foreach($all as $i=>$scope) if($mask&(1<<$i)) $scopes[]=$scope;
    $allowed=ToolPolicy::allowedTools($scopes);
    foreach(['core_getPage'=>1,'core_savePage'=>3,'core_getMedia'=>5,'core_uploadMedia'=>9,'core_getAccessStatus'=>1,'core_uploadMediaFiles'=>9,'core_preflightMediaUpload'=>9,'core_copyMedia'=>13,'core_moveMedia'=>13,'core_preflightMediaMove'=>13,'core_auditMedia'=>5,'core_getMediaInventory'=>5,'core_appendMediaLinks'=>7,'core_deletePage'=>19] as $name=>$bits) {
        if(in_array($name,$allowed,true)!==(($mask&$bits)===$bits)) throw new RuntimeException('Scope matrix failed');
    }
}
echo "PASS all 32 combinations of five OAuth scopes\n";

foreach(['core_uploadMediaFiles'=>$batch,'core_appendMediaLinks'=>$links] as $name=>$args) {
    try {ToolPolicy::assertAllowed($call($name,$args),['wiki:read','wiki:write','wiki:media:read','wiki:media:write'],true);throw new RuntimeException('Composite native intent accepted');}
    catch(DomainException) {echo 'PASS: composite private intent denied '.$name.PHP_EOL;}
}
