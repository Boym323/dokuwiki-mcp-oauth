<?php
declare(strict_types=1);
use dokuwiki\Extension\RemotePlugin;
use DokuWikiMcpOAuth\MediaMutation;

/** Private one-time intent bridge. The native API establishes DokuWiki identity/ACL. */
final class remote_plugin_mcpoauth extends RemotePlugin {
    /**
     * Execute one private, expiring media intent created by the authenticated OAuth endpoint.
     *
     * @param string $nonce Random opaque single-use intent identifier
     * @return array Operation status and non-content metadata
     */
    public function executeMediaIntent(string $nonce): array {
        require_once __DIR__.'/vendor/autoload.php';
        require_once __DIR__.'/src/bootstrap.php';
        require_once __DIR__.'/src/ToolPolicy.php';
        require_once __DIR__.'/src/Upstream.php';
        require_once __DIR__.'/src/UpdateLock.php';
        require_once __DIR__.'/src/MediaGuard.php';
        require_once __DIR__.'/src/MediaMutation.php';
        try {
            \DokuWikiMcpOAuth\UpdateLock::acquire();
            return MediaMutation::execute(\DokuWikiMcpOAuth\config(),$nonce);
        } catch(\DokuWikiMcpOAuth\MediaMutationException $e) {
            return ['ok'=>false,'error'=>$e->getMessage()];
        } catch(\Throwable) {
            error_log('mcpoauth: native media operation failed');
            return ['ok'=>false,'error'=>'media_operation_failed'];
        }
    }
    /**
     * Return a bounded file digest under the native wiki identity and media ACL.
     *
     * @param string $media Canonical media ID
     * @param int $rev Revision timestamp, zero for current
     * @param int $maxBytes Optional lower bound on maximum bytes read, zero uses normal limit
     * @return array Digest metadata
     */
    public function mediaDigest(string $media,int $rev=0,int $maxBytes=0): array {
        require_once __DIR__.'/vendor/autoload.php';
        require_once __DIR__.'/src/bootstrap.php';
        require_once __DIR__.'/src/ToolPolicy.php';
        require_once __DIR__.'/src/UpdateLock.php';
        try {
            \DokuWikiMcpOAuth\UpdateLock::acquire();
            $c=\DokuWikiMcpOAuth\config();
            global $INPUT,$USERINFO,$conf;
            if(empty($conf['useacl'])||$INPUT->server->str('REMOTE_USER')!==$c['user']||
                !in_array('mcp',(array)($USERINFO['grps']??[]),true)||auth_isadmin()||auth_ismanager())
                return ['ok'=>false,'error'=>'media_read_denied'];
            return MediaMutation::digest($media,$rev,$c,$maxBytes);
        } catch(\DokuWikiMcpOAuth\MediaMutationException $e) {
            return ['ok'=>false,'error'=>$e->getMessage()];
        } catch(\Throwable) {return ['ok'=>false,'error'=>'media_read_failed'];}
    }
    /**
     * Private read-only history fallback for a deleted media ID.
     *
     * @param string $media Canonical media ID
     * @param int $first Raw changelog offset
     * @return array Redacted retained revision metadata
     */
    public function deletedMediaHistory(string $media,int $first=0): array {
        require_once __DIR__.'/vendor/autoload.php';
        require_once __DIR__.'/src/bootstrap.php';
        require_once __DIR__.'/src/UpdateLock.php';
        try {
            \DokuWikiMcpOAuth\UpdateLock::acquire();
            $c=\DokuWikiMcpOAuth\config();
            global $INPUT,$USERINFO,$conf;
            if(empty($conf['useacl'])||$INPUT->server->str('REMOTE_USER')!==$c['user']||
                !in_array('mcp',(array)($USERINFO['grps']??[]),true)||auth_isadmin()||auth_ismanager())
                return ['ok'=>false,'error'=>'media_history_unavailable'];
            return MediaMutation::deletedHistory($media,$first,$c);
        } catch(\DokuWikiMcpOAuth\MediaMutationException $e) {
            // Preserve a confirmed guard conflict without exposing other internal errors.
            return ['ok'=>false,'error'=>$e->getMessage()==='media_guard_busy'?'media_guard_busy':'media_history_unavailable'];
        } catch(\Throwable) {return ['ok'=>false,'error'=>'media_history_unavailable'];}
    }
    /**
     * Guarded bounded bytes for the private OAuth picker. Never available through public OAuth passthrough.
     *
     * @param string $media Canonical media ID
     * @param int $rev Revision timestamp, zero for current
     * @param int $maxBytes Requested export cap, 1 or 4 MiB
     * @return array Export metadata and encoded bytes
     */
    public function mediaExport(string $media,int $rev=0,int $maxBytes=1048576): array {
        require_once __DIR__.'/vendor/autoload.php';
        require_once __DIR__.'/src/bootstrap.php';
        require_once __DIR__.'/src/ToolPolicy.php';
        require_once __DIR__.'/src/Upstream.php';
        require_once __DIR__.'/src/UpdateLock.php';
        try {
            \DokuWikiMcpOAuth\UpdateLock::acquire();
            $c=\DokuWikiMcpOAuth\config();
            global $INPUT,$USERINFO,$conf;
            if(empty($conf['useacl'])||$INPUT->server->str('REMOTE_USER')!==$c['user']||
                !in_array('mcp',(array)($USERINFO['grps']??[]),true)||auth_isadmin()||auth_ismanager()||
                \dokuwiki\Logger::getInstance(\dokuwiki\Logger::LOG_DEBUG)->isLogging())
                return ['ok'=>false,'error'=>'media_export_denied'];
            return MediaMutation::export($media,$rev,$c,$maxBytes);
        } catch(\DokuWikiMcpOAuth\MediaMutationException $e) {
            return ['ok'=>false,'error'=>$e->getMessage()];
        } catch(\Throwable) {return ['ok'=>false,'error'=>'media_export_unavailable'];}
    }

}
