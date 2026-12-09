<?php
declare(strict_types=1);

namespace DokuWikiMcpOAuth;

use DomainException;
use stdClass;

/** Defense-in-depth gate. Call only after validating the OAuth access token. */
final class ToolPolicy
{
    private const READ = [
        'core_getAccessStatus', 'core_whoAmI', 'core_getWikiVersion', 'core_aclCheck',
        'core_listPages', 'core_searchPages', 'core_getPage',
        'core_getPageInfo', 'core_getPageHistory', 'core_getPageLinks',
        'core_getRecentPageChanges',
    ];
    // Picker fallback keeps URL resolution inside a user-authorized ChatGPT component.
    public const PICKER_URI='ui://mcpoauth/media-picker.html';
    // Media writes are controlled by an independent scope and explicit destination policy.
    private const MEDIA_READ = ['core_listMedia', 'core_getMediaInfo', 'core_getMediaHistory', 'core_getMediaUsage', 'core_getMedia', 'core_searchMedia','core_getMediaInventory','core_auditMedia','core_getMediaDigest','core_getMediaDownloadLink','core_probeMediaFile','core_openMediaPicker','core_pickerProbeMediaFile','core_inspectMediaFile','core_pickerExportMedia'];
    // The provider file ID is opaque metadata. It is not used for URL
    // resolution, authorization, destination paths, or native media intents.
    public static function validProviderFileId(mixed $id): bool {
        return is_string($id)&&strlen($id)<=8192;
    }
    public static function isMediaRead(string $name): bool {
        return in_array($name, self::MEDIA_READ, true);
    }
    // Central exact-version compatibility registry; reviewed upstream commits.
    // Mort d changes only VERSION and date parsing in doku.php.
    public const MEDIA_RELEASES = [
        'Release 2026-07-14c "Mort"' => 'e674707568da10ecfdba47a1c21acccefd168ff9',
        'Release 2026-07-14d "Mort"' => 'd8f97ebcc93055567a9a9a4ecbb7c825a6230e64',
    ];
    // Installer digest pins are separate from the exact runtime compatibility gate.
    public const MEDIA_ARCHIVE_SHA256 = [
        'Release 2026-07-14d "Mort"' => '7fcbffd115f53155525f243e591b492198df47c7244fc67a47cbe767e4a608b1',
        'Release 2026-07-14c "Mort"' => '7e9b4dcb5ecb91a57f71b9b77dcec7bcf929959881464796611349ed1d183176',
    ];
    public static function supportsMediaRead(mixed $version): bool {
        return is_string($version) && isset(self::MEDIA_RELEASES[$version]);
    }
    private const WRITE = ['core_savePage', 'core_appendPage'];
    private const MEDIA_WRITE = ['core_preflightMediaUpload','core_uploadMedia','core_replaceMedia','core_deleteMedia','core_restoreMedia','core_uploadMediaFile','core_replaceMediaFile','core_pickerUploadMediaFile','core_pickerReplaceMediaFile'];
    private const MEDIA_TRANSFER=['core_copyMedia','core_moveMedia','core_preflightMediaMove'];
    public static function isMediaTransfer(string $name): bool {return in_array($name,self::MEDIA_TRANSFER,true);}
    public static function isBatchUpload(string $name): bool {return $name==='core_uploadMediaFiles';}
    public static function isMediaLink(string $name): bool {return $name==='core_appendMediaLinks';}
    public static function isMediaWrite(string $name): bool {return in_array($name,self::MEDIA_WRITE,true)||self::isBatchUpload($name)||self::isMediaTransfer($name);}
    public static function isFileWrite(string $name): bool {return in_array($name,['core_uploadMediaFile','core_replaceMediaFile','core_pickerUploadMediaFile','core_pickerReplaceMediaFile'],true);}
    public static function mediaWriteTools(): array {return self::MEDIA_WRITE;}
    private const ARGUMENTS = [
        'core_getAccessStatus'=>[], 'core_whoAmI'=>[], 'core_getWikiVersion'=>[], 'core_aclCheck'=>['page'],
        'core_listPages'=>['namespace','depth','hash'], 'core_searchPages'=>['query'],
        'core_getPage'=>['page','rev'], 'core_getPageInfo'=>['page','rev','author','hash'],
        'core_getPageHistory'=>['page','first'], 'core_getPageLinks'=>['page'],
        'core_getRecentPageChanges'=>['timestamp'],
        'core_listMedia'=>['namespace','depth'], 'core_getMediaInfo'=>['media','rev','hash'],
        'core_getMediaHistory'=>['media','first'], 'core_getMediaUsage'=>['media'],
        'core_getMedia'=>['media','rev'],
        'core_getMediaDigest'=>['media','rev'], 'core_getMediaDownloadLink'=>['media','rev'],
        'core_probeMediaFile'=>['file'],
        'core_inspectMediaFile'=>['file'],
        'core_openMediaPicker'=>[],
        'core_pickerExportMedia'=>['media','rev'],
        'core_pickerProbeMediaFile'=>['file'],
        'core_pickerUploadMediaFile'=>['media','file'],
        'core_pickerReplaceMediaFile'=>['media','file','expected_revision','expected_sha256'],
        'core_searchMedia'=>['namespace','depth','query','limit','offset'],
        'core_getMediaInventory'=>['namespace','depth'],
        'core_auditMedia'=>['media_ids','mode'],
        'core_uploadMedia'=>['media','base64','sha256'],
        'core_uploadMediaFile'=>['media','file'],
        'core_uploadMediaFiles'=>['media_ids','files','strict_preflight'],
        'core_preflightMediaUpload'=>['media'],
        'core_copyMedia'=>['media','source_media','source_revision','source_sha256'],
        'core_moveMedia'=>['media','source_media','source_revision','source_sha256','confirm'],
        'core_preflightMediaMove'=>['media','source_media','source_revision','source_sha256'],
        'core_appendMediaLinks'=>['page','media_ids','expected_revision','expected_hash'],
        'core_replaceMediaFile'=>['media','file','expected_revision','expected_sha256'],
        'core_replaceMedia'=>['media','base64','sha256','expected_revision','expected_sha256'],
        'core_deleteMedia'=>['media','expected_revision','expected_sha256'],
        'core_restoreMedia'=>['media','source_revision','source_sha256','expected_revision','expected_sha256'],
        'core_deletePage'=>['page','expected_revision','expected_hash','confirm'],
        'core_savePage'=>['page','text','summary','isminor','expected_revision','expected_hash'],
        'core_appendPage'=>['page','text','summary','isminor','expected_revision','expected_hash'],
    ];
    // Independent deletion policy: empty, exact IDs, or explicit wiki-wide opt-in.
    // Wildcard writes alone never grant deletion; wildcard is never a call target.
    public static function validDeletePageId(mixed $id): bool {
        return is_string($id)&&strlen($id)<=255&&
            preg_match('/^[a-z0-9_][a-z0-9_-]*(?::[a-z0-9_][a-z0-9_-]*)*$/D',$id)===1;
    }
    public static function validDeletePages(mixed $ids,bool $writes,array $writePages): bool {
        if(!is_array($ids)||!array_is_list($ids)||count($ids)>100||($ids&&!$writes)) return false;
        if($ids===['*']) return $writes && $writePages===['*'];
        if(in_array('*',$ids,true)) return false;
        foreach($ids as $id) {
            if(!self::validDeletePageId($id)||cleanID($id)!==$id||
                ($writePages!==['*']&&!in_array($id,$writePages,true))) return false;
        }
        return count(array_unique($ids))===count($ids);
    }
    // The runtime check independently enforces the write boundary, even if a
    // malformed configuration is supplied. '*' is a policy, not a page ID.
    public static function deleteTargetAllowed(mixed $id,array $c): bool {
        if(!self::validDeletePageId($id)||($c['enable_writes']??false)!==true) return false;
        $writes=$c['write_pages']??[];
        $deletes=$c['delete_pages']??[];
        if(!is_array($writes)||!is_array($deletes)) return false;
        if($deletes===['*']) return $writes===['*'];
        if(in_array('*',$deletes,true)) return false;
        return in_array($id,$deletes,true)&&($writes===['*']||in_array($id,$writes,true));
    }
    private const LIFECYCLE = ['initialize', 'ping', 'notifications/initialized', 'notifications/cancelled', 'tools/list'];

