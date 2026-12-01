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
