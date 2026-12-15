# Installation on Synology (DSM)

**Verze zdroje / Source version: v1.0.1.** Dostupnost vydání / Published availability: [GitHub Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/latest). Historické odkazy níže jsou referenční / Historical links below are reference baselines.


**The historical verified baseline is [v1.0.0](https://github.com/Boym323/dokuwiki-mcp-oauth/releases/tag/v1.0.0), published on 2026-12-07.** Use only the published installation ZIP with verified SHA-256. Validate each new deployment in isolation first; see [readiness](RELEASE_READINESS.en.md).

[Čeština](INSTALACE.cs.md) | **English**

[Home](../README.en.md) · [Setup wizard](SETUP.md) · [ChatGPT](CHATGPT.md) · [Troubleshooting](TROUBLESHOOTING.md)

## 0. Status and architecture

Use the latest verified stable release; historical examples in this guide describe v1.0.0. PHP 8.4 and DokuWiki Mort are tested in CI. Start on an isolated wiki copy without sensitive data. Do not enable production writes before validating your deployment.

ChatGPT → HTTPS/OAuth → mcpoauth → HTTPS/Bearer → existing mcp plugin → DokuWiki ACL.

No tunnel, additional Docker container or LXC is needed. The original mcp plugin and regular wiki login are preserved. mcpoauth supports one registered OAuth client and one configured non-admin DokuWiki account.

## 1. Prerequisites

- DokuWiki Mort 2026-07-14c and existing MCP plugin 2026-08-04.
- PHP 8.4 FPM with curl, pdo_sqlite, openssl, mbstring and JSON; FPM must have capacity for nested HTTPS requests to the original MCP. Two workers alone are insufficient under concurrent load; limit concurrency at the proxy or reserve adequate capacity.
- HTTPS certificate, public domain and administrative access to Synology and the reverse proxy.
- Non-admin account (e.g. mcp_agent), group mcp, Remote API allowed for @mcp; the wizard reuses or creates a native API token. Manual setup requires an existing valid token.
- Backup of wiki and configuration. Never publish tokens, keys, passwords or private wiki pages on GitHub.

In DSM, open Web Station → the relevant web portal and PHP profile. Verify the actual document root, PHP version/extensions and FPM pool identity. CLI and FPM may use different configurations; CLI output alone does not establish web configuration.

Optional SSH checks:

```sh
command -v php php84 openssl
ps aux | grep '[p]hp-fpm'
```

After locating the actual PHP 8.4 executable:

```sh
"$PHP" -v
"$PHP" -m | grep -Ei 'curl|PDO|pdo_sqlite|openssl|mbstring|json'
```

Set PHP to the verified absolute executable path. Do not deploy a publicly accessible phpinfo.php.

## 2. Install the extension

1. Open [GitHub Releases](https://github.com/Boym323/dokuwiki-mcp-oauth/releases).
2. Open the latest stable release on GitHub and download the installer ZIP and checksum of the same version. The names below are historical v1.0.0 examples. If the release or asset is unavailable, do not substitute the source-code ZIP; it lacks vendor.
3. Download both files and verify SHA-256 using shasum -a 256 -c on macOS or sha256sum -c on Linux.
4. In DokuWiki → Administration → Extension Manager → Manual Install, upload the verified ZIP. Alternatively use the release asset URL if supported. Check lib/plugins/mcpoauth/plugin.info.txt and lib/plugins/mcpoauth/vendor/autoload.php exist.
5. Keep the original mcp plugin installed and working.

Expected asset URL (use only if listed in the actual release):

https://github.com/Boym323/dokuwiki-mcp-oauth/releases/download/v1.0.0/mcpoauth-v1.0.0.zip

**Recommended:** use the [v1.0.0 browser setup wizard](SETUP.md) to generate keys and configure OAuth. Default portable storage `@data/mcpoauth` requires [data-directory protection and migration precautions](MIGRATION.md). Skip section 3 if the wizard succeeds, then continue with reverse proxy and connectivity checks.

## 3. Alternative: manual private configuration

These commands are a template, not a universal DSM script. Set the actual WIKI_ROOT, STATE_DIR, PHP, FPM_USER and FPM_GROUP according to Web Station. STATE_DIR must be outside all public roots and aliases. Use a new empty directory; do not regenerate existing keys without planned revocation. Run the commands in an administrative SSH shell (bash/sh); on macOS connect via SSH.

```sh
# EXAMPLES: adapt to your installation.
WIKI_ROOT=/volume1/web/dokuwiki
STATE_DIR=/volume1/mcpoauth-private
PHP=/usr/local/bin/php84
FPM_USER=http
FPM_GROUP=http

# Verify paths and identity; stop if any check fails.
test -f "$WIKI_ROOT/inc/init.php"
test -f "$WIKI_ROOT/lib/plugins/mcpoauth/vendor/autoload.php"
"$PHP" -v
id "$FPM_USER"
# The state directory must not already contain a working configuration.
test ! -e "$STATE_DIR"
```

Review every check manually. Do not run the following commands if any fail. Check open_basedir and DSM ACLs as well.

```sh
umask 077
mkdir -m 700 "$STATE_DIR"
openssl genpkey -algorithm RSA -pkeyopt rsa_keygen_bits:3072 \
  -out "$STATE_DIR/private.pem"
openssl pkey -in "$STATE_DIR/private.pem" -pubout \
  -out "$STATE_DIR/public.pem"
cp "$WIKI_ROOT/lib/plugins/mcpoauth/config.example.php" "$STATE_DIR/local.php"
chmod 600 "$STATE_DIR/private.pem" "$STATE_DIR/public.pem" "$STATE_DIR/local.php"
```

Generate a random OAuth client secret in a secure local terminal:

```sh
openssl rand -hex 32
```

Save it in a password manager. Only the original secret is entered into ChatGPT. Use the following command to hash it via hidden input rather than a command-line argument:

```bash
read -r -s -p 'OAuth client secret: ' CLIENT_SECRET
printf '\n'
printf '%s' "$CLIENT_SECRET" | "$PHP" -r \
  'echo password_hash(stream_get_contents(STDIN), PASSWORD_DEFAULT), PHP_EOL;'
unset CLIENT_SECRET
```

Separately generate an encryption_key with openssl rand -hex 32. Do not reuse the client secret. Keep outputs in a local password manager/private configuration, not public logs or chat.

Edit STATE_DIR/local.php locally. Example for a wiki at the root of its own domain:

```php
<?php
return [
    'issuer' => 'https://wiki.example.invalid/lib/plugins/mcpoauth',
    'resource' => 'https://wiki.example.invalid/lib/plugins/mcpoauth/mcp.php',
    'upstream' => 'https://wiki.example.invalid/lib/plugins/mcp/mcp.php',
    'user' => 'mcp_agent',
    'upstream_token' => 'REPLACE_WITH_NATIVE_DOKUWIKI_TOKEN',
    'client_id' => 'chatgpt-dokuwiki',
    'client_secret_hash' => 'REPLACE_WITH_GENERATED_PASSWORD_HASH',
    'redirect_uri' => 'REPLACE_WITH_EXACT_CHATGPT_CALLBACK',
    'state_dir' => '/volume1/mcpoauth-private',
    'encryption_key' => 'REPLACE_WITH_SEPARATE_RANDOM_SECRET',
    'enable_writes' => false,
    'write_pages' => ['playground:mcpoauth_test'],
];
```

Replace every placeholder. Copy the exact callback URL from the ChatGPT form according to the [guide](CHATGPT.md). Never use a wildcard or guessed URL.

Set ownership and the configuration pointer:

```sh
"$PHP" -l "$STATE_DIR/local.php"
chown "$FPM_USER:$FPM_GROUP" "$STATE_DIR" "$STATE_DIR/"*.pem "$STATE_DIR/local.php"
chmod 700 "$STATE_DIR"
chmod 600 "$STATE_DIR/"*.pem "$STATE_DIR/local.php"
printf '%s\n' "$STATE_DIR/local.php" > "$WIKI_ROOT/conf/mcpoauth.path"
chown root:"$FPM_GROUP" "$WIKI_ROOT/conf/mcpoauth.path"
chmod 640 "$WIKI_ROOT/conf/mcpoauth.path"
```

If the SSH account lacks permissions, use the appropriate DSM administrative procedure. Never use chmod 777. Verify FPM readability and inaccessibility through all web aliases. Do not expose the service if checks fail.

## 4. Reverse proxy / Nginx Proxy Manager

### Optional request-rate profile (unreleased)

Nginx operator example: [http context](examples/nginx-rate-http.conf), [server context](examples/nginx-rate-server.conf). Starting values for isolated verification, not automatic NPM configuration. OAuth and MCP have shared per-client and aggregate limits; canonical token and authorize actions have additional tighter limits. Nginx and PHP may parse duplicate or encoded parameters differently, so shared whole-OAuth-path limits are mandatory. Native internal MCP and storage guard paths are outside these buckets. Keys use the actual peer address; configure real_ip only for explicitly trusted proxies. Never trust arbitrary X-Forwarded-For.

The example returns 429 with Retry-After: 1 and Cache-Control: no-store; use longer backoff for repeated throttling and never blindly retry a mutation. NAT clients may share a bucket. Adapt subdirectory and alternate rewrites, and repeat all applicable limits in locations defining limit_req; verify every reachable path is limited and direct access cannot bypass the edge. Set concurrency according to PHP workers, body limits and trusted routing separately; rate limits do not guarantee availability of long transfers. Before deployment verify nginx -t, OAuth consent/refresh, normal MCP including attachments and recovery after throttling. Do not apply unverified configuration to production. Isolated tests exercise the same rules against a synthetic backend and real DokuWiki/PHP-FPM: new consent, token, refresh, attachment transfer with SHA-256 verification, concurrent 401/429 rejections and recovery. They do not prove production capacity or actual ChatGPT client behavior.


For a wiki at the domain root, add two exact internal rewrites to the existing Proxy Host, e.g. in Advanced configuration when inserted in the server context:

```nginx
location = /.well-known/oauth-authorization-server/lib/plugins/mcpoauth {
    rewrite ^ /lib/plugins/mcpoauth/oauth.php?action=metadata? last;
}
location = /.well-known/oauth-protected-resource/lib/plugins/mcpoauth/mcp.php {
    rewrite ^ /lib/plugins/mcpoauth/oauth.php?action=resource-metadata? last;
}
```

The last rewrite must pass processing to the existing DokuWiki proxy location. This is not a client redirect and does not allow anonymous MCP access. For a wiki in a subdirectory, adjust both paths. Do not duplicate existing locations. NPM configurations vary; validate the generated configuration with nginx -t in the running NPM environment before applying it. Preserve the public Host and HTTPS, limit concurrent requests, request rate and body size. Do not send wildcard CORS. Keep native MCP protected. Disable logging of bodies, authorization headers and sensitive OAuth query parameters in production.

## 5. Checks before connecting

Verify HTTPS from your computer and, where possible, from Synology. Replace the example domain:

```sh
BASE=https://wiki.example.invalid
curl -fsS "$BASE/.well-known/oauth-authorization-server/lib/plugins/mcpoauth"
curl -fsS "$BASE/.well-known/oauth-protected-resource/lib/plugins/mcpoauth/mcp.php"
curl -sS -i -X POST \
  -H 'Content-Type: application/json' \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/list"}' \
  "$BASE/lib/plugins/mcpoauth/mcp.php"
```

The first two requests should return HTTP 200 with JSON metadata. The third must return HTTP 401 and WWW-Authenticate containing resource_metadata. HTTP 200 with tools and no token means stop immediately. Do not use curl -k.

The server must also reach the original mcp.php over HTTPS; check DNS, trust stores and hairpin NAT. The companion calls the upstream MCP through that URL and must not disable TLS validation.

Continue with [ChatGPT setup](CHATGPT.md).

## 6. Safe shutdown

First block new requests to mcpoauth at the proxy, disable the extension and remove or securely relocate conf/mcpoauth.path. Verify the endpoint no longer exposes tools. Do not remove the original mcp or wiki content. If compromise is suspected, revoke the native token, change the OAuth client secret, revoke tokens and safely rotate private keys and the token database while the service is offline. Merely reverting configuration is not reliable revocation; old tokens may match the former settings again.
