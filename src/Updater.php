<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

use RuntimeException;
use ZipArchive;
use dokuwiki\plugin\extension\Installer;

require_once __DIR__.'/UpdateLock.php';

final class UpdateException extends RuntimeException {}

/** Explicit, administrator-confirmed updates from our fixed public repository.
 * The SHA-256 file detects corrupt/mismatched assets; it is not an independent signature. */
final class Updater
{
    private const REPO='Boym323/dokuwiki-mcp-oauth';
    private const MAX_ZIP=16*1024*1024;
    private const MAX_EXPANDED=64*1024*1024;
    private const MAX_FILES=5000;
    private const ROOT_FILES=['VERSION','plugin.info.txt','README.md','README.en.md','composer.json','composer.lock',
        'config.example.php','oauth.php','mcp.php','admin.php','admin.svg','logo.svg','storage-check.php','action.php','remote.php'];
    private const ROOT_DIRS=['src','docs','lang','vendor'];

    public static function version(?string $root=null): string {
        $path=($root??dirname(__DIR__)).'/VERSION';
        $s=is_file($path)&&!is_link($path)?trim((string)file_get_contents($path)):'';
        if(!self::validVersion($s)) throw new UpdateException('update_version_invalid');
        return $s;
    }
    private static function validVersion(string $s): bool {
        return preg_match('/^(0|[1-9][0-9]{0,5})\.(0|[1-9][0-9]{0,5})\.(0|[1-9][0-9]{0,5})(?:-rc\.[1-9][0-9]{0,5})?$/D',$s)===1;
    }
    private static function assetUrl(string $version,string $name): string {
        return 'https://github.com/'.self::REPO.'/releases/download/v'.$version.'/'.$name;
    }

    /** Select the highest eligible release with both exact assets, including
     * explicitly labelled previews; never follow arbitrary asset URLs. */
    public static function select(array $releases,bool $explicitRc=false): ?array {
        $best=null;
        foreach($releases as $release) {
            if(!is_array($release)||($release['draft']??true)!==false) continue;
            $tag=$release['tag_name']??null;
            if(!is_string($tag)||!str_starts_with($tag,'v')||!self::validVersion(substr($tag,1))) continue;
            $v=substr($tag,1);
            // RCs are opt-in only, even when the API mislabels a release.
            if(str_contains($v,'-rc.')&&(!$explicitRc||($release['prerelease']??null)!==true)) continue;
            $name='mcpoauth-v'.$v.'.zip';
            $found=[];
            if(!is_array($release['assets']??null)) continue;
            foreach($release['assets'] as $a) {
                if(!is_array($a)||!in_array($a['name']??null,[$name,$name.'.sha256'],true)) continue;
                $n=$a['name'];
                if(isset($found[$n])||($a['browser_download_url']??null)!==self::assetUrl($v,$n)||
                   ($a['state']??null)!=='uploaded'||!is_int($a['size']??null)||$a['size']<1||
                   $a['size']>($n===$name?self::MAX_ZIP:4096)) { $found=[];break; }
                $found[$n]=$a;
            }
            if(!isset($found[$name],$found[$name.'.sha256'])) continue;
            if($best!==null&&version_compare($v,$best['version'],'<=')) continue;
            $digest=$found[$name]['digest']??null;
            if($digest!==null&&(!is_string($digest)||!preg_match('/^sha256:[a-f0-9]{64}$/D',$digest))) continue;
            $best=['version'=>$v,'preview'=>($release['prerelease']??true)!==false,'name'=>$name,
                'size'=>$found[$name]['size'],'digest'=>$digest,'notes'=>is_string($release['body']??null)?mb_substr($release['body'],0,3000):''];
        }
        return $best;
    }

