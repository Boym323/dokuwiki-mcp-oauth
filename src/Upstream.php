<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

final class WikiToolException extends \RuntimeException {}

/** Fixed HTTPS upstream; no client-supplied URL, cookies, headers or redirects. */
final class Upstream {
    public function __construct(private array $c) {}
    public function rpc(array $request,int $timeout=25): array {
        if($timeout<25||$timeout>180) throw new \RuntimeException('Invalid upstream timeout');
        $curl=curl_init($this->c['upstream']);
        $out='';
        curl_setopt_array($curl,[
            CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>json_encode($request,JSON_THROW_ON_ERROR),
            CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$this->c['upstream_token'],'Content-Type: application/json','Accept: application/json'],
            CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
            CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>$timeout,
            CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk) use (&$out): int {
                if(strlen($out)+strlen($chunk)>16*1024*1024) return 0;
                $out.=$chunk; return strlen($chunk);
            },
        ]);
        $ok=curl_exec($curl);
        $status=curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        if($ok!==false&&$status===503&&$out==='{"error":"media_guard_busy"}') {
            if(class_exists(Monitoring::class,false)) Monitoring::guardBusy();
            throw new WikiToolException('media_guard_busy');
        }
        if($ok===false||$status!==200) throw new \RuntimeException('Upstream unavailable');
        $data=json_decode($out,false,128,JSON_THROW_ON_ERROR);
        if(!$data instanceof \stdClass||($data->jsonrpc??null)!=='2.0'||
            ($data->id??null)!==($request['id']??null)) throw new \RuntimeException('Invalid upstream response');
        return (array)$data;
    }
    public function call(string $name,array $args=[],int $timeout=25): mixed {
        $r=$this->rpc(['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/call','params'=>['name'=>$name,'arguments'=>(object)$args]],$timeout);
        $result=$r['result']??null;
        $text=$result->content[0]->text??null;
        if(!is_string($text)) throw new \RuntimeException('Invalid wiki response');
        if(($result->isError??true)!==false) {
            throw new WikiToolException($text==='The requested page (revision) does not exist'?'missing_page':'wiki_error');
        }
        $decoded=json_decode($text,true);
        if(json_last_error()===JSON_ERROR_NONE&&is_array($decoded)&&($decoded['ok']??null)===false&&($decoded['error']??null)==='media_guard_busy'&&class_exists(Monitoring::class,false)) Monitoring::guardBusy();
        return json_last_error()===JSON_ERROR_NONE?$decoded:$text;
    }
    /** Page syntax is opaque text, even when it happens to contain valid JSON. */
    private function rawPage(string $page,int $revision=0): string {
        $r=$this->rpc(['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/call',
            'params'=>['name'=>'core_getPage','arguments'=>['page'=>$page,'rev'=>$revision]]]);
        $result=$r['result']??null;
        $text=$result->content[0]->text??null;
        if(($result->isError??true)!==false||!is_string($text))
            throw new WikiToolException('page_readback_failed');
        return $text;
    }
    private static function matchesPageInfo(mixed $info,string $page,string $hash): bool {
        return is_array($info)&&($info['id']??null)===$page&&is_int($info['revision']??null)&&
            $info['revision']>0&&is_string($info['hash']??null)&&hash_equals($hash,$info['hash']);
    }
    // Limit inline content rather than treating the RPC response cap as a file limit.
    public const MEDIA_INLINE_LIMIT=65536;
    public const MEDIA_EXPORT_LIMIT=1048576;
    public const MEDIA_EXPORT_MAX=4194304;
    public static function exportLimit(): int {
        $limit=ini_parse_quantity((string)ini_get('memory_limit'));
        return $limit>0&&$limit-memory_get_usage(true)>=96*1048576?self::MEDIA_EXPORT_MAX:self::MEDIA_EXPORT_LIMIT;
    }
    /** Private picker only: native guard limits actual read before encoding. */
    public function readExport(array $args): array {
        $limit=self::exportLimit();
        $media=$args['media'];$rev=$args['rev']??0;
        $value=$this->call('plugin_mcpoauth_mediaExport',['media'=>$media,'rev'=>$rev,'maxBytes'=>$limit]);
        if(is_array($value)&&($value['ok']??null)===false&&($value['error']??null)==='media_guard_busy')
            throw new WikiToolException('media_guard_busy');
        if(!is_array($value)||($value['ok']??false)!==true||($value['id']??null)!==$media||
            !is_int($value['revision']??null)||$value['revision']<1||($rev!==0&&$value['revision']!==$rev)||
            !is_int($value['size']??null)||$value['size']<1||$value['size']>$limit||
            ($value['encoding']??null)!=='base64'||!is_string($value['data']??null)||
            strlen($value['data'])>4*(int)ceil($limit/3)||
            !is_string($value['sha256']??null)||!preg_match('/^[a-f0-9]{64}$/D',$value['sha256']))
            throw new WikiToolException('media_export_unavailable');
        $bytes=base64_decode($value['data'],true);
        if(!is_string($bytes)||strlen($bytes)!==$value['size']||base64_encode($bytes)!==$value['data']||
            !hash_equals($value['sha256'],hash('sha256',$bytes))) throw new WikiToolException('media_changed');
        if(class_exists(Monitoring::class,false)) Monitoring::mediaOut(strlen($bytes));
        unset($bytes);
        return array_intersect_key($value,array_flip(['id','revision','size','sha256','encoding','data']));
    }
    public function readMedia(array $args,int $limit=self::MEDIA_INLINE_LIMIT): array {
        if(!in_array($limit,[self::MEDIA_INLINE_LIMIT,self::MEDIA_EXPORT_LIMIT],true)) throw new WikiToolException('invalid_media_limit');
        $media=$args['media'];
        $info=$this->call('core_getMediaInfo',['media'=>$media,'rev'=>$args['rev']??0]);
        if(!is_array($info)||($info['id']??null)!==$media||
            !is_int($info['size']??null)||$info['size']<0||
            !is_int($info['revision']??null)||$info['revision']<=0) throw new WikiToolException('invalid_media_metadata');
        if($info['size']>$limit) throw new WikiToolException('media_too_large');
        $rev=$info['revision'];
        $checked=$this->call('core_getMediaInfo',['media'=>$media,'rev'=>$rev,'hash'=>true]);
        if(!is_array($checked)||($checked['id']??null)!==$media||($checked['revision']??null)!==$rev||
            ($checked['size']??null)!==$info['size']||!is_string($checked['hash']??null)||
            !preg_match('/^[a-f0-9]{32}$/D',$checked['hash'])) throw new WikiToolException('media_changed');
        $r=$this->rpc(['jsonrpc'=>'2.0','id'=>1,'method'=>'tools/call',
            'params'=>['name'=>'core_getMedia','arguments'=>['media'=>$media,'rev'=>$rev]]]);
        $result=$r['result']??null;
        $encoded=$result->content[0]->text??null;
        if(($result->isError??true)!==false||!is_string($encoded)||
            strlen($encoded)>4*(int)ceil($limit/3)) throw new WikiToolException('media_read_failed');
        $bytes=base64_decode($encoded,true);
        if($bytes===false||base64_encode($bytes)!==$encoded||strlen($bytes)!==$info['size']||
            !hash_equals($checked['hash'],md5($bytes))) throw new WikiToolException('media_changed');
        // A second native metadata check detects revision replacement and ACL loss.
        $after=$this->call('core_getMediaInfo',['media'=>$media,'rev'=>$rev,'hash'=>true]);
        if(!is_array($after)||($after['id']??null)!==$media||($after['revision']??null)!==$rev||
            ($after['size']??null)!==strlen($bytes)||($after['hash']??null)!==$checked['hash']) {
            throw new WikiToolException('media_changed');
        }
        if(class_exists(Monitoring::class,false)) Monitoring::mediaOut(strlen($bytes));
        return ['id'=>$media,'revision'=>$rev,'size'=>strlen($bytes),
            'sha256'=>hash('sha256',$bytes),'encoding'=>'base64','data'=>$encoded];
    }
    public function assertIdentity(): void {
        $who=$this->call('core_whoAmI');
        if(!is_array($who)||($who['login']??null)!==$this->c['user']||
            ($who['isadmin']??true)!==false||($who['ismanager']??true)!==false||
            !in_array('mcp',$who['groups']??[],true)) throw new \RuntimeException('Unexpected upstream identity');
    }
    /** A single fixed non-admin account, explicit page allowlist or wiki-wide ACL mode, optimistic precondition + wiki lock. */
    public function write(string $name,array $args): void {
        $page=$args['page'];
        $delete=$name==='core_deletePage';
        if($delete&&(!ToolPolicy::deleteTargetAllowed($page,$this->c)||
            ($args['confirm']??null)!==true||
            !is_int($args['expected_revision']??null)||$args['expected_revision']<1||
            !is_string($args['expected_hash']??null)||!preg_match('/^[a-f0-9]{32}$/D',$args['expected_hash'])))
            throw new WikiToolException('delete_page_denied');
        if(!$this->c['enable_writes']||($this->c['write_pages']!==['*']&&!in_array($page,$this->c['write_pages'],true))||
            !is_string($page)||$page===''||str_contains($page,'*')||cleanID($page)!==$page) throw new WikiToolException('write_page_denied');
        $revision=$args['expected_revision']; $hash=$args['expected_hash'];
        unset($args['expected_revision'],$args['expected_hash']);
        $mutex=fopen($this->c['state_dir'].'/write.lock','c');
        if(!$mutex||!flock($mutex,LOCK_EX|LOCK_NB)) {
            if(is_resource($mutex)) fclose($mutex);
            throw new WikiToolException('another_write_in_progress');
        }
        $locked=false;
        try {
            $acl=$this->call('core_aclCheck',['page'=>$page]);
            if(!is_int($acl)||$acl<($revision===0?4:2)) throw new WikiToolException('write_acl_denied');
            $locked=in_array($page,(array)$this->call('core_lockPages',['pages'=>[$page]]),true);
            if(!$locked) throw new WikiToolException('page_locked');
            try {$info=$this->call('core_getPageInfo',['page'=>$page,'hash'=>true]);}
            catch(WikiToolException $e) {
                if($e->getMessage()!=='missing_page') throw $e;
                $info=null;
            }
            if($revision===0 ? $info!==null : (!is_array($info)||($info['revision']??null)!==$revision||
                !is_string($info['hash']??null)||!hash_equals($hash,$info['hash']))) {
                throw new WikiToolException('revision_conflict');
            }
            if($delete) {
                // Refuse ambiguous same-second history and visible indexed backlinks.
                // Native backlinks are ACL-filtered and the index may lag: the administrator
                // must independently review other references before deleting each page.
                if($revision>=time()) throw new WikiToolException('delete_revision_too_recent');
                $refs=$this->call('core_getPageBackLinks',['page'=>$page]);
                if(!is_array($refs)||!array_is_list($refs)) throw new WikiToolException('delete_reference_check_failed');
                foreach($refs as $ref) if(!is_string($ref)||$ref!==$page)
                    throw new WikiToolException('delete_page_referenced');
                // Fixed native operation; no caller-supplied text or summary.
                if($this->call('core_savePage',['page'=>$page,'text'=>'','summary'=>'MCP: explicit page deletion','isminor'=>false])!==1)
                    throw new WikiToolException('delete_not_confirmed');
                try {
                    $this->call('core_getPageInfo',['page'=>$page,'hash'=>true]);
                    throw new WikiToolException('delete_confirmation_failed');
                } catch(WikiToolException $e) {
                    if($e->getMessage()!=='missing_page') throw $e;
                }
                $old=$this->call('core_getPageInfo',['page'=>$page,'rev'=>$revision,'hash'=>true]);
                if(!is_array($old)||($old['revision']??null)!==$revision||
                    !is_string($old['hash']??null)||!hash_equals($hash,$old['hash']))
                    throw new WikiToolException('delete_history_not_confirmed');
                error_log('mcpoauth: delete confirmed page='.$page.' archived_revision='.$revision);
                return;
            }
            // Native savePage normalizes line endings/UTF-8; appendPage prepends
            // the current getPage syntax (including any creation template).
            // Use raw text rather than call(), which decodes JSON-looking text.
            $base='';
            if($name==='core_appendPage') {
                $base=$this->rawPage($page);
                if($revision!==0&&!hash_equals($hash,md5(trim(cleanText($base)))))
                    throw new WikiToolException('revision_conflict');
                if($revision!==0) {
                    $check=$this->call('core_getPageInfo',['page'=>$page,'hash'=>true]);
                    if(!self::matchesPageInfo($check,$page,$hash)||$check['revision']!==$revision)
                        throw new WikiToolException('revision_conflict');
                }
            }
            $expected=cleanText($base.$args['text']);
            if(trim($expected)==='') throw new WikiToolException('write_page_denied');
            $expectedHash=md5(trim($expected)); // DokuWiki Page::calculateHash
            $args['summary']='MCP: '.substr($args['summary']??'documentation update',0,200);
            if($this->call($name,$args)!==1) throw new WikiToolException('write_not_confirmed');
            try {
                $after=$this->call('core_getPageInfo',['page'=>$page,'hash'=>true]);
                if(!self::matchesPageInfo($after,$page,$expectedHash)||
                    $this->rawPage($page,$after['revision'])!==$expected)
                    throw new WikiToolException('write_confirmation_failed');
                // A native save may release its own wiki lock. Re-check the
                // current revision after reading the pinned revision, including no-op.
                $current=$this->call('core_getPageInfo',['page'=>$page,'hash'=>true]);
                if(!self::matchesPageInfo($current,$page,$expectedHash)||$current['revision']!==$after['revision'])
                    throw new WikiToolException('write_confirmation_failed');
            } catch(\Throwable) {
                // A mutation may already have taken place: do not retry it.
                throw new WikiToolException('write_confirmation_failed');
            }
            // No text, credentials, or request body in audit logs.
            error_log('mcpoauth: write confirmed page='.$page.' revision='.(int)$after['revision']);
        } finally {
            if($locked) {
                try {$this->call('core_unlockPages',['pages'=>[$page]]);} catch(\Throwable) {error_log('mcpoauth: unlock check failed');}
            }
            flock($mutex,LOCK_UN); fclose($mutex);
        }
    }
}
