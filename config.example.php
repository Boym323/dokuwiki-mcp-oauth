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
    // Media writes are disabled until an exact allowlist and fresh 64-hex epoch
    // are set via administration, and the native request guard is prepared.
    'media_write_ids' => [],
    'media_write_epoch' => '',
    // Default exact host allowlist; empty disables imports unless public HTTPS is explicitly enabled.
    'media_file_hosts' => [],
    'media_file_public_https' => false,
];