    /** Fixed HTTPS hosts, bounded redirects/response sizes, no credentials. */
    private static function get(string $url,int $limit,bool $api=false,bool $allowMissing=false): ?string {
        for($i=0;$i<5;$i++) {
            $p=parse_url($url);
            $hosts=$api?['api.github.com']:['github.com','release-assets.githubusercontent.com','objects.githubusercontent.com','github-releases.githubusercontent.com'];
            if(!$p||($p['scheme']??'')!=='https'||!in_array($p['host']??null,$hosts,true)||
               isset($p['user'])||isset($p['pass'])||isset($p['port'])||isset($p['fragment'])) throw new UpdateException('update_network');
            $body='';$location=null;
            $ch=curl_init($url);
            curl_setopt_array($ch,[CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
                CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>30,
                CURLOPT_USERAGENT=>'DokuWiki-MCP-OAuth-updater',
                CURLOPT_HTTPHEADER=>$api?['Accept: application/vnd.github+json','X-GitHub-Api-Version: 2022-11-28','Cache-Control: no-cache','Pragma: no-cache']:[],
                CURLOPT_HEADERFUNCTION=>static function($ch,string $line) use (&$location):int {
                    if(stripos($line,'Location:')===0) $location=trim(substr($line,9));
                    return strlen($line);
                },
                CURLOPT_WRITEFUNCTION=>static function($ch,string $chunk) use (&$body,$limit):int {
                    if(strlen($body)+strlen($chunk)>$limit) return 0;
                    $body.=$chunk;return strlen($chunk);
                }]);
            $ok=curl_exec($ch);$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
            if($ok===false) throw new UpdateException('update_network');
            if($api) return self::apiBody($status,$body,$allowMissing);
            if($status===200) return $body;
            if(!$api&&in_array($status,[301,302,303,307,308],true)&&is_string($location)) {$url=$location;continue;}
            throw new UpdateException('update_network');
        }
        throw new UpdateException('update_network');
    }
    /** Only an explicit tag lookup may interpret HTTP 404 as no release. */
    private static function apiBody(int $status,string $body,bool $allowMissing): ?string {
        if($status===200) return $body;
        if($allowMissing&&$status===404) return null;
        if(in_array($status,[403,429],true)) throw new UpdateException('update_api_denied');
        if($status>=500&&$status<=599) throw new UpdateException('update_api_unavailable');
        throw new UpdateException('update_network');
    }
    /** Parse only GitHub JSON. Never use response-supplied URLs for API calls. */
    private static function decodeReleaseJson(string $raw): array {
        try {$value=json_decode($raw,true,64,JSON_THROW_ON_ERROR);}
        catch(\JsonException) {throw new UpdateException('update_api_response');}
        if(!is_array($value)) throw new UpdateException('update_api_response');
        return $value;
    }
    private static function byTag(string $version,callable $fetch): ?array {
        if(!self::validVersion($version)) throw new UpdateException('update_tag_invalid');
        $raw=$fetch('https://api.github.com/repos/'.self::REPO.'/releases/tags/v'.$version,true);
        if($raw===null) return null; // Only a genuine HTTP 404 from the exact tag endpoint.
        $release=self::decodeReleaseJson($raw);
        if(($release['tag_name']??null)!=='v'.$version) throw new UpdateException('update_release_invalid');
        $selected=self::select([$release],str_contains($version,'-rc.'));
        if($selected===null||$selected['version']!==$version) throw new UpdateException('update_release_invalid');
        $selected['source']='tag';
        return $selected;
    }
    /** The transport is internal, injected only by disposable tests. Automatic
     * discovery makes at most two API calls: list + next patch of the highest
     * installed/listed version. Never scan an unbounded tag range. */
    private static function discover(string $current,?string $requested,callable $fetch): ?array {
        if(!self::validVersion($current)) throw new UpdateException('update_version_invalid');
        if($requested!==null) {
            if(!self::validVersion($requested)) throw new UpdateException('update_tag_invalid');
            if(version_compare($requested,$current,'<=')) throw new UpdateException('update_changed');
            $exact=self::byTag($requested,$fetch);
            if($exact===null) throw new UpdateException('update_tag_missing');
            return $exact;
        }
        $raw=$fetch('https://api.github.com/repos/'.self::REPO.'/releases?per_page=30',false);
        if(!is_string($raw)) throw new UpdateException('update_api_response');
        $items=self::decodeReleaseJson($raw);
        if(!array_is_list($items)||!str_starts_with(ltrim($raw),'[')) throw new UpdateException('update_api_response');
        $best=self::select($items);
        if($best!==null) $best['source']='list';
        $base=$best!==null&&version_compare($best['version'],$current,'>')?$best['version']:$current;
        // A running RC may discover the final version by exact tag, not a
        // subsequent RC. Explicit RC checks still use the validated tag path.
        if(str_contains($base,'-rc.')) {
            $final=explode('-rc.',$base,2)[0];
            $next=self::byTag($final,$fetch);
            if($next!==null) {
                if($next['preview']) throw new UpdateException('update_release_invalid');
                return $next;
            }
            return $best;
        }
        [$major,$minor,$patch]=array_map('intval',explode('.',$base));
        if($patch<999999) {
            $next=self::byTag($major.'.'.$minor.'.'.($patch+1),$fetch);
            if($next!==null) return $next;
        }
        return $best;
    }
    public static function check(?string $requested=null): ?array {
        return self::discover(self::version(),$requested,static fn(string $url,bool $allowMissing):?string=>
            self::get($url,2*1024*1024,true,$allowMissing));
    }
    /** Bind confirmation to the selected release metadata, independent of
     * whether list or exact-tag discovery found it. Not a signature. */
    public static function fingerprint(array $release): string {
        return hash('sha256',json_encode([$release['version'],$release['name'],$release['size'],
            $release['digest'],$release['preview']],JSON_THROW_ON_ERROR));
    }
    private static function confirmSelection(array $release,string $fingerprint): void {
        if(!preg_match('/^[a-f0-9]{64}$/D',$fingerprint)||
            !hash_equals(self::fingerprint($release),$fingerprint)) throw new UpdateException('update_changed');
    }
    public static function checksum(string $text,string $name): string {
        if(!preg_match('/^([a-fA-F0-9]{64}) [ *]'.preg_quote($name,'/').'\r?\n?$/D',$text,$m)) throw new UpdateException('update_checksum');
        return strtolower($m[1]);
    }

