# MCP monitoring

Admin MCP OAuth → Diagnostics shows up to seven UTC days. Configurable 1–90 day retention (default 30), 0 disables collection and retains existing files. Admin setting `monitor-retention.txt` overrides `monitor_retention_days` in private `local.php` without revoking OAuth. Pruning runs on configuration changes, writes and summary access. Private daily files are capped at 2 MiB, mode 0600, under the existing protected state directory. Best-effort collection with bounded non-blocking lock retries since v0.8.1 may omit events on contention, disk errors or caps. Do not expose storage over HTTP.

Authenticated MCP audit stores only time, allowlisted operation, outcome category, HTTP status, JSON byte counts, latency and numerical media/lock metrics. No payloads, IDs, URLs or tokens. Media input counts bytes accepted by the HTTPS provider sink (including incomplete imports) plus confirmed inline uploads; output counts verified bytes prepared for read/export, not actual client downloads. JSON and media bytes overlap for Base64 and must not be added. Native exclusive lock attempts for protected media operations record wait and hold through the shutdown hook; upstream conflicts and MCP error responses are distinct counters. Not a global monitor of browser requests or TLS traffic. Collection shipped in v0.8.0; basic display evidenced, full production acceptance open.

## Rejected authentication (unreleased)

Five fixed categories: Host, Origin, MCP token/identity, OAuth library exchange rejection and rejected consent session/form. Separate `monitor-security-YYYY-MM-DD.txt` file (0600, max 64 KiB/day), shared retention and non-blocking lock without retries. No user input, identities, IPs, URLs, tokens or payload lengths; counters are separate from operational metrics. At the cap or on contention events are dropped. Does not cover rejections before safe configuration loads, every form error, or proxy/TLS traffic; not a complete security audit or rate limiter.

## v0.8.1 stabilization change

Recording retries only a contended non-blocking flock with a 20 ms intended wait budget and 250 µs intervals. When exhausted or on another failure, the record is dropped. This does not guarantee a hard wall-clock limit for filesystem I/O or OS scheduling. Summary reads and retention changes remain non-blocking. OAuth, ACL and media guard are unchanged. Logged MCP processing latency ends before the record write; record overhead is measured separately. CI measures integrity, dropped records and p50/p95/p99/max record() duration with 1, 4 and 8 writers. Results are not network latency or an SLA. Proposed acceptance target: at most 1% dropped records in a comparable synthetic scenario and p95 record() at most 5 ms, not an already established production guarantee.

## Evidence

PR #42: 16250/16250 synthetic writes with no dropped records in documented runs, worst record() p95 1.059 ms. PR #51: isolated mixed HTTPS profile, 624/624 audited reads enabled, zero new audited reads disabled. Eight-client latency outliers require further measurements. See [readiness](RELEASE_READINESS.en.md). Not an SLA. Validate pruning, actual transfers, log permissions and load on the real host.
