# Threat model

[Čeština](THREAT_MODEL.cs.md) | **English** · [Index](README.md)

Internal review model, not an independent audit. Assets: wiki content/history, ACL, native token, OAuth keys/SQLite, private files/staging, update packages and availability. Boundaries: client ↔ HTTPS proxy ↔ mcpoauth ↔ native MCP ↔ native ACL; admin session and local filesystem; file provider and GitHub releases.

| Threat | Existing control / review requirement |
|---|---|
| Token theft or replay | PKCE S256, exact callback, expiry, refresh rotation, HTTPS/private state; review revocation and restore |
| Privilege escalation/confused identity | non-admin account, scope allowlist, native ACL/identity, confirmations and preconditions; negative tests |
| SSRF/untrusted files | fixed upstream, host/IP/TLS checks, no redirects, format/size bounds and private staging; not malware scanning |
| Races and interruption | guard, revision/hash, staging limits, fail closed, re-read after ambiguous writes |
| HTTP exposure of keys/backups | protect every alias/backend before copying state, private modes; runtime probe cannot establish all paths |
| Malicious update/dependency | fixed repository, ZIP/hash/manifest, lockfile, audit and rollback; hash alone is not independent authenticity |
| Resource exhaustion/incomplete audit | bounds and best-effort metrics; review FPM, disk, load and retention |
| Restoring old token state | stop source, isolate restore, assess revocation/rotation; do not run two cloned identities |

See [readiness](RELEASE_READINESS.en.md) for residual risks and evidence. Stable 1.0.0 has been published; independent review of its exact released commit and installer and closure of high/critical findings remain required for full security assurance. Report sensitive findings privately per [SECURITY.md](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/SECURITY.md).
