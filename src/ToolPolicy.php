<?php
declare(strict_types=1);

namespace DokuWikiMcpOAuth;

use DomainException;
use stdClass;

/** Defense-in-depth gate. Call only after validating the OAuth access token. */
final class ToolPolicy
{
    private const READ = [
        'core_whoAmI', 'core_getWikiVersion', 'core_aclCheck',
        'core_listPages', 'core_searchPages', 'core_getPage',
        'core_getPageInfo', 'core_getPageHistory', 'core_getPageLinks',
        'core_getRecentPageChanges',
    ];
    // Read-only media operations; all media mutations remain denied.
    private const MEDIA_READ = ['core_listMedia', 'core_getMediaInfo', 'core_getMediaHistory', 'core_getMediaUsage', 'core_getMedia', 'core_searchMedia'];
    public static function isMediaRead(string $name): bool {
        return in_array($name, self::MEDIA_READ, true);
    }
    public static function supportsMediaRead(mixed $version): bool {
        // Mort c is the first baseline independently inspected for namespace media ACL.
        return $version === 'Release 2026-07-14c "Mort"';
    }
    private const WRITE = ['core_savePage', 'core_appendPage'];
    private const ARGUMENTS = [
        'core_whoAmI'=>[], 'core_getWikiVersion'=>[], 'core_aclCheck'=>['page'],
        'core_listPages'=>['namespace','depth','hash'], 'core_searchPages'=>['query'],
        'core_getPage'=>['page','rev'], 'core_getPageInfo'=>['page','rev','author','hash'],
        'core_getPageHistory'=>['page','first'], 'core_getPageLinks'=>['page'],
        'core_getRecentPageChanges'=>['timestamp'],
        'core_listMedia'=>['namespace','depth'], 'core_getMediaInfo'=>['media','rev','hash'],
        'core_getMediaHistory'=>['media','first'], 'core_getMediaUsage'=>['media'],
        'core_getMedia'=>['media','rev'],
        'core_searchMedia'=>['namespace','depth','query','limit','offset'],
        'core_savePage'=>['page','text','summary','isminor','expected_revision','expected_hash'],
        'core_appendPage'=>['page','text','summary','isminor','expected_revision','expected_hash'],
    ];
    private const LIFECYCLE = ['initialize', 'ping', 'notifications/initialized', 'notifications/cancelled', 'tools/list'];

    /** @param list<string> $scopes Verified scopes, never client-supplied. */
    public static function allowedTools(array $scopes): array
    {
        if (!in_array('wiki:read', $scopes, true)) {
            return [];
        }
        return in_array('wiki:write', $scopes, true)
            ? array_merge(self::READ, self::MEDIA_READ, self::WRITE) : array_merge(self::READ, self::MEDIA_READ);
    }

    /**
     * Validate a single decoded JSON-RPC request (objects decoded as stdClass).
     * The caller must enforce wiki ACL, validate tool schemas, guard against
     * concurrent writes, filter tools/list and dispatch only this checked request.
     * This class does not authenticate tokens or execute wiki operations.
     */
    public static function assertAllowed(mixed $request, array $scopes): void
    {
        if (!$request instanceof stdClass || ($request->jsonrpc ?? null) !== '2.0'
            || !is_string($request->method ?? null) || self::allowedTools($scopes) === []) {
            throw new DomainException('MCP request denied');
        }
        if (in_array($request->method, self::LIFECYCLE, true)) {
            return;
        }
        if ($request->method !== 'tools/call' || !($request->params ?? null) instanceof stdClass) {
            throw new DomainException('MCP method denied');
        }
        $name = $request->params->name ?? null;
        $arguments = $request->params->arguments ?? new stdClass();
        if (!is_string($name) || !in_array($name, self::allowedTools($scopes), true)
            || !$arguments instanceof stdClass) {
            throw new DomainException('MCP tool denied');
        }
        if (array_diff(array_keys(get_object_vars($arguments)),self::ARGUMENTS[$name])) {
            throw new DomainException('Unexpected tool argument');
        }
        foreach(get_object_vars($arguments) as $key=>$value) {
            $ok=match($key) {
                'rev','first','depth','timestamp','expected_revision','limit','offset'=>is_int($value)&&$value>=0,
                'hash','author','isminor'=>is_bool($value),
                default=>is_string($value),
            };
            if(!$ok) throw new DomainException('Invalid tool argument');
        }
        if (self::isMediaRead($name)) {
            // Conservative ASCII IDs for the first iteration; no path traversal,
            // wildcard ACL probes, regex patterns, URL encoding or ambiguous IDs.
            $list = in_array($name,['core_listMedia','core_searchMedia'],true);
            $id = $list ? ($arguments->namespace ?? '') : ($arguments->media ?? '');
            if ($name==='core_searchMedia' && (!is_string($arguments->query??null) ||
                !preg_match('/^[a-zA-Z0-9_.: -]{1,100}$/D',$arguments->query) || trim($arguments->query)==='' ||
                (isset($arguments->limit) && ($arguments->limit<1 || $arguments->limit>100)) ||
                (isset($arguments->offset) && $arguments->offset>10000))) throw new DomainException('Invalid search argument');
            if (!is_string($id) || strlen($id)>255 ||
                ($id !== '' && !preg_match('/^[a-z0-9_][a-z0-9_.-]*(?::[a-z0-9_][a-z0-9_.-]*)*$/D', $id)) ||
                str_contains($id, '..') ||
                (!$list && $id === '') ||
                ($list && isset($arguments->depth) && ($arguments->depth<1 || $arguments->depth>3)) ||
                ($name === 'core_getMediaHistory' && isset($arguments->first) && $arguments->first>10000)) {
                throw new DomainException('Invalid media argument');
            }
        }
        if (in_array($name, self::WRITE, true)) {
            $page = $arguments->page ?? null;
            $text = $arguments->text ?? null;
            if (!is_string($page) || trim($page) === '' || !is_string($text)
                || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$text)!==0
                || preg_match('/[^\p{Z}\p{C}\s]/u', $text) !== 1
                || !is_int($arguments->expected_revision??null)
                || !is_string($arguments->expected_hash??null)
                || ($arguments->expected_revision===0
                    ? $arguments->expected_hash!==''
                    : !preg_match('/^[a-f0-9]{32}$/D',$arguments->expected_hash))) {
                throw new DomainException('Blank or invalid page write denied');
            }
        }
    }
}
