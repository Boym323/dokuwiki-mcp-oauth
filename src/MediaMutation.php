<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;
require_once __DIR__.'/MediaFormats.php';
require_once __DIR__.'/StreamMedia.php';
require_once __DIR__.'/ReferenceSyntax.php';

final class MediaMutationException extends \RuntimeException {}

/** Native, revision-checked mutations with one-time private intents. */
final class MediaMutation {
    public const LEGACY_LIMIT=8388608;
    public const LIMIT=12582912;
    private const LEGACY_INTENT_LIMIT=11190000;
    private const INTENT_LIMIT=16782000;
    // The existing private intent still buffers Base64/JSON in two PHP workers.
    // Permit the modest larger limit only with a finite, conservative memory
    // budget; this is not a streaming implementation or a host RAM guarantee.
    public static function largeMemoryBudget(int $limit,int $used): bool {
        return $limit>0&&$used>=0&&$limit-$used>=192*1024*1024;
    }
    public static function largeMemoryAvailable(): bool {
        return self::largeMemoryBudget(ini_parse_quantity((string)ini_get('memory_limit')),memory_get_usage(true));
    }
    public static function largeFormat(string $id): bool {
        return in_array(pathinfo($id,PATHINFO_EXTENSION),['png','jpg','jpeg','gif','webp','pdf','zip'],true);
    }
    // Size of canonical Base64 before decoding; exact boundary, including padding.
    public static function decodedSize(string $encoded): int {
        return intdiv(strlen($encoded),4)*3-(str_ends_with($encoded,'==')?2:(str_ends_with($encoded,'=')?1:0));
    }
    public static function transferLimit(string $id): int {
        return self::largeFormat($id)&&self::largeMemoryAvailable()?self::LIMIT:self::LEGACY_LIMIT;
    }
    public static function snapshotLimit(array $c,string $id): int {
        return max(self::LIMIT,StreamMedia::limit($c,$id));
    }
    public static function allowedId(string $id): bool {
        return MediaFormats::validId($id)&&in_array(pathinfo($id,PATHINFO_EXTENSION),MediaFormats::extensions(),true);
    }
    public static function destinationsConfigured(array $c): bool {
        return ($c['media_write_acl_all']??false)===true || !empty($c['media_write_ids']);
    }
    /** Target policy only; actual per-operation ACL is checked under the native exclusive guard. */
    public static function destinationAllowed(array $c, mixed $id): bool {
        return is_string($id)&&self::allowedId($id)&&cleanID($id)===$id&&
            (($c['media_write_acl_all']??false)===true || in_array($id,$c['media_write_ids']??[],true));
    }
    public static function enabled(array $c): bool {
        return self::destinationsConfigured($c)&&MediaGuard::available();
    }
    private static function denied(string $code): never {throw new MediaMutationException($code);}
    private static function binding(array $c): string {
        return hash('sha256',json_encode([$c['user'],$c['client_id'],$c['resource'],$c['media_write_ids']??[],
            $c['media_write_epoch']??'',($c['media_write_acl_all']??false),$c['media_file_hosts']??[],$c['media_file_public_https']??false,
            $c['media_stream_mib']??0,$c['media_stream_timeout']??StreamMedia::DEFAULT_TIMEOUT,hash('sha256',$c['upstream_token'])],JSON_THROW_ON_ERROR));
    }
    private static function intentPath(array $c,string $nonce): string {
        if(!preg_match('/^[a-f0-9]{64}$/D',$nonce)) self::denied('invalid_media_intent');
        return $c['state_dir'].'/media-intent-'.$nonce.'.json';
    }
    public static function request(array $c,Upstream $upstream,string $name,array $args): array {
        if(!self::enabled($c)||!self::destinationAllowed($c,$args['media']??null)) self::denied('media_write_denied');
        $inline=in_array($name,['core_uploadMedia','core_replaceMedia'],true);
        $nonce=bin2hex(random_bytes(32));
        $path=self::intentPath($c,$nonce);
        $lane=null;$incoming=null;$stage=null;$validated=null;$created=false;
        $timeout=StreamMedia::limit($c,$args['media'])>0?StreamMedia::timeout($c):25;
        try {
            if(ToolPolicy::isFileWrite($name)) {
                if(!FileImport::enabled($c)) self::denied('file_import_disabled');
                if(StreamMedia::limit($c,$args['media'])>0) {
                    $lane=StreamMedia::acquire($c);
                    $stage=FileImport::fetchStream($c,$args['file'],$args['media'],$nonce);
                    $incoming=StreamMedia::path($c,$nonce);
                    $args['sha256']=$stage['sha256'];
                    // Only the authenticated proxy may issue this receipt in
                    // private one-time intent storage. No native lock here.
                    if(pathinfo($args['media'],PATHINFO_EXTENSION)==='3mf') {
                        $started=hrtime(true);
                        $mime=self::streamMime($args['media']);
                        MediaFormats::validateStream('3mf',$mime[0],$mime[1],$incoming,$stage['size'],max(1,$timeout-10));
                        StreamMedia::verify($incoming,$stage['size'],$stage['sha256'],StreamMedia::limit($c,$args['media']));
                        $validated=['format'=>'3mf','mime'=>$mime[0],'download'=>$mime[1],'size'=>$stage['size'],'sha256'=>$stage['sha256']];
                        error_log('mcpoauth: 3mf prevalidation elapsed_ms='.(int)((hrtime(true)-$started)/1000000));
                    }
                } else {
                    $bytes=FileImport::fetch($c,$args['file'],$args['media']);
                    $args['sha256']=hash('sha256',$bytes);
                    $args['base64']=base64_encode($bytes);
                    unset($bytes);
                }
                unset($args['file']);
                $name=in_array($name,['core_uploadMediaFile','core_pickerUploadMediaFile'],true)?'core_uploadMedia':'core_replaceMedia';
            }
            $intent=['operation'=>$name,'arguments'=>$args,'binding'=>self::binding($c),'expires'=>time()+90];
            if($stage!==null) $intent['stage']=$stage;
            if($validated!==null) $intent['validated']=$validated;
            Storage::writeNew($path,json_encode($intent,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES));$created=true;
            $r=$upstream->call('plugin_mcpoauth_executeMediaIntent',['nonce'=>$nonce],$timeout);
            if(!is_array($r)||!is_bool($r['ok']??null)) self::denied('media_operation_unconfirmed');
            if(!$r['ok']) {
                $error=$r['error']??'media_operation_unconfirmed';
                if(!is_string($error)||!preg_match('/^[a-z_]{1,60}$/D',$error)) $error='media_operation_unconfirmed';
                self::denied($error);
            }
            if($inline&&is_int($r['size']??null)&&$r['size']>=0&&class_exists(Monitoring::class,false)) Monitoring::mediaIn($r['size']);
            return $r;
        } finally {
            // Native claim renames the incoming path before processing; a
            // proxy timeout never unlinks the native-owned stage.
            if($created) @unlink($path);
            if($incoming!==null) @unlink($incoming);
            if(is_resource($lane)) fclose($lane);
        }
    }
    public static function execute(array $c,string $nonce): array {
        global $INPUT,$USERINFO,$conf;
        if(!self::enabled($c)||empty($conf['useacl'])||empty($conf['remote'])||
            $INPUT->server->str('REMOTE_USER')!==$c['user']||
            !in_array('mcp',(array)($USERINFO['grps']??[]),true)||
            auth_isadmin()||auth_ismanager()||
            !ToolPolicy::supportsMediaRead(getVersion())||
            \dokuwiki\Logger::getInstance(\dokuwiki\Logger::LOG_DEBUG)->isLogging()) self::denied('media_write_denied');
        $path=self::intentPath($c,$nonce);
        if(!is_file($path)||is_link($path)||(fileperms($path)&0077)!==0) self::denied('invalid_media_intent');
        clearstatcache(true,$path);
        $largeAllowed=self::largeMemoryAvailable();
        $intentLimit=$largeAllowed?self::INTENT_LIMIT:self::LEGACY_INTENT_LIMIT;
        $intentSize=@filesize($path);
        if(!is_int($intentSize)||$intentSize<1||$intentSize>=$intentLimit) self::denied('invalid_media_intent');
        $raw=@file_get_contents($path,false,null,0,$intentLimit);
        if(!is_string($raw)||strlen($raw)!==$intentSize||strlen($raw)>=$intentLimit) self::denied('invalid_media_intent');
        $i=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if(!is_array($i)||!is_int($i['expires']??null)||$i['expires']<time()||
            !is_string($i['binding']??null)||!hash_equals(self::binding($c),$i['binding'])||
            !is_string($i['operation']??null)||!ToolPolicy::isMediaWrite($i['operation'])||
            !is_array($i['arguments']??null)) self::denied('invalid_media_intent');
        $args=$i['arguments'];$name=$i['operation'];
        $staged=array_key_exists('stage',$i);$stage=$i['stage']??null;
        if($staged&&(!is_array($stage)||array_keys($stage)!==['size','sha256']||
            !in_array($name,['core_uploadMedia','core_replaceMedia'],true)||
            !is_int($stage['size'])||$stage['size']<1||$stage['size']>StreamMedia::limit($c,$args['media']??'')||
            !is_string($stage['sha256'])||($args['sha256']??null)!==$stage['sha256']))
            self::denied('invalid_media_intent');
        if($staged&&strlen($raw)>4096) self::denied('invalid_media_intent');
        $validated=$i['validated']??null;
        if(array_key_exists('validated',$i)&&(!$staged||!is_array($validated)||
            array_keys($validated)!==['format','mime','download','size','sha256']||
            $validated['format']!=='3mf'||pathinfo($args['media']??'',PATHINFO_EXTENSION)!=='3mf'||
            !is_string($validated['mime'])||$validated['download']!==true||
            $validated['size']!==$stage['size']||$validated['sha256']!==$stage['sha256']))
            self::denied('invalid_media_intent');
        ToolPolicy::assertAllowed((object)['jsonrpc'=>'2.0','method'=>'tools/call',
            'params'=>(object)['name'=>$name,'arguments'=>(object)$args]],
            ToolPolicy::isMediaTransfer($name)?['wiki:read','wiki:media:read','wiki:media:write']:['wiki:read','wiki:media:write'],true,$staged);
        if(ToolPolicy::isFileWrite($name)) self::denied('invalid_media_intent');
        if(isset($args['base64'])&&self::decodedSize($args['base64'])>self::LEGACY_LIMIT&&(!$largeAllowed||!self::largeFormat($args['media']))) self::denied('media_too_large_or_invalid');
        if(!self::destinationAllowed($c,$args['media'])) self::denied('media_write_denied');
        try {MediaGuard::upgrade($c);}
        catch(\Throwable) {self::denied('media_guard_busy');}
        // Upgrade is not atomic; re-check current policy, native identity and ACL
        // after acquiring the exclusive guard. Another native request could have
        // changed them during the shared-to-exclusive conversion.
        $fresh=config();
        if(!self::enabled($fresh)||!hash_equals(self::binding($fresh),self::binding($c))) self::denied('media_write_denied');
        self::refreshNativeIdentity($fresh);
        $c=$fresh;
        // Validate and consume intent only after exclusive lock.
        clearstatcache(true,$path);
        if(!is_file($path)||is_link($path)||@file_get_contents($path)!==$raw||
            $i['expires']<time()||!@unlink($path)) self::denied('invalid_media_intent');
        // Reap only expired crash remnants, while the exclusive guard is held.
        $seen=0;
        foreach(new \DirectoryIterator($c['state_dir']) as $entry) {
            if(++$seen>512) break;
            if($entry->isLink()||!$entry->isFile()||
                !preg_match('/^media-(intent-[a-f0-9]{64}\.json|stage-[a-f0-9]{64}|format-[a-f0-9]{64})$/D',$entry->getFilename())) continue;
            if($entry->getMTime()<time()-600) @unlink($entry->getPathname());
        }
        require_once DOKU_INC.'inc/media.php';
        return self::apply($c,$name,$args,$stage,$nonce,$validated);
    }
    private static function refreshNativeIdentity(array $c): void {
        global $auth,$AUTH_ACL,$USERINFO,$INPUT,$conf;
        if(empty($conf['useacl'])||!$auth||$INPUT->server->str('REMOTE_USER')!==$c['user'])
            self::denied('media_identity_changed');
        try {
            $jwt=\dokuwiki\JWT::validate($c['upstream_token']);
            if($jwt->getUser()!==$c['user']) self::denied('media_identity_changed');
        } catch(\Throwable) {self::denied('media_identity_changed');}
        $fresh=$auth->getUserData($c['user']);
        if(!is_array($fresh)||!in_array('mcp',(array)($fresh['grps']??[]),true)||
            auth_isadmin($c['user'],$fresh['grps'],true)||auth_ismanager($c['user'],$fresh['grps'],false,true))
            self::denied('media_identity_changed');
        $USERINFO=$fresh;
        $AUTH_ACL=auth_loadACL();
    }
    private static function safePath(string $file,string $root): void {
        $root=rtrim($root,'/');
        if(!is_dir($root)||!str_starts_with($file,$root.'/')) self::denied('unsafe_media_path');
        $parts=explode('/',substr($file,strlen($root)+1));$p=$root;
        foreach($parts as $part) {
            if($part===''||$part==='.'||$part==='..') self::denied('unsafe_media_path');
            $p.='/'.$part;
            clearstatcache(true,$p);
            if(is_link($p)) self::denied('unsafe_media_path');
        }
        if(file_exists($file)&&!is_file($file)) self::denied('unsafe_media_path');
    }
    private static function snapshot(string $file,int $limit=self::LIMIT): ?array {
        clearstatcache(true,$file);
        if(!file_exists($file)) return null;
        if(!is_file($file)||is_link($file)) self::denied('unsafe_media_path');
        $size=filesize($file);$rev=filemtime($file);
        if(!is_int($size)||$size<1||$size>$limit||!is_int($rev)||$rev<=0) self::denied('media_too_large_or_invalid');
        $hash=hash_file('sha256',$file);
        if(!is_string($hash)) self::denied('media_read_failed');
        return ['revision'=>$rev,'size'=>$size,'sha256'=>$hash];
    }
    /** Return revision digest without sending file bytes through native MCP. */
    public static function digest(string $id,int $rev,array $c,int $maxBytes=0): array {
        global $conf;
        if(!ToolPolicy::supportsMediaRead(getVersion())||!self::allowedId($id)||cleanID($id)!==$id||
            auth_quickaclcheck(mediaAclPath($id))<AUTH_READ||$rev<0||$maxBytes<0||$maxBytes>33554432)
            self::denied('media_read_denied');
        try {MediaGuard::upgrade($c);} catch(\Throwable) {self::denied('media_guard_busy');}
        self::refreshNativeIdentity($c);
        if(auth_quickaclcheck(mediaAclPath($id))<AUTH_READ) self::denied('media_read_denied');
        $file=mediaFN($id);
        self::safePath($file,$conf['mediadir']);
        clearstatcache(true,$file);
        if($rev!==0&&(!is_file($file)||filemtime($file)!==$rev)) {
            $file=mediaFN($id,$rev);
            self::safePath($file,$conf['mediaolddir']);
        }
        // Native requests normally hold a shared guard. Digest reads require the
        // exclusive guard to avoid concurrent web uploads during hashing.
        $limit=self::snapshotLimit($c,$id);
        if($maxBytes>0) $limit=min($limit,$maxBytes);
        $value=self::snapshot($file,$limit);
        if($value===null) self::denied('media_missing_or_changed');
        if($rev!==0) $value['revision']=$rev;
        return ['ok'=>true,'id'=>$id]+$value;
    }
    /**
     * Read retained revisions of a deleted/moved-away media ID.
     * Mort core_getMediaHistory refuses IDs without a current file.
     * This private fallback is read-only, scoped to one canonical ID and
     * only returns existing attic revisions, never the delete tombstone.
     */
    public static function deletedHistory(string $id,int $first,array $c): array {
        global $conf;
        if(!ToolPolicy::supportsMediaRead(getVersion())||$id===''||strlen($id)>255||
            !preg_match('/^[a-z0-9_][a-z0-9_.-]*(?::[a-z0-9_][a-z0-9_.-]*)*$/D',$id)||
            str_contains($id,'..')||cleanID($id)!==$id||$first<0||$first>10000||
            auth_quickaclcheck(mediaAclPath($id))<AUTH_READ)
            self::denied('media_read_denied');
        try {MediaGuard::upgrade($c);} catch(\Throwable) {self::denied('media_guard_busy');}
        self::refreshNativeIdentity($c);
        if(auth_quickaclcheck(mediaAclPath($id))<AUTH_READ||empty($conf['mediarevisions']))
            self::denied('media_read_denied');
        $current=mediaFN($id);$log=mediaMetaFN($id,'.changes');
        self::safePath($current,$conf['mediadir']);
        self::safePath($log,$conf['mediametadir']);
        clearstatcache(true,$current);
        if(file_exists($current)||!is_file($log)||!is_readable($log))
            self::denied('media_history_unavailable');
        $size=@filesize($log);
        $recent=(int)($conf['recent']??0);
        // Keep the native pagination contract (raw changelog offsets, not
        // returned-item counts); cap work even for a malformed/huge log.
        if(!is_int($size)||$size<1||$size>2097152||$recent<1||$recent>1000)
            self::denied('media_history_unavailable');
        $history=new \dokuwiki\ChangeLog\MediaChangeLog($id);
        $history->setChunkSize(1024);
        $revisions=$history->getRevisions($first,$recent);
        if(!is_array($revisions)||count($revisions)>$recent)
            self::denied('media_history_unavailable');
        $items=[];$seen=[];
        foreach($revisions as $rev) {
            if(!is_int($rev)||$rev<=0||isset($seen[$rev])) self::denied('media_history_unavailable');
            $seen[$rev]=true;
            // Do not call getCurrentRevisionInfo(): Mort can synthesize and
            // persist an external deletion there. Read existing log only.
            $info=$history->getRevisionInfo($rev,false);
            if(!is_array($info)||($info['id']??null)!==$id||
                !is_string($info['type']??null)||!is_int($info['sizechange']??null))
                self::denied('media_history_unavailable');
            if($info['type']===DOKU_CHANGE_TYPE_DELETE) continue;
            $file=mediaFN($id,$rev);
            self::safePath($file,$conf['mediaolddir']);
            if(!is_file($file)||!is_readable($file)) continue;
            $items[]=['id'=>$id,'revision'=>$rev,'type'=>$info['type'],'sizechange'=>$info['sizechange']];
        }
        self::refreshNativeIdentity($c);
        if(auth_quickaclcheck(mediaAclPath($id))<AUTH_READ)
            self::denied('media_read_denied');
        return ['ok'=>true,'id'=>$id,'items'=>$items];
    }
    /** Bounded bytes for the private picker; native debug logging must be off. */
    public static function export(string $id,int $rev,array $c,int $maxBytes): array {
        global $conf;
        if(!in_array($maxBytes,[Upstream::MEDIA_EXPORT_LIMIT,Upstream::MEDIA_EXPORT_MAX],true)||
            \dokuwiki\Logger::getInstance(\dokuwiki\Logger::LOG_DEBUG)->isLogging())
            self::denied('media_export_denied');
        $limit=min($maxBytes,Upstream::exportLimit());
        $info=self::digest($id,$rev,$c,$limit);
        $file=mediaFN($id);
        self::safePath($file,$conf['mediadir']);
        clearstatcache(true,$file);
        if($rev!==0&&(!is_file($file)||filemtime($file)!==$info['revision'])) {
            $file=mediaFN($id,$info['revision']);
            self::safePath($file,$conf['mediaolddir']);
        }
        $bytes=@file_get_contents($file,false,null,0,$limit+1);
        if(!is_string($bytes)||strlen($bytes)!==$info['size']||
            !hash_equals($info['sha256'],hash('sha256',$bytes))) self::denied('media_changed');
        self::refreshNativeIdentity($c);
        if(auth_quickaclcheck(mediaAclPath($id))<AUTH_READ||
            \dokuwiki\Logger::getInstance(\dokuwiki\Logger::LOG_DEBUG)->isLogging())
            self::denied('media_export_denied');
        return $info+['encoding'=>'base64','data'=>base64_encode($bytes)];
    }
    private static function matchExpected(?array $current,int $revision,string $hash): void {
        if($revision===0) {
            if($current!==null||$hash!=='') self::denied('revision_conflict');
        } elseif($current===null||$current['revision']!==$revision||!hash_equals($current['sha256'],$hash)) {
            self::denied('revision_conflict');
        }
    }
    /** Native mapping is checked again after upgrading the guard. */
    private static function streamMime(string $id): array {
        $ext=pathinfo($id,PATHINFO_EXTENSION);
        if(!array_key_exists($ext,getMimeTypes())) self::denied('media_extension_denied');
        [$nativeExt,$mime,$download]=mimetype($id);
        if($nativeExt!==$ext||str_starts_with($mime,'text/')||
            !MediaFormats::nativeMimeAllowed($ext,$mime,(bool)$download)) self::denied('media_mime_denied');
        return [$mime,(bool)$download];
    }
    private static function validateBytes(string $media,string $bytes,string $state): void {
        if(strlen($bytes)<1||strlen($bytes)>(self::largeFormat($media)?self::LIMIT:self::LEGACY_LIMIT)) self::denied('media_too_large_or_invalid');
        $ext=pathinfo($media,PATHINFO_EXTENSION);
        $types=getMimeTypes();
        if(!array_key_exists($ext,$types)) self::denied('media_extension_denied');
        [$nativeExt,$mime,$download]=mimetype($media);
        if($nativeExt!==$ext||!class_exists(\finfo::class)) self::denied('media_mime_denied');
        $actual=(new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        $image=['png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','gif'=>'image/gif','webp'=>'image/webp'];
        if(isset($image[$ext])) {
            $info=@getimagesizefromstring($bytes);
            if($mime!==$image[$ext]||$actual!==$image[$ext]||($info['mime']??null)!==$image[$ext]) self::denied('media_mime_denied');
        } elseif($ext==='pdf') {
            if($mime!=='application/pdf'||$actual!=='application/pdf'||!str_starts_with($bytes,'%PDF-')) self::denied('media_mime_denied');
        } elseif($ext==='zip') {
            if(!$download||$mime!=='application/zip'||!in_array($actual,['application/zip','application/x-zip'],true)) self::denied('media_mime_denied');
        } elseif($ext==='stl') {
            // Optional STL, only if locally configured for forced download.
            $count=strlen($bytes)>=84?unpack('V',substr($bytes,80,4))[1]:-1;
            $binary=$count>=0&&$count<=(int)((self::LIMIT-84)/50)&&strlen($bytes)===84+50*$count;
            $ascii=preg_match('//u',$bytes)===1&&preg_match('/^\s*solid\b.*\bendsolid\b[^\r\n]*\s*$/sD',$bytes)===1;
            if(!$download||!in_array($mime,['model/stl','application/sla','application/octet-stream'],true)||(!$binary&&!$ascii)) self::denied('media_mime_denied');
        } else {
            MediaFormats::validate($ext,$mime,(bool)$download,$bytes,$state);
        }
    }
    private static function archive(string $id,array $current,int $limit=self::LIMIT): void {
        global $conf;
        if(empty($conf['mediarevisions'])||$current['revision']>=time()) self::denied('media_revision_unavailable');
        $old=mediaFN($id,$current['revision']);
        self::safePath($old,$conf['mediaolddir']);
        if(!file_exists($old)) {
            if($current['size']>self::LIMIT) StreamMedia::disk($conf['mediaolddir'],$current['size']);
            media_saveOldRevision($id);
        }
        self::safePath($old,$conf['mediaolddir']);
        $copy=self::snapshot($old,$limit);
        if($copy===null||$copy['size']!==$current['size']||!hash_equals($current['sha256'],$copy['sha256'])) self::denied('media_archive_unconfirmed');
    }
    // Server-side diagnostic only. Never return page IDs, paths, raw syntax,
    // parser payloads, exception messages or reference locations to MCP.
    private static function referenceBlocked(string $reason,string $code='media_reference_check_incomplete',mixed $plugin=null): never {
        $suffix='';
        if(is_string($plugin)&&preg_match('/^[a-zA-Z0-9_]{1,64}$/D',$plugin)===1)
            $suffix=' plugin='.$plugin;
        error_log('mcpoauth: media reference scan blocked reason='.$reason.$suffix);
        self::denied($code);
    }
    private static function inspectInstructions(array $nodes,string $page,string $id,?bool &$wrapVerified): void {
        foreach($nodes as $node) {
            if(!is_array($node)) continue;
            $method=$node[0]??null;
            // Unknown rendering plugins can synthesize media links at runtime.
            if($method==='plugin') {
                // Mort's bundled syntax documentation contains this built-in
                // information macro. Its renderer lists plugin metadata as
                // escaped text/external links, never wiki media.
                if(($node[1][0]??null)==='info'&&($node[1][1]??null)===['syntaxplugins']&&
                    ($node[1][3]??null)==='~~INFO:syntaxplugins~~') continue;
                if(ReferenceSyntax::isReviewedWrapCall($node[1]??null,$wrapVerified)) continue;
                self::referenceBlocked('unreviewed_plugin','media_reference_check_incomplete',$node[1][0]??null);
            }
            if(in_array($method,['html','php','htmlblock','phpblock'],true)) self::referenceBlocked('dynamic_html_php');
            $src=null;
            if(in_array($method,['internalmedia','internalmedialink'],true)) $src=$node[1][0]??null;
            if(($node['type']??null)==='internalmedia') $src=$node['src']??null;
            if(is_string($src)) {
                $resolved=(new \dokuwiki\File\MediaResolver($page))->resolveId(explode('#',$src,2)[0]);
                if($resolved===$id) self::referenceBlocked('parsed_reference','media_in_use');
            }
            self::inspectInstructions($node,$page,$id,$wrapVerified);
        }
    }
    private static function checkReferences(string $id): void {
        global $conf,$ID;
        if(empty($conf['refcheck'])) self::referenceBlocked('disabled','media_reference_check_disabled');
        if(media_inuse($id)) self::referenceBlocked('indexed_reference','media_in_use');
        require_once DOKU_INC.'inc/search.php';
        require_once DOKU_INC.'inc/parserutils.php';
        // Index may be stale. Scan all current page sources, including hidden/ACL-
        // denied pages, without returning their names or contents to the caller.
        $root=realpath($conf['datadir']);
        if(!$root) self::referenceBlocked('data_root_unavailable');
        $count=0;$total=0;$deadline=microtime(true)+10;
        $basename=strtolower(substr($id,strrpos($id,':')+1));
        $keep=$ID;$wrapVerified=null;
        try {
            $it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::SELF_FIRST);
            foreach($it as $entry) {
                if(microtime(true)>$deadline) self::referenceBlocked('deadline');
                if($entry->isLink()) self::referenceBlocked('symlink');
                if($entry->isDir()) continue;
                if(!$entry->isFile()) self::referenceBlocked('non_regular_entry');
                if(!str_ends_with($entry->getFilename(),'.txt')) continue;
                $size=$entry->getSize();
                if(++$count>5000) self::referenceBlocked('page_count_limit');
                if($size>1048576) self::referenceBlocked('page_size_limit');
                if(($total+=$size)>33554432) self::referenceBlocked('total_size_limit');
                $file=$entry->getPathname();
                $raw=@file_get_contents($file,false,null,0,1048577);
                if(!is_string($raw)||strlen($raw)!==$size) self::referenceBlocked('page_read_failed');
                // Also catch ordinary literal links and encoded fetch URLs.
                $plain=strtolower(html_entity_decode(rawurldecode(rawurldecode($raw)),ENT_QUOTES|ENT_HTML5,'UTF-8'));
                if(str_contains($plain,$basename)) self::referenceBlocked('literal_name_match','media_in_use');
                $page=pathID(substr($file,strlen($root)));
                if(!is_string($page)||$page===''||realpath(wikiFN($page))!==$file) self::referenceBlocked('page_path_mismatch');
                $ID=$page;
                $instructions=p_get_instructions($raw);
                if(!is_array($instructions)) self::referenceBlocked('parser_result_invalid');
                self::inspectInstructions($instructions,$page,$id,$wrapVerified);
                if(microtime(true)>$deadline) self::referenceBlocked('deadline');
            }
        } catch(MediaMutationException $e) {throw $e;}
        catch(\Throwable) {self::referenceBlocked('scan_exception');}
        finally {$ID=$keep;}
    }
    /** Existing nearest parent, checked under the native guard. Never create
     * directories or copy across devices merely to make preflight succeed. */
    private static function sameMediaFilesystem(string $state,string $target): bool {
        $parent=dirname($target);
        while(!file_exists($parent)&&!is_link($parent)) {
            $next=dirname($parent);
            if($next===$parent) return false;
            $parent=$next;
        }
        clearstatcache(true,$state);clearstatcache(true,$parent);
        if(is_link($state)||is_link($parent)||!is_dir($state)||!is_dir($parent)) return false;
        $a=@stat($state);$b=@stat($parent);
        return is_array($a)&&is_array($b)&&$a['dev']===$b['dev'];
    }
    private static function apply(array $c,string $name,array $args,?array $stage=null,string $nonce='',?array $validated=null): array {
        global $conf,$REV;
        if(!MediaGuard::exclusive()) self::denied('media_guard_busy');
        $id=$args['media'];
        if(!self::destinationAllowed($c,$id)) self::denied('media_write_denied');
        $acl=auth_quickaclcheck(mediaAclPath($id));
        if($acl<($name==='core_deleteMedia'?AUTH_DELETE:AUTH_UPLOAD)) self::denied('media_write_acl_denied');
        $target=mediaFN($id);
        self::safePath($target,$conf['mediadir']);
        self::safePath(mediaMetaFN($id,'.changes'),$conf['mediametadir']);
        if($name!=='core_deleteMedia'&&!self::sameMediaFilesystem($c['state_dir'],$target))
            self::denied('media_filesystem_mismatch');
        if($name==='core_preflightMediaUpload') {
            clearstatcache(true,$target);
            if(file_exists($target)||is_link($target)) self::denied('revision_conflict');
            $ext=pathinfo($id,PATHINFO_EXTENSION);
            if(!array_key_exists($ext,getMimeTypes())) self::denied('media_extension_denied');
            [$nativeExt,$mime,$download]=mimetype($id);
            if($nativeExt!==$ext||!MediaFormats::nativeMimeAllowed($ext,$mime,(bool)$download)) self::denied('media_mime_denied');
            return ['ok'=>true,'id'=>$id,'ready'=>true,'note'=>'Advisory only; no file fetched or written. Native checks repeat at upload.'];
        }
        $transfer=ToolPolicy::isMediaTransfer($name);
        $moveChecks=in_array($name,['core_moveMedia','core_preflightMediaMove'],true);
        $new=$name==='core_uploadMedia'||$transfer;
        $limit=self::snapshotLimit($c,$id);
        $current=self::snapshot($target,$limit);
        self::matchExpected($current,$new?0:$args['expected_revision'],$new?'':$args['expected_sha256']);
        $source=null;$sourceSnapshot=null;$sourceLimit=0;
        if($transfer) {
            $src=$args['source_media'];
            if(!self::allowedId($src)||cleanID($src)!==$src||$src===$id||
                pathinfo($src,PATHINFO_EXTENSION)!==pathinfo($id,PATHINFO_EXTENSION)||pathinfo($id,PATHINFO_EXTENSION)==='3mf'||
                auth_quickaclcheck(mediaAclPath($src))<AUTH_READ)
                self::denied('media_read_denied');
            if($moveChecks&&(!self::destinationAllowed($c,$src)||
                auth_quickaclcheck(mediaAclPath($src))<AUTH_DELETE))
                self::denied('media_write_acl_denied');
            $source=mediaFN($src);
            self::safePath($source,$conf['mediadir']);
            $sourceLimit=min(33554432,self::snapshotLimit($c,$src),max(self::transferLimit($id),StreamMedia::limit($c,$id)));
            $sourceSnapshot=self::snapshot($source,$sourceLimit);
            self::matchExpected($sourceSnapshot,$args['source_revision'],$args['source_sha256']);
            if($moveChecks) {
                if(empty($conf['mediarevisions'])||$sourceSnapshot['revision']>=time())
                    self::denied('media_revision_unavailable');
                self::safePath(mediaMetaFN($src,'.changes'),$conf['mediametadir']);
                self::checkReferences($src);
                if($name==='core_preflightMediaMove') {
                    $ext=pathinfo($id,PATHINFO_EXTENSION);
                    if(!array_key_exists($ext,getMimeTypes())) self::denied('media_extension_denied');
                    [$nativeExt,$mime,$download]=mimetype($id);
                    if($nativeExt!==$ext||!MediaFormats::nativeMimeAllowed($ext,$mime,(bool)$download)) self::denied('media_mime_denied');
                    return ['ok'=>true,'id'=>$id,'ready'=>true,'source_id'=>$src,
                        'source_revision'=>$sourceSnapshot['revision'],'source_sha256'=>$sourceSnapshot['sha256'],
                        'note'=>'Advisory only: ACL, target absence, MIME mapping, source revision/digest, history setting and reference scan checked. No media or page changed; content validation and all mutation checks run again on move.'];
                }
            }
        }
        if($name==='core_deleteMedia') {
            self::checkReferences($id);
            self::archive($id,$current,$limit);
            $result=media_delete($id,$acl);
            clearstatcache(true,$target);
            if(!($result&DOKU_MEDIA_DELETED)||file_exists($target)||is_link($target)) self::denied('media_operation_unconfirmed');
            error_log('mcpoauth: media delete confirmed id='.$id);
            return ['ok'=>true,'id'=>$id,'deleted'=>true,'previous_revision'=>$current['revision'],'sha256'=>$current['sha256']];
        }
        $restore=$name==='core_restoreMedia';
        $temp=null;$keep=$REV;
        try {
            $bytes=null;$streamLimit=StreamMedia::limit($c,$id);
            if($stage!==null) {
                $size=$stage['size'];$hash=$stage['sha256'];
                $temp=StreamMedia::claim($c,$nonce,$size,$hash,$streamLimit);
            } elseif($transfer) {
                $size=$sourceSnapshot['size'];$hash=$sourceSnapshot['sha256'];
                $dest=StreamMedia::nativeStage($c);
                StreamMedia::copy($source,$dest,$size,$hash,$sourceLimit);
                $temp=$dest;
            } elseif($restore) {
                if(empty($conf['mediarevisions'])) self::denied('media_revision_unavailable');
                $source=mediaFN($id,$args['source_revision']);
                self::safePath($source,$conf['mediaolddir']);
                $old=self::snapshot($source,$limit);
                if($old===null||!hash_equals($old['sha256'],$args['source_sha256'])) self::denied('media_source_conflict');
                $size=$old['size'];$hash=$args['source_sha256'];
                if($size>self::transferLimit($id)||($streamLimit>0&&pathinfo($id,PATHINFO_EXTENSION)==='3mf')) {
                    if($streamLimit<$size) self::denied('media_too_large_or_invalid');
                    $dest=StreamMedia::nativeStage($c);
                    StreamMedia::copy($source,$dest,$size,$hash,$streamLimit);$temp=$dest;
                } else {
                    $bytes=@file_get_contents($source,false,null,0,self::transferLimit($id)+1);
                }
            } else {
                $bytes=base64_decode($args['base64'],true);
                $hash=$args['sha256'];
                if($bytes===false||base64_encode($bytes)!==$args['base64']) self::denied('invalid_media_base64');
                $size=strlen($bytes);
            }
            if($temp!==null) {
                // Small files keep the exact existing full-content checks;
                // above their legacy size use only reviewed binary validators.
                if($size<=self::transferLimit($id)&&pathinfo($id,PATHINFO_EXTENSION)!=='3mf') {
                    $bytes=@file_get_contents($temp,false,null,0,self::transferLimit($id)+1);
                } else {
                    $ext=pathinfo($id,PATHINFO_EXTENSION);
                    [$mime,$download]=self::streamMime($id);
                    if($validated!==null) {
                        // claim() already verified the exact private bytes
                        // before and after rename. Receipt is bound to them,
                        // the destination intent and the current policy.
                        if($validated!==['format'=>$ext,'mime'=>$mime,'download'=>$download,'size'=>$size,'sha256'=>$hash])
                            self::denied('invalid_media_intent');
                    } else {
                        MediaFormats::validateStream($ext,$mime,$download,$temp,$size,max(1,StreamMedia::timeout($c)-10));
                    }
                }
            }
            if($bytes!==null||$temp===null) {
                if(!is_string($bytes)||strlen($bytes)!==$size||!hash_equals($hash,hash('sha256',$bytes))) self::denied('media_hash_mismatch');
                self::validateBytes($id,$bytes,$c['state_dir']);
            }
            if($current!==null) self::archive($id,$current,$limit);
            if($temp===null) {
                $dest=$c['state_dir'].'/media-stage-'.bin2hex(random_bytes(32));
                Storage::writeNew($dest,$bytes);$temp=$dest;
            } elseif(!@touch($temp)) self::denied('stream_storage_unsafe');
            unset($bytes);
            if($restore) $REV=$args['source_revision'];
            else $REV=0;
            $move=static function(string $from,string $to) use($temp,$target,$current,$hash,$limit,$size): bool {
                if($from!==$temp||$to!==$target||!MediaGuard::exclusive()) return false;
                if(is_link($from)||!is_file($from)||filesize($from)!==$size||hash_file('sha256',$from)!==$hash) return false;
                $a=@stat($from);$b=@stat(dirname($to));
                if(!$a||!$b||$a['dev']!==$b['dev']) return false; // no cross-device copy fallback
                clearstatcache(true,$to);
                if(is_link($to)) return false;
                if($current===null) return @link($from,$to); // atomic no-clobber
                $now=self::snapshot($to,$limit);
                if($now!==$current) return false;
                return @rename($from,$to); // same filesystem and exclusive native request lock
            };
            $result=media_save(['name'=>$temp],$id,$current!==null,$acl,$move);
            $after=self::snapshot($target,$limit);
            if($result!==$id||$after===null||!hash_equals($hash,$after['sha256'])||$after['size']!==$size||
                ($current!==null&&$after['revision']<=$current['revision'])) self::denied('media_operation_unconfirmed');
            error_log('mcpoauth: media write confirmed id='.$id.' revision='.$after['revision']);
            if($transfer) {
                $result=['ok'=>true,'id'=>$id,'complete'=>true,'source_id'=>$args['source_media'],
                    'source_status'=>'unchanged']+$after;
                if($name==='core_moveMedia') {
                    // Confirm destination first. The ordinary guarded deletion
                    // rechecks source ACL, revision, digest and all references.
                    // Never roll back/delete a confirmed destination on error.
                    try {
                        $deleted=self::apply($c,'core_deleteMedia',['media'=>$args['source_media'],
                            'expected_revision'=>$args['source_revision'],'expected_sha256'=>$args['source_sha256']]);
                        if(($deleted['deleted']??false)!==true) self::denied('media_operation_unconfirmed');
                        $result['source_status']='deleted';
                    } catch(\Throwable) {
                        $result['complete']=false;$result['source_status']='unconfirmed';
                        $result['note']='Destination confirmed. Re-read both IDs before any retry; source deletion not confirmed.';
                    }
                }
                return $result;
            }
            return ['ok'=>true,'id'=>$id]+$after;
        } finally {$REV=$keep;if($temp!==null) @unlink($temp);}
    }
}