    /** @param list<string> $scopes Verified scopes, never client-supplied. */
    public static function allowedTools(array $scopes): array
    {
        if (!in_array('wiki:read', $scopes, true)) {
            return [];
        }
        $tools=self::READ;
        if(in_array('wiki:media:read',$scopes,true)) $tools=array_merge($tools,self::MEDIA_READ);
        if(in_array('wiki:write',$scopes,true)) $tools=array_merge($tools,self::WRITE);
        if(in_array('wiki:write',$scopes,true)&&in_array('wiki:delete',$scopes,true)) $tools[]='core_deletePage';
        if(in_array('wiki:media:write',$scopes,true)) $tools=array_merge($tools,self::MEDIA_WRITE,['core_uploadMediaFiles']);
        if(in_array('wiki:media:write',$scopes,true)&&in_array('wiki:media:read',$scopes,true)) $tools=array_merge($tools,self::MEDIA_TRANSFER);
        if(in_array('wiki:write',$scopes,true)&&in_array('wiki:media:read',$scopes,true)) $tools[]='core_appendMediaLinks';
        return $tools;
    }

    /** Scopes advertised for a configured tool, not a grant. */
    public static function requiredScopes(string $name): array {
        if($name==='core_deletePage') return ['wiki:read','wiki:write','wiki:delete'];
        if(self::isMediaLink($name)) return ['wiki:read','wiki:write','wiki:media:read'];
        if(self::isMediaTransfer($name)) return ['wiki:read','wiki:media:read','wiki:media:write'];
        if(self::isMediaWrite($name)) return ['wiki:read','wiki:media:write'];
        if(self::isMediaRead($name)) return ['wiki:read','wiki:media:read'];
        if(in_array($name,self::WRITE,true)) return ['wiki:read','wiki:write'];
        return ['wiki:read'];
    }

