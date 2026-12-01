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
    private const WRITE = ['core_savePage', 'core_appendPage'];
    private const LIFECYCLE = ['initialize', 'ping', 'notifications/initialized', 'notifications/cancelled', 'tools/list'];

    /** @param list<string> $scopes Verified scopes, never client-supplied. */
    public static function allowedTools(array $scopes): array
    {
        if (!in_array('wiki:read', $scopes, true)) {
            return [];
        }
        return in_array('wiki:write', $scopes, true)
            ? array_merge(self::READ, self::WRITE) : self::READ;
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
        if (in_array($name, self::WRITE, true)) {
            $page = $arguments->page ?? null;
            $text = $arguments->text ?? null;
            if (!is_string($page) || trim($page) === '' || !is_string($text)
                || preg_match('/[^\p{Z}\s]/u', $text) !== 1) {
                throw new DomainException('Blank or invalid page write denied');
            }
        }
    }
}
