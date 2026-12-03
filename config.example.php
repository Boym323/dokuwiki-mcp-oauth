<?php
// Copy to a PRIVATE directory outside the web root; never commit real values.
return [
    'issuer' => 'https://wiki.example.invalid/lib/plugins/mcpoauth',
    'resource' => 'https://wiki.example.invalid/lib/plugins/mcpoauth/mcp.php',
    'upstream' => 'https://wiki.example.invalid/lib/plugins/mcp/mcp.php',
    'user' => 'mcp_agent',
    'upstream_token' => 'REPLACE',
    'client_id' => 'chatgpt-dokuwiki',
    'client_secret_hash' => 'REPLACE_WITH_PASSWORD_HASH',
    'redirect_uri' => 'REPLACE_WITH_EXACT_CHATGPT_CALLBACK',
    'state_dir' => '/private/path/mcpoauth',
    'encryption_key' => 'REPLACE_WITH_RANDOM_SECRET',
    'enable_writes' => false,
    // Exact canonical IDs only. Start with a dedicated staging/test page.
    'write_pages' => ['playground:mcpoauth_test'],
    // Deletion targets: exact IDs within write_pages or ['*'] only when write_pages is ['*'].
    // Empty disables wiki:delete. Never pass '*' as a tool argument.
    // Rotate epoch to a fresh random 64-hex value whenever changing these targets.
    'delete_pages' => [],
    'page_delete_epoch' => '',
    // Media writes require explicit ACL mode or exact IDs, a fresh epoch and a prepared guard.
    'media_write_acl_all' => false,
    'media_write_ids' => [],
    'media_write_epoch' => '',
    // Default exact host allowlist; empty disables imports unless public HTTPS is explicitly enabled.
    'media_file_hosts' => [],
    // Opt-in disk streaming for reviewed binary formats, 0 retains old limits.
    'media_stream_mib' => 0,
    'media_stream_timeout' => 120,
    'media_file_public_https' => false,
    // Metadata-only monitoring, 0 disables; administrator setting takes precedence.
    'monitor_retention_days' => 30,
];