    /** Reject extra extensions, path traversal, symlinks, duplicate names and
     * expansion bombs before the native installer touches the live plugin. */
    public static function inspect(string $archive,string $version,string $sha): array {
        if(!class_exists(ZipArchive::class)) throw new UpdateException('update_zip_missing');
        if(!self::validVersion($version)||!preg_match('/^[a-f0-9]{64}$/D',$sha)||
           !is_file($archive)||filesize($archive)>self::MAX_ZIP||
           !hash_equals($sha,(string)hash_file('sha256',$archive))) throw new UpdateException('update_checksum');
        $zip=new ZipArchive();
        if($zip->open($archive,ZipArchive::RDONLY|ZipArchive::CHECKCONS)!==true) throw new UpdateException('update_archive');
        try {
            if($zip->numFiles<1||$zip->numFiles>self::MAX_FILES) throw new UpdateException('update_archive');
            $seen=[];$manifest=[];$expanded=0;
            for($i=0;$i<$zip->numFiles;$i++) {
                $stat=$zip->statIndex($i);$name=$stat['name']??'';
                if(!is_string($name)||strlen($name)>512||!preg_match('~^mcpoauth/(?:[A-Za-z0-9_.@+ -]+/)*[A-Za-z0-9_.@+ -]*$~D',$name)) throw new UpdateException('update_archive');
                $relative=rtrim(substr($name,strlen('mcpoauth/')),'/');
                $dir=str_ends_with($name,'/');
                if($relative==='') {if(!$dir) throw new UpdateException('update_archive');continue;}
                $parts=explode('/',$relative);
                if(array_intersect($parts,['.','..','deleted.files','.git','manager.dat'])||
                   (count($parts)>1&&in_array(end($parts),['plugin.info.txt','template.info.txt'],true))||
                   !(in_array($parts[0],self::ROOT_DIRS,true)||(count($parts)===1&&!$dir&&in_array($parts[0],self::ROOT_FILES,true)))) throw new UpdateException('update_archive');
                $key=strtolower($relative);
                if(isset($seen[$key])) throw new UpdateException('update_archive');
                $seen[$key]=true;
                $ops=0;$attr=0;
                if(!$zip->getExternalAttributesIndex($i,$ops,$attr)) throw new UpdateException('update_archive');
                if($ops===ZipArchive::OPSYS_UNIX) {
                    $kind=($attr>>16)&0170000;
                    if(!in_array($kind,[0,$dir?0040000:0100000],true)) throw new UpdateException('update_archive');
                }
                if($dir) continue;
                $size=$stat['size']??-1;$expanded+=$size;
                if($size<0||$size>self::MAX_EXPANDED||$expanded>self::MAX_EXPANDED) throw new UpdateException('update_archive');
                $stream=$zip->getStream($name);
                if(!$stream) throw new UpdateException('update_archive');
                $h=hash_init('sha256');$count=hash_update_stream($h,$stream);fclose($stream);
                if($count!==$size) throw new UpdateException('update_archive');
                $manifest[$relative]=hash_final($h);
            }
            foreach(array_keys($manifest) as $file) {
                $parent=dirname($file);
                while($parent!=='.') {
                    if(isset($manifest[$parent])) throw new UpdateException('update_archive');
                    $parent=dirname($parent);
                }
            }
            foreach(['VERSION','plugin.info.txt','admin.php','mcp.php','oauth.php','src/Updater.php','src/UpdateLock.php','vendor/autoload.php','lang/cs/lang.php','lang/en/lang.php'] as $required) {
                if(!isset($manifest[$required])) throw new UpdateException('update_archive');
            }
            if(trim((string)$zip->getFromName('mcpoauth/VERSION'))!==$version||
               !preg_match('/^base[ \t]+mcpoauth[ \t]*\r?$/m',(string)$zip->getFromName('mcpoauth/plugin.info.txt'))) throw new UpdateException('update_archive');
            ksort($manifest);return $manifest;
        } finally {$zip->close();}
    }

