<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

final class MimeConfigException extends \RuntimeException {}

/** Explicit administrator-only changes to the standard local DokuWiki MIME file.
 * No arbitrary paths, extensions, MIME strings or changes to protected cascades.
 * Uses a private backup and atomic same-directory replacement. */
final class MimeConfig {
    private const MAX=1048576;
    private static function fail(string $key): never {throw new MimeConfigException($key);}
    public static function mappings(): array {
        $map=['png'=>'image/png','jpg'=>'image/jpeg','jpeg'=>'image/jpeg','gif'=>'image/gif',
              'webp'=>'image/webp','pdf'=>'application/pdf','zip'=>'!application/zip'];
        $raw=@file_get_contents(dirname(__DIR__).'/docs/mime.technical.conf',false,null,0,self::MAX+1);
        if(!is_string($raw)||strlen($raw)>self::MAX) self::fail('mime_catalog_error');
        foreach(preg_split('/\R/',$raw) as $line) {
            $line=trim($line);
            if($line===''||str_starts_with($line,'#')) continue;
            if(!preg_match('~^([a-z0-9]+)\s+(!?[a-z0-9.+-]+/[a-z0-9.+-]+)$~D',$line,$m)||isset($map[$m[1]]))
                self::fail('mime_catalog_error');
            $map[$m[1]]=$m[2];
        }
        $exts=MediaFormats::extensions();
        if(count($map)!==count($exts)||array_diff($exts,array_keys($map))) self::fail('mime_catalog_error');
        foreach($map as $ext=>$mime) if(!self::allowed($ext,$mime)) self::fail('mime_catalog_error');
        ksort($map,SORT_STRING);
        return $map;
    }
    private static function allowed(string $ext,mixed $value): bool {
        if(!is_string($value)||$value==='') return false;
        $download=str_starts_with($value,'!');
        return MediaFormats::nativeMimeAllowed($ext,$download?substr($value,1):$value,$download);
    }
    private static function path(): string {return DOKU_CONF.'mime.local.conf';}
    private static function cascade(): void {
        // Farms, custom/protected MIME cascades and symlinked configuration
        // require manual administration. Do not silently override their policy.
        if(getConfigFiles('mime')!==[DOKU_CONF.'mime.conf',self::path()])
            self::fail('mime_custom_cascade');
        $dir=rtrim(DOKU_CONF,'/');
        if(!is_dir($dir)||is_link($dir)||!is_readable($dir)) self::fail('mime_unsafe_file');
    }
    private static function snapshot(string $path,bool $optional,bool $readOnly=false): array {
        clearstatcache(true,$path);
        $stat=@lstat($path);
        if($stat===false) {
            if(!$optional||file_exists($path)||is_link($path)) self::fail('mime_unsafe_file');
            return ['exists'=>false,'bytes'=>'','mode'=>0600,'uid'=>null,'gid'=>null,'dev'=>null,'ino'=>null];
        }
        // DSM ACL mode bits may depend on the caller (root sees 0770,
        // PHP sees 0777). A catalogue-only manual preview does not authorize
        // mutation. Keep the write policy strictly unchanged.
        if(($stat['mode']&0170000)!==0100000||$stat['nlink']!==1||$stat['size']>self::MAX||($stat['mode']&($readOnly?07000:07022))!==0)
            self::fail('mime_unsafe_file');
        $f=@fopen($path,'rb');
        if(!$f) self::fail('mime_unsafe_file');
        try {
            $open=fstat($f);
            $bytes=stream_get_contents($f,self::MAX+1);
            $after=fstat($f);
            clearstatcache(true,$path);
            $current=@lstat($path);
            foreach([$open,$after,$current] as $s)
                if(!is_array($s)||$s['dev']!==$stat['dev']||$s['ino']!==$stat['ino']||
                    $s['size']!==$stat['size']||$s['mtime']!==$stat['mtime']||$s['ctime']!==$stat['ctime']||
                    $s['nlink']!==1||$s['mode']!==$stat['mode']||$s['uid']!==$stat['uid']||$s['gid']!==$stat['gid']||
                    ($s['mode']&0170000)!==0100000) self::fail('mime_changed');
            if(!is_string($bytes)||strlen($bytes)!==$stat['size']||strlen($bytes)>self::MAX||
                preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]|\r(?!\n)/',$bytes)!==0)
                self::fail('mime_unsafe_file');
            return ['exists'=>true,'bytes'=>$bytes,'mode'=>$stat['mode']&0777,'uid'=>$stat['uid'],'gid'=>$stat['gid'],
                'dev'=>$stat['dev'],'ino'=>$stat['ino']];
        } finally {fclose($f);}
    }
    /** Read-only admin diagnostics. No permission changes, shell commands or ACL guesses. */
    public static function diagnostics(): array {
        $rows=[];
        foreach(['mime.conf'=>false,'mime.local.conf'=>true] as $name=>$optional) {
            $path=DOKU_CONF.$name;
            clearstatcache(true,$path);$stat=@lstat($path);
            $row=['name'=>$name,'mode'=>null,'uid'=>null,'gid'=>null,'links'=>null,'size'=>null,'reason'=>'mime_diag_ok'];
            if(!is_array($stat)) {
                $row['reason']=$optional&&!file_exists($path)&&!is_link($path)?'mime_diag_new':'mime_diag_absent';
            } else {
                $row['mode']=sprintf('%04o',$stat['mode']&07777);
                foreach(['uid','gid','size'] as $key) $row[$key]=$stat[$key];
                $row['links']=$stat['nlink'];
                $row['reason']=match(true) {
                    ($stat['mode']&0170000)!==0100000=>'mime_diag_type',
                    $stat['nlink']!==1=>'mime_diag_links',
                    $stat['size']>self::MAX=>'mime_diag_size',
                    ($stat['mode']&07000)!==0=>'mime_diag_special',
                    ($stat['mode']&0002)!==0=>'mime_diag_world',
                    ($stat['mode']&0020)!==0=>'mime_diag_group',
                    !is_readable($path)=>'mime_diag_read',
                    default=>'mime_diag_ok'
                };
                if($row['reason']==='mime_diag_ok') {
                    try {self::snapshot($path,$optional);}
                    catch(\Throwable) {$row['reason']='mime_diag_content';}
                }
            }
            $rows[]=$row;
        }
        try {self::cascade();$cascade=true;}catch(\Throwable) {$cascade=false;}
        return ['files'=>$rows,'standard_cascade'=>$cascade,'directory_writable'=>is_writable(DOKU_CONF),
            'automatic'=>$cascade&&is_writable(DOKU_CONF)&&!array_filter($rows,fn($r)=>!in_array($r['reason'],['mime_diag_ok','mime_diag_new'],true))];
    }
    /** For DSM and other ACL hosts: produce only fixed catalog mappings, not
     * an automatic write or privileged command. Existing effective mappings
     * are read through the native parser; administrator applies offline. */
    public static function manualPlan(array $selected,bool $all=false): array {
        self::cascade();
        $base=self::snapshot(DOKU_CONF.'mime.conf',false,true);
        $local=self::snapshot(self::path(),true,true);
        $effective=self::effective($base,$local);
        $rows=[];
        foreach(self::mappings() as $ext=>$mime) {
            $old=$effective[$ext]??'';
            $rows[$ext]=['current'=>$old,'proposed'=>$mime,'ready'=>self::allowed($ext,$old)];
        }
        $missing=array_keys(array_filter($rows,fn($row)=>!$row['ready']));
        if($all) $selected=$missing;
        if(!$selected||count($selected)>count($rows)||!array_is_list($selected)) self::fail('mime_select');
        foreach($selected as $ext) if(!is_string($ext)||!in_array($ext,$missing,true)) self::fail('mime_select');
        $selected=array_values(array_unique($selected));sort($selected,SORT_STRING);
        $changes=[];$lines=[];
        foreach($selected as $ext) {
            $changes[$ext]=$rows[$ext];
            $lines[]=$ext.' '.$rows[$ext]['proposed'];
        }
        // Compare a second bounded snapshot to catch changes across the
        // two-file read. These hashes are informational, never write grants.
        if(self::snapshot(DOKU_CONF.'mime.conf',false,true)!==$base||
           self::snapshot(self::path(),true,true)!==$local) self::fail('mime_changed');
        return ['changes'=>$changes,'lines'=>implode("\n",$lines)."\n",
            'base_sha256'=>hash('sha256',$base['bytes']),
            'local_sha256'=>$local['exists']?hash('sha256',$local['bytes']):null];
    }
    private static function parsed(string $bytes): array {
        $lines=preg_split('/(?<=\n)/',$bytes,-1,PREG_SPLIT_NO_EMPTY);
        return linesToHash($lines?:[]);
    }
    private static function effective(array $base,array $local): array {
        $map=array_merge(self::parsed($base['bytes']),self::parsed($local['bytes']));
        ksort($map,SORT_STRING);return $map;
    }
    /** Fresh parser read, independent of getMimeTypes()'s per-request cache. */
    public static function report(): array {
        $current=retrieveConfig('mime','confToHash');
        $rows=[];
        foreach(self::mappings() as $ext=>$mime) {
            $old=$current[$ext]??'';
            $rows[$ext]=['current'=>is_string($old)?$old:'','proposed'=>$mime,'ready'=>self::allowed($ext,$old)];
        }
        return $rows;
    }
    private static function fingerprint(array $base,array $local,array $exts): string {
        return hash('sha256',json_encode([$base,$local,$exts],JSON_THROW_ON_ERROR));
    }
    public static function plan(array $selected,bool $all=false): array {
        self::cascade();
        $base=self::snapshot(DOKU_CONF.'mime.conf',false);
        $local=self::snapshot(self::path(),true);
        $map=self::mappings();
        $effective=self::effective($base,$local);
        $missing=[];
        foreach($map as $ext=>$mime) if(!self::allowed($ext,$effective[$ext]??null)) $missing[]=$ext;
        if($all) $selected=$missing;
        if(!$selected||count($selected)>count($map)||!array_is_list($selected)) self::fail('mime_select');
        foreach($selected as $ext) if(!is_string($ext)||!in_array($ext,$missing,true)) self::fail('mime_select');
        $selected=array_values(array_unique($selected));sort($selected,SORT_STRING);
        $changes=[];
        foreach($selected as $ext) $changes[$ext]=['current'=>$effective[$ext]??'','proposed'=>$map[$ext]];
        return ['base'=>$base,'local'=>$local,'effective'=>$effective,'selected'=>$selected,'changes'=>$changes,
            'fingerprint'=>self::fingerprint($base,$local,$selected)];
    }
    private static function replacement(array $plan): string {
        $bytes=$plan['local']['bytes'];
        $bom=str_starts_with($bytes,"\xef\xbb\xbf")?"\xef\xbb\xbf":'';
        $body=substr($bytes,strlen($bom));
        $eol=str_contains($body,"\r\n")?"\r\n":"\n";
        $lines=preg_split('/(?<=\n)/',$body,-1,PREG_SPLIT_NO_EMPTY)?:[];
        $result=$bom;
        foreach($lines as $line) {
            $keys=array_keys(linesToHash([$line]));
            if(count($keys)===1&&in_array($keys[0],$plan['selected'],true))
                $result.='# mcpoauth previous: '.$line;
            else $result.=$line;
        }
        if($result!==''&&$result!==$bom&&!str_ends_with($result,"\n")) $result.=$eol;
        $result.='# MCP OAuth: administrator-approved MIME mappings'.$eol;
        foreach($plan['changes'] as $ext=>$change) $result.=$ext.' '.$change['proposed'].$eol;
        if(strlen($result)>self::MAX) self::fail('mime_unsafe_file');
        // Validate with DokuWiki's parser before touching the destination.
        $expected=$plan['effective'];
        foreach($plan['changes'] as $ext=>$change) $expected[$ext]=$change['proposed'];
        ksort($expected,SORT_STRING);
        if(self::effective($plan['base'],['bytes'=>$result])!==$expected) self::fail('mime_verify_failed');
        return $result;
    }
    private static function temp(string $bytes,array $original): string {
        $path=DOKU_CONF.'.mcpoauth-mime-'.bin2hex(random_bytes(24)).'.tmp';
        $created=false;
        try {
            Storage::writeNew($path,$bytes);$created=true;
            $stat=@lstat($path);
            if(!$stat) self::fail('mime_write_failed');
            // Preserve original ownership and mode or fail closed. Never
            // chmod/chown the existing configuration inode.
            if($original['exists']) {
                if($stat['uid']!==$original['uid']&&!@chown($path,$original['uid'])) self::fail('mime_write_failed');
                if($stat['gid']!==$original['gid']&&!@chgrp($path,$original['gid'])) self::fail('mime_write_failed');
            }
            if(!@chmod($path,$original['mode'])) self::fail('mime_write_failed');
            $check=self::snapshot($path,false);
            if($check['bytes']!==$bytes||$check['mode']!==$original['mode']||
                ($original['exists']&&($check['uid']!==$original['uid']||$check['gid']!==$original['gid'])))
                self::fail('mime_write_failed');
            return $path;
        } catch(\Throwable $e) {if($created) @unlink($path);throw $e;}
    }
    /** Must be called under the exclusive plugin update lock, after admin CSRF and confirmation. */
    public static function apply(array $c,array $selected,string $fingerprint): array {
        if(!UpdateLock::exclusive()||UpdateLock::pending()) self::fail('mime_write_failed');
        $plan=self::plan($selected);
        if(!preg_match('/^[a-f0-9]{64}$/D',$fingerprint)||!hash_equals($plan['fingerprint'],$fingerprint))
            self::fail('mime_changed');
        $new=self::replacement($plan);
        $dir=$c['state_dir'];
        $name='mime-backup-'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(8)).'.json';
        // Protected OAuth storage has already been checked by config().
        // A missing file is recorded distinctly from an empty file.
        $backupBytes=json_encode([
            'format'=>1,'exists'=>$plan['local']['exists'],'mode'=>$plan['local']['mode'],
            'uid'=>$plan['local']['uid'],'gid'=>$plan['local']['gid'],
            'sha256'=>hash('sha256',$plan['local']['bytes']),
            'base64'=>base64_encode($plan['local']['bytes']),'replacement_sha256'=>hash('sha256',$new),
            'extensions'=>$plan['selected']
        ],JSON_THROW_ON_ERROR);
        Storage::writeNew($dir.'/'.$name,$backupBytes);
        $saved=@file_get_contents($dir.'/'.$name,false,null,0,strlen($backupBytes)+1);
        $backupStat=@lstat($dir.'/'.$name);
        if($saved!==$backupBytes||!is_array($backupStat)||($backupStat['mode']&0170777)!==0100600||$backupStat['nlink']!==1)
            self::fail('mime_write_failed');
        $tmp=null;$installed=false;
        try {
            $tmp=self::temp($new,$plan['local']);
            // Recheck the exact preview snapshot immediately before rename.
            $fresh=self::plan($selected);
            if(!hash_equals($plan['fingerprint'],$fresh['fingerprint'])) self::fail('mime_changed');
            if(!@rename($tmp,self::path())) self::fail('mime_write_failed');
            $tmp=null;$installed=true;
            $actual=self::snapshot(self::path(),false);
            $expected=$plan['effective'];
            foreach($plan['changes'] as $ext=>$change) $expected[$ext]=$change['proposed'];
            ksort($expected,SORT_STRING);
            $readback=retrieveConfig('mime','confToHash');ksort($readback,SORT_STRING);
            if($actual['bytes']!==$new||$readback!==$expected) self::fail('mime_verify_failed');
            return ['backup'=>$name,'count'=>count($selected),'extensions'=>$plan['selected']];
        } catch(\Throwable $e) {
            if($installed) {
                try {
                    // Do not overwrite another administrator's concurrent change.
                    if(self::snapshot(self::path(),false)['bytes']!==$new) self::fail('mime_recovery');
                    if($plan['local']['exists']) {
                        $restore=self::temp($plan['local']['bytes'],$plan['local']);
                        try {if(!@rename($restore,self::path())) self::fail('mime_recovery');}
                        finally {@unlink($restore);}
                    } elseif(!@unlink(self::path())) self::fail('mime_recovery');
                    $restored=self::snapshot(self::path(),true);
                    if($restored['exists']!==$plan['local']['exists']||$restored['bytes']!==$plan['local']['bytes'])
                        self::fail('mime_recovery');
                } catch(\Throwable $ignored) {self::fail('mime_recovery');}
            }
            throw $e;
        } finally {if($tmp!==null) @unlink($tmp);}
    }
}
