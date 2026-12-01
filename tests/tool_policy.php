<?php
declare(strict_types=1);
require __DIR__ . '/../src/ToolPolicy.php';

use DokuWikiMcpOAuth\ToolPolicy;

$read = ['wiki:read'];
$write = ['wiki:read', 'wiki:write'];
$call = static fn(string $name, array $args = []) => (object)[
    'jsonrpc' => '2.0', 'method' => 'tools/call',
    'params' => (object)['name' => $name, 'arguments' => (object)$args],
];
$method = static fn(string $name) => (object)['jsonrpc' => '2.0', 'method' => $name];
$cases = [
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
    || ToolPolicy::supportsMediaRead('Release 2026-07-14b "Mort"')
    || ToolPolicy::supportsMediaRead(null)
    || ToolPolicy::supportsMediaRead('unknown')) {
    fwrite(STDERR, "FAIL: media version gate\n");
    exit(1);
}
echo "PASS: media version gate\n";