    /**
     * Validate a single decoded JSON-RPC request (objects decoded as stdClass).
     * The caller must enforce wiki ACL, validate tool schemas, guard against
     * concurrent writes, filter tools/list and dispatch only this checked request.
     * This class does not authenticate tokens or execute wiki operations.
     */
    public static function assertAllowed(mixed $request, array $scopes,bool $privateIntent=false,bool $stagedIntent=false): void
    {
        if($stagedIntent&&!$privateIntent) throw new DomainException('Private stage denied');
        if (!$request instanceof stdClass || ($request->jsonrpc ?? null) !== '2.0'
            || !is_string($request->method ?? null) || self::allowedTools($scopes) === []) {
            throw new DomainException('MCP request denied');
        }
        // Only a fixed, static UI bundle is a resource on this server.
        // Authenticated base-scope clients need its descriptors during tool
        // discovery, before they can request any media scope. All media data
        // operations remain protected by their own tool-level scopes.
        if ($request->method==='resources/list') {
            if(isset($request->params)&&(!$request->params instanceof stdClass||get_object_vars($request->params)!==[]))
                throw new DomainException('Invalid resource list');
            return;
        }
        if ($request->method==='resources/read') {
            if(!($request->params??null) instanceof stdClass||array_keys(get_object_vars($request->params))!==['uri']||
                ($request->params->uri??null)!==self::PICKER_URI) throw new DomainException('Resource denied');
            return;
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
        if (array_diff(array_keys(get_object_vars($arguments)),self::ARGUMENTS[$name])) {
            throw new DomainException('Unexpected tool argument');
        }
        // Composite tools are proxy-only, never native one-time intents.
        if(self::isBatchUpload($name)||self::isMediaLink($name)) {
            if($privateIntent) throw new DomainException('Composite intent denied');
            $ids=$arguments->media_ids??null;
            if(!is_array($ids)||!array_is_list($ids)||count($ids)<1||count($ids)>(self::isMediaLink($name)?10:3)) throw new DomainException('Invalid media batch');
            foreach($ids as $id) {
                if(!is_string($id)||strlen($id)>255||!preg_match('/^[a-z0-9_][a-z0-9_-]*(?::[a-z0-9_][a-z0-9_-]*)*:[a-z0-9_][a-z0-9_-]*(?:\.tar(?=\.gz$|\.bz2$|\.xz$))?\.[a-z0-9]+$/D',$id)) throw new DomainException('Invalid media ID');
            }
            if(count(array_unique($ids))!==count($ids)) throw new DomainException('Duplicate media ID');
            if(self::isBatchUpload($name)) {
                if(property_exists($arguments,'strict_preflight')&&!is_bool($arguments->strict_preflight)) throw new DomainException('Invalid preflight flag');
                $files=$arguments->files??null;
                if(!is_array($files)||!array_is_list($files)||count($files)!==count($ids)) throw new DomainException('Invalid file batch');
                foreach($ids as $i=>$id) self::assertAllowed((object)['jsonrpc'=>'2.0','method'=>'tools/call','params'=>(object)['name'=>'core_uploadMediaFile','arguments'=>(object)['media'=>$id,'file'=>$files[$i]]]],$scopes);
            } else {
                $page=$arguments->page??null;
                if(!is_string($page)||strlen($page)>255||!preg_match('/^[a-z0-9_][a-z0-9_-]*(?::[a-z0-9_][a-z0-9_-]*)*$/D',$page)||!is_int($arguments->expected_revision??null)||$arguments->expected_revision<1||!is_string($arguments->expected_hash??null)||!preg_match('/^[a-f0-9]{32}$/D',$arguments->expected_hash)) throw new DomainException('Invalid page link precondition');
            }
            return;
        }
        if($name==='core_getMediaInventory' && $privateIntent) throw new DomainException('Composite intent denied');
        if($name==='core_auditMedia') {
            if($privateIntent) throw new DomainException('Composite intent denied');
            $ids=$arguments->media_ids??null;$mode=$arguments->mode??null;
            if(!is_array($ids)||!array_is_list($ids)||count($ids)<1||count($ids)>3||
                !in_array($mode,['duplicates','references'],true)) throw new DomainException('Invalid audit selection');
            foreach($ids as $id) {
                if(!is_string($id)) throw new DomainException('Invalid audit ID');
                self::assertAllowed((object)['jsonrpc'=>'2.0','method'=>'tools/call',
                    'params'=>(object)['name'=>$mode==='duplicates'?'core_getMediaDigest':'core_getMediaUsage',
                        'arguments'=>(object)['media'=>$id]]],$scopes);
            }
            if(count(array_unique($ids))!==count($ids)) throw new DomainException('Duplicate audit ID');
            return;
        }
        // Deliberately separate, read-only shape inspection. Never forward its
        // arbitrary JSON value to another API or a file/network operation.
        if($name==='core_inspectMediaFile') {
            if(!property_exists($arguments,'file')) throw new DomainException('Missing diagnostic argument');
            return;
        }
        foreach(get_object_vars($arguments) as $key=>$value) {
            $ok=match($key) {
                'rev','first','depth','timestamp','expected_revision','source_revision','limit','offset'=>is_int($value)&&$value>=0,
                'hash','author','isminor','confirm'=>is_bool($value),
                'file'=>$value instanceof stdClass || ($name==='core_probeMediaFile' && is_string($value) && preg_match('/^file_[a-zA-Z0-9_-]{1,250}$/D',$value)===1),
                default=>is_string($value),
            };
            if(!$ok) throw new DomainException('Invalid tool argument');
        }
        // A bare ID is accepted ONLY as a diagnostic; it cannot resolve or fetch a file.
        if($name==='core_probeMediaFile' && is_string($arguments->file??null)) return;
        if(self::isFileWrite($name)||in_array($name,['core_probeMediaFile','core_pickerProbeMediaFile'],true)) {
            $f=$arguments->file??null;
            if(!$f instanceof stdClass||array_diff(array_keys(get_object_vars($f)),['download_url','file_id','mime_type','file_name'])||
                !is_string($f->download_url??null)||strlen($f->download_url)>8192||
                !self::validProviderFileId($f->file_id??null))
                throw new DomainException('Invalid file input');
            foreach(['mime_type','file_name'] as $k) if(isset($f->$k)&&(!is_string($f->$k)||strlen($f->$k)>512))
                throw new DomainException('Invalid file metadata');
        }
        if (self::isMediaRead($name)&&!in_array($name,['core_probeMediaFile','core_openMediaPicker','core_pickerProbeMediaFile'],true)) {
            // Conservative ASCII IDs for the first iteration; no path traversal,
            // wildcard ACL probes, regex patterns, URL encoding or ambiguous IDs.
            $list = in_array($name,['core_listMedia','core_searchMedia','core_getMediaInventory'],true);
            $id = $list ? ($arguments->namespace ?? '') : ($arguments->media ?? '');
            if ($name==='core_searchMedia' && (!is_string($arguments->query??null) ||
                !preg_match('/^[a-zA-Z0-9_.: -]{1,100}$/D',$arguments->query) || trim($arguments->query)==='' ||
                (isset($arguments->limit) && ($arguments->limit<1 || $arguments->limit>100)) ||
                (isset($arguments->offset) && $arguments->offset>10000))) throw new DomainException('Invalid search argument');
            if (!is_string($id) || strlen($id)>255 ||
                ($id !== '' && !preg_match('/^[a-z0-9_][a-z0-9_.-]*(?::[a-z0-9_][a-z0-9_.-]*)*$/D', $id)) ||
                str_contains($id, '..') ||
                (!$list && $id === '') ||
                ($list && isset($arguments->depth) && ($arguments->depth<1 || $arguments->depth>3)) ||
                ($name === 'core_getMediaHistory' && isset($arguments->first) && $arguments->first>10000)) {
                throw new DomainException('Invalid media argument');
            }
        }
        if (self::isMediaWrite($name)) {
            $id=$arguments->media??null;
            $hash=static fn($value):bool=>is_string($value)&&preg_match('/^[a-f0-9]{64}$/D',$value)===1;
            if(!is_string($id)||strlen($id)>255||
                !preg_match('/^[a-z0-9_][a-z0-9_-]*(?::[a-z0-9_][a-z0-9_-]*)*:[a-z0-9_][a-z0-9_-]*(?:\.tar(?=\.gz$|\.bz2$|\.xz$))?\.[a-z0-9]+$/D',$id)) {
                throw new DomainException('Invalid writable media ID');
            }
            if(in_array($name,['core_uploadMedia','core_replaceMedia'],true)) {
                $b=$arguments->base64??null;
                if(!$hash($arguments->sha256??null)||
                    ($stagedIntent?property_exists($arguments,'base64'):(!is_string($b)||strlen($b)<4||strlen($b)>($privateIntent?16777216:87384))))
                    throw new DomainException('Invalid media bytes or SHA-256');
            }
            if(self::isMediaTransfer($name)) {
                $source=$arguments->source_media??null;
                if(!is_string($source)||strlen($source)>255||$source===$id||
                    !preg_match('/^[a-z0-9_][a-z0-9_-]*(?::[a-z0-9_][a-z0-9_-]*)*:[a-z0-9_][a-z0-9_-]*(?:\.tar(?=\.gz$|\.bz2$|\.xz$))?\.[a-z0-9]+$/D',$source)||
                    pathinfo($source,PATHINFO_EXTENSION)!==pathinfo($id,PATHINFO_EXTENSION)||
                    pathinfo($id,PATHINFO_EXTENSION)==='3mf'||
                    !is_int($arguments->source_revision??null)||$arguments->source_revision<1||
                    !$hash($arguments->source_sha256??null)||($name==='core_moveMedia'&&($arguments->confirm??null)!==true))
                    throw new DomainException('Invalid media transfer');
                return;
            }
            if(!in_array($name,['core_preflightMediaUpload','core_uploadMedia','core_uploadMediaFile','core_pickerUploadMediaFile'],true)) {
                $rev=$arguments->expected_revision??null;$expected=$arguments->expected_sha256??null;
                if(!is_int($rev)||$rev<0||($rev===0?
                    ($name!=='core_restoreMedia'||$expected!==''):!$hash($expected)))
                    throw new DomainException('Invalid expected media revision or SHA-256');
            }
            if($name==='core_restoreMedia'&&(!is_int($arguments->source_revision??null)||
                $arguments->source_revision<=0||!$hash($arguments->source_sha256??null)))
                throw new DomainException('Invalid historical media revision or SHA-256');
        }
        if ($name==='core_deletePage') {
            if($privateIntent || !self::validDeletePageId($arguments->page??null) ||
                ($arguments->confirm??null)!==true ||
                !is_int($arguments->expected_revision??null)||$arguments->expected_revision<1 ||
                !is_string($arguments->expected_hash??null)||!preg_match('/^[a-f0-9]{32}$/D',$arguments->expected_hash))
                throw new DomainException('Invalid explicit page deletion');
            return;
        }
        if (in_array($name, self::WRITE, true)) {
            $page = $arguments->page ?? null;
            $text = $arguments->text ?? null;
            if (!is_string($page) || trim($page) === '' || !is_string($text)
                || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/',$text)!==0
                || preg_match('/[^\p{Z}\p{C}\s]/u', $text) !== 1
                || !is_int($arguments->expected_revision??null)
                || !is_string($arguments->expected_hash??null)
                || ($arguments->expected_revision===0
                    ? $arguments->expected_hash!==''
                    : !preg_match('/^[a-f0-9]{32}$/D',$arguments->expected_hash))) {
                throw new DomainException('Blank or invalid page write denied');
            }
        }
    }
}