    private static function tree(string $root): array {
        if(is_link($root)||!is_dir($root)) throw new UpdateException('update_backup');
        $files=[];$size=0;
        $it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::SELF_FIRST);
        foreach($it as $f) {
            $p=$f->getPathname();$rel=substr($p,strlen($root)+1);
            if($f->isLink()||str_starts_with($rel,'.git/')||$rel==='.git'||(!$f->isDir()&&!$f->isFile())) throw new UpdateException('update_backup');
            if($f->isDir()) continue;
            $size+=$f->getSize();
            if(count($files)>=self::MAX_FILES||$size>self::MAX_EXPANDED) throw new UpdateException('update_backup');
            $hash=hash_file('sha256',$p);
            if($hash===false) throw new UpdateException('update_backup');
            $files[$rel]=$hash;
        }
        ksort($files);return $files;
    }
    /** The native extension manager may write its root manager.dat metadata.
     * Every other regular file must be part of the verified package, including
     * files left behind from earlier releases. Never silently accept old code. */
    private static function verifyInstalled(array $expected,array $actual): void {
        unset($actual['manager.dat']);
        ksort($expected);ksort($actual);
        if($actual!==$expected) throw new UpdateException('update_install');
    }
    /** Native DokuWiki updates overlay files. A dependency upgrade may remove
     * files; prune only obsolete vendor files whose exact bytes were backed up
     * in this transaction. Never accept unknown files or change the manifest.
     * Called under the exclusive lock with the pending marker set. */
    private static function pruneObsoleteVendor(string $root,string $dir,array $p,array $expected): void {
        if(!UpdateLock::exclusive()||!UpdateLock::pending()) throw new UpdateException('update_busy');
        $backup=$dir.'/'.$p['backup'];
        if(is_link($backup)||is_link($backup.'/manifest.json')) throw new UpdateException('update_backup');
        $raw=file_get_contents($backup.'/manifest.json');
        if(!is_string($raw)||!hash_equals($p['manifest_hash'],hash('sha256',$raw))) throw new UpdateException('update_backup');
        $previous=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
        if(!is_array($previous)||self::tree($backup.'/code')!==$previous) throw new UpdateException('update_backup');
        $actual=self::tree($root);
        // Reject incomplete/modified new files and all unexpected new extras
        // before any removal. Root manager.dat is native installer metadata.
        foreach($expected as $rel=>$hash) {
            if(($actual[$rel]??null)!==$hash) throw new UpdateException('update_install');
        }
        $obsolete=[];
        foreach(array_diff_key($actual,$expected) as $rel=>$hash) {
            if($rel==='manager.dat') continue;
            if(!str_starts_with($rel,'vendor/')||($previous[$rel]??null)!==$hash)
                throw new UpdateException('update_install');
            $obsolete[$rel]=$hash;
        }
        foreach($obsolete as $rel=>$hash) {
            $file=$root.'/'.$rel;
            if(is_link($file)||!is_file($file)||!hash_equals($hash,(string)hash_file('sha256',$file))||!@unlink($file))
                throw new UpdateException('update_install');
        }
        clearstatcache(true);
    }
    private static function mkdir(string $path): void {
        if(is_link($path)||(!is_dir($path)&&!@mkdir($path,0700))||!is_dir($path)||!is_writable($path)) throw new UpdateException('update_backup');
    }
    private static function copyFiles(string $from,string $to,array $manifest): void {
        foreach($manifest as $rel=>$hash) {
            $src=$from.'/'.$rel;$dst=$to.'/'.$rel;
            if(is_link($src)||is_link($dst)) throw new UpdateException('update_backup');
            $dir=dirname($dst);
            if(!is_dir($dir)&&!@mkdir($dir,0700,true)) throw new UpdateException('update_backup');
            if(!@copy($src,$dst)||!hash_equals($hash,(string)hash_file('sha256',$dst))) throw new UpdateException('update_backup');
            if(function_exists('opcache_invalidate')&&str_ends_with($dst,'.php')) @opcache_invalidate($dst,true);
        }
    }
    private static function removeTree(string $root): void {
        if(is_link($root)||!is_dir($root)) return;
        $it=new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root,\FilesystemIterator::SKIP_DOTS),\RecursiveIteratorIterator::CHILD_FIRST);
        foreach($it as $f) {
            $p=$f->getPathname();
            if($f->isDir()&&!$f->isLink()) {if(!@rmdir($p)) throw new UpdateException('update_backup');}
            elseif(!@unlink($p)) throw new UpdateException('update_backup');
        }
        if(!@rmdir($root)) throw new UpdateException('update_backup');
    }
    private static function updateDir(array $cfg): string {
        $path=$cfg['state_dir'].'/updates';
        self::mkdir($path);
        if((fileperms($path)&0077)!==0) throw new UpdateException('update_backup');
        return $path;
    }
    private static function pointer(string $dir): ?array {
        $path=$dir.'/previous.json';
        if(is_link($path)) throw new UpdateException('update_backup');
        if(!is_file($path)) return null;
        $p=json_decode((string)file_get_contents($path),true,16,JSON_THROW_ON_ERROR);
        if(!is_array($p)||!is_string($p['backup']??null)||!preg_match('/^backup-[a-f0-9]{32}$/D',$p['backup'])||
           !is_string($p['version']??null)||!self::validVersion($p['version'])||
           !is_string($p['manifest_hash']??null)||!preg_match('/^[a-f0-9]{64}$/D',$p['manifest_hash'])) throw new UpdateException('update_backup');
        return $p;
    }
    public static function previous(array $cfg): ?string {
        $dir=$cfg['state_dir'].'/updates';
        if(is_link($dir)) throw new UpdateException('update_backup');
        return is_dir($dir)?(self::pointer($dir)['version']??null):null;
    }
    private static function backup(string $root,string $dir): array {
        $old=self::pointer($dir);
        $name='backup-'.bin2hex(random_bytes(16));$path=$dir.'/'.$name;
        self::mkdir($path);self::mkdir($path.'/code');
        $manifest=self::tree($root);
        self::copyFiles($root,$path.'/code',$manifest);
        if(self::tree($path.'/code')!==$manifest) throw new UpdateException('update_backup');
        $data=json_encode($manifest,JSON_THROW_ON_ERROR);
        Storage::writeNew($path.'/manifest.json',$data);
        $p=['backup'=>$name,'version'=>self::version($root),'manifest_hash'=>hash('sha256',$data)];
        $tmp=$dir.'/pointer-'.bin2hex(random_bytes(12)).'.tmp';
        Storage::writeNew($tmp,json_encode($p,JSON_THROW_ON_ERROR));
        if(!@rename($tmp,$dir.'/previous.json')) {@unlink($tmp);throw new UpdateException('update_backup');}
        return [$p,$old];
    }
    private static function restore(string $root,string $dir,array $p): void {
        $path=$dir.'/'.$p['backup'];
        if(is_link($path)||is_link($path.'/manifest.json')) throw new UpdateException('update_recovery');
        $raw=file_get_contents($path.'/manifest.json');
        if(!is_string($raw)||!hash_equals($p['manifest_hash'],hash('sha256',$raw))) throw new UpdateException('update_recovery');
        $manifest=json_decode($raw,true,64,JSON_THROW_ON_ERROR);
        if(!is_array($manifest)||self::tree($path.'/code')!==$manifest) throw new UpdateException('update_recovery');
        // Only the plugin's own code directory, never conf or data. Remove newly
        // introduced files, then restore exact contents from the verified backup.
        $current=self::tree($root);
        foreach(array_diff_key($current,$manifest) as $rel=>$hash) {
            if(!@unlink($root.'/'.$rel)) throw new UpdateException('update_recovery');
        }
        self::copyFiles($path.'/code',$root,$manifest);
        if(self::tree($root)!==$manifest||self::version($root)!==$p['version']) throw new UpdateException('update_recovery');
        Installer::purgeCache();
    }
    private static function root(): string {
        $root=rtrim(DOKU_PLUGIN,'/').'/mcpoauth';
        if(realpath($root)!==$root||realpath(dirname(__DIR__))!==$root||!is_writable($root)) throw new UpdateException('update_backup');
        return $root;
    }
    public static function install(array $cfg,string $selected,string $fingerprint): void {
        if(!UpdateLock::exclusive()||UpdateLock::pending()) throw new UpdateException('update_busy');
        if(!preg_match('/^[a-f0-9]{64}$/D',$fingerprint)) throw new UpdateException('update_changed');
        // Always re-read the exact selected tag, never the possibly stale list.
        // An explicitly selected higher version is allowed even if another
        // newer release exists. The existing ZIP/sidecar/digest checks follow.
        $latest=self::check($selected);
        if($latest===null||$latest['version']!==$selected) throw new UpdateException('update_changed');
        self::confirmSelection($latest,$fingerprint);
        if(!class_exists(ZipArchive::class)) throw new UpdateException('update_zip_missing');
        $name=$latest['name'];
        $sha=self::checksum(self::get(self::assetUrl($selected,$name.'.sha256'),4096),$name);
        if($latest['digest']!==null&&!hash_equals('sha256:'.$sha,$latest['digest'])) throw new UpdateException('update_checksum');
        $body=self::get(self::assetUrl($selected,$name),self::MAX_ZIP);
        if(strlen($body)!==$latest['size']||!hash_equals($sha,hash('sha256',$body))) throw new UpdateException('update_checksum');
        $dir=self::updateDir($cfg);
        $path=$dir.'/package-'.bin2hex(random_bytes(16)).'.zip';
        Storage::writeNew($path,$body);unset($body);
        try {self::applyPackage($cfg,$path,$selected,$sha);}
        finally {@unlink($path);}
    }

    /** Internal package transaction, called with the exclusive lock.
     * The optional installer callback is only for local fault-injection tests;
     * no request can supply an archive path, checksum or callback. */
    public static function applyPackage(array $cfg,string $archive,string $version,string $sha,?callable $install=null): void {
        if(!UpdateLock::exclusive()||UpdateLock::pending()) throw new UpdateException('update_busy');
        $root=self::root();
        if(version_compare($version,self::version($root),'<=')) throw new UpdateException('update_changed');
        $manifest=self::inspect($archive,$version,$sha);
        $dir=self::updateDir($cfg);
        [$p,$old]=self::backup($root,$dir);
        UpdateLock::begin();
        try {
            if($install!==null) $install($archive);
            else {
                $native=new Installer(true);
                $native->installFromArchive($archive,'mcpoauth');
                if(($native->getProcessed()['mcpoauth']??null)!==Installer::STATUS_UPDATED) throw new UpdateException('update_install');
            }
            self::pruneObsoleteVendor($root,$dir,$p,$manifest);
            self::verifyInstalled($manifest,self::tree($root));
            if(self::version($root)!==$version) throw new UpdateException('update_install');
            // Best effort only: the administrator must restart/drain all PHP pools.
            foreach($manifest as $file=>$hash) {
                if(function_exists('opcache_invalidate')&&str_ends_with($file,'.php'))
                    @opcache_invalidate($root.'/'.$file,true);
            }
            clearstatcache(true);
            UpdateLock::finish();
        } catch(\Throwable $error) {
            try {self::restore($root,$dir,$p);UpdateLock::finish();}
            catch(\Throwable) {throw new UpdateException('update_recovery');}
            throw new UpdateException('update_restored');
        }
        // Keep one previous version; cleanup failure never invalidates an update.
        if($old!==null&&$old['backup']!==$p['backup']) {
            try {self::removeTree($dir.'/'.$old['backup']);} catch(\Throwable) {}
        }
    }
    public static function rollback(array $cfg): void {
        if(!UpdateLock::exclusive()) throw new UpdateException('update_busy');
        $root=self::root();$dir=self::updateDir($cfg);$p=self::pointer($dir);
        if($p===null) throw new UpdateException('update_no_backup');
        if(!UpdateLock::pending()) UpdateLock::begin();
        try {self::restore($root,$dir,$p);UpdateLock::finish();}
        catch(\Throwable) {throw new UpdateException('update_recovery');}
    }
}
