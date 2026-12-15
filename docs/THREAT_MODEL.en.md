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

## Independent installer provenance proposal (#77, not approved)

**Decision for review:** complement the existing process with a detached signature of a canonical manifest using an owner's offline RSA-3072/SHA-256 key. Fields: schema, repository, version, source_commit, source_tree, artifact_id, archive_sha256, archive_bytes and key_id (SHA-256 DER SPKI). Before signing, the owner independently verifies the approved release identity and original artifact, never a rebuild. The signed manifest and signature may travel with the ZIP, but the trusted key fingerprint must be verified outside the GitHub/release channel. Expected version, commit, tree and artifact must come from an independently approved record. GitHub/Sigstore attestations bind CI/build identity well but do not alone address compromise of a trusted GitHub workflow; they may complement the signature. TLS, sidecar and GitHub digest are not independent signatures.

Offline proof `tests/test_signed_provenance.py` uses temporary synthetic keys only and checks modified package, signature/key, wrong version/commit/tree/artifact, duplicate fields and downgrade. Explicit rollback requires independently approved exact predecessor identity and a separate minimum-version decision, not an automatic exception. Rotation: confirm new SPKI pin via independent channel and operator record before use; overlapping trust only with approval. Remove a revoked pin from every installation and block updates until trust is restored. Key loss stops signing and requires a new independent bootstrap; never trust a key supplied by the release asset itself. Published assets are unchanged. The additional read-only `tests/test_live_release_candidate.py` rehearsal in artifact_roundtrip binds a temporary signature to the actual verified installer and original numeric CI artifact ID, exact checkout commit and Git tree; modified archive or identity is rejected. The temporary key is not a trusted distribution key. **Not integrated into production**; owner approval, verified recovery process, updater implementation including platform compatibility and rollback, and a fresh security review are required before changing distribution policy.

See [readiness](RELEASE_READINESS.en.md) for residual risks and evidence. Stable 1.0.0 has been published; independent review of its exact released commit and installer and closure of high/critical findings remain required for full security assurance. Report sensitive findings privately per [SECURITY.md](https://github.com/Boym323/dokuwiki-mcp-oauth/blob/main/SECURITY.md).
