# Architecture

[Čeština](ARCHITECTURE.cs.md) | **English** · [Index](README.md)

ChatGPT uses HTTPS OAuth PKCE via oauth.php, then bearer-authenticated JSON-RPC via mcp.php. The proxy validates the token and scopes, calls the fixed native HTTPS MCP upstream, and retains DokuWiki identity and ACL. OAuth keys, SQLite, staging and metadata-only telemetry are private. The DokuWiki administrator configures the companion through admin.php. A single MCP call can occupy multiple PHP workers; capacity must cover nested calls.

| Component | Role |
|---|---|
| oauth.php, src/OAuth.php | Authorization, short-lived tokens and refresh rotation |
| mcp.php, src/ToolPolicy.php, src/Upstream.php | Authentication gate, allowlist, validation, fixed upstream |
| src/ResourceRegistry.php | Fixed resources/list and resources/read contract after dispatcher authorization; no new permissions |
| src/PageWriteHandler.php | Page mutation response formatting after dispatcher scope and identity checks; Upstream retains native writes, ACL and preconditions |
| action.php, remote.php, MediaGuard, MediaMutation | Native identity, guard, limited private operations, ACL/preconditions |
| FileImport, StreamMedia, MediaFormats | Source, size, format, private disk staging and SHA-256 |
| admin.php, Storage, Updater | Wizard, private configuration, diagnostics and verified updates |
| Monitoring | Best-effort metadata/lock audit |

## PHP capacity (unreleased)

Portable storage verifies HTTP protection and the proxy subsequently performs nested native HTTPS RPC. Reserve capacity for native workers and ordinary web traffic; as a conservative starting point keep concurrent public MCP/OAuth requests below half the available PHP workers, or use separate pools. This is not a universal SLA or proof for streams; measure transfer sizes/durations, CPU, RSS/PSS and disk availability separately. An isolated CI profile with four FPM workers and two public requests exercises read/write with injected native RPC delay, fail-closed behavior on 503 and recovery. It prints sample count, p95/max and available worker RSS samples; it does not establish production DSM capacity or complete pool exhaustion behavior. Never disable HTTP storage protection for capacity.

## Revocation boundary (#78)

MCP OAuth authorization is checked on admission. Revocation and rotation serialize with token exchanges; after successful revocation an old grant cannot be admitted for new requests or refresh. This is not cancellation of an admitted request or atomic rollback: a mutation may still complete. Native ACL and guard still decide at the native operation, and a media policy change invalidates corresponding pending intents. Re-read state after ambiguity, never blindly repeat a mutation. For a strict incident boundary first block new edge traffic, drain/stop workers and revoke the native token if appropriate; verify state before reopening traffic. This is not guaranteed instantaneous cancellation of ongoing I/O. Isolated concurrent tests document the contract.

## Durable decisions

- Default read-only; broader grants are explicit opt-in and retain native ACL.
- Portable @data/mcpoauth requires protection of every data path; an external private directory is an alternative.
- Page writes use revision/hash; media operations use SHA-256 and operation-specific preconditions. Re-read state after ambiguous mutations.
- Disk import is opt-in and single-lane; media guard coordinates reviewed native paths. Do not automatically allow unknown versions or syntax.
- OAuth retention removes up to 256 expired records after each successful token exchange in the same transaction. The first successful exchange creates an expiry index on existing databases; unexpired revoked records are retained. Cleanup does not run without successful exchanges; the SQLite file is not automatically shrunk and freed pages can be reused.
- Updates must not alter ACL/OAuth state without explicit reason. Code rollback does not restore data.

See [API](API.en.md), [threat model](THREAT_MODEL.en.md), [media](MEDIA.md), [migration](MIGRATION.md), [monitoring](MONITORING.en.md). Significant decisions belong in PRs with context, alternatives, decision, consequences and evidence. The [Czech version](ARCHITECTURE.cs.md) includes the flow diagram.
