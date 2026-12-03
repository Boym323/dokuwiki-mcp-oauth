<?php
declare(strict_types=1);
namespace DokuWikiMcpOAuth;

/**
 * Narrow exception for reviewed structural parser instructions.
 *
 * WRAP 2026-06-02, upstream selfthinker/dokuwiki_plugin_wrap
 * fa67e7a80de989acd188fa6e714eba9b92d74a2b.
 * Pin actual source bytes, not version metadata or a wildcard plugin prefix.
 * XHTML handlers emit div/span attributes and section-edit markers; child
 * wiki syntax is emitted as separate parser calls and must still be scanned.
 * This is a page-source reference check, not an audit of template/custom CSS,
 * JavaScript, external consumers or rendered ODT style assets.
 */
final class ReferenceSyntax {
    private const WRAP_FILES=[
        'action.php'=>[6296,'4c095317b0397e7010569574d6f86d2e8615468d80da28d6259b3f0a79b424d4'],
        'conf/default.php'=>[422,'85d6b79c66c0e2d6d21d32a922112d191a31329a88df96f2fb143a8792126e0c'],
        'conf/metadata.php'=>[469,'4b911c7b88e53287752bfe37ed591b8316ab9dce0fc678e016e0344860f505a4'],
        'helper.php'=>[34113,'06b2fe5dc520c942f37254f35f6c087378905e1a3c0b41569d39df4cef7a823f'],
        'plugin.info.txt'=>[434,'a7e759786b16d7b94d3870121df2dbfe249f62b3333b88ed0f546ef3c20538fc'],
        'syntax/closesection.php'=>[877,'7af42384f167f110446b2f4a93d3dad73e3710a9c47c81bce6b5f90c819b9edd'],
        'syntax/div.php'=>[5395,'9cbce997a45739c4a57fd94309183cc6815d5e587ba3bfe2253995f13fea734e'],
        'syntax/divblock.php'=>[465,'4f0dbd142a3372789926bf211052bbb1e0b5059619218d0213f79c4a82465925'],
        'syntax/divwrap.php'=>[457,'78d94ebe06131ff4718f333819a5a9cd372fd66c3420fd51e3459f516b939e47'],
        'syntax/span.php'=>[3337,'688ed4172f053959060dfbf0a38e175e7917d2640369872121515b0105cedaa6'],
        'syntax/spaninline.php'=>[474,'605726c15188d17eba02cc0c589eac1844e48c04c47fc2856e454fdc62eff1a5'],
        'syntax/spanwrap.php'=>[461,'171c6f9d9ab2a744a18850406144c02b5f0b49163e566c0da9c9c1dde98b6ddc'],
    ];
    private const WRAP_TAGS=[
        'wrap_div'=>'div','wrap_divblock'=>'block','wrap_divwrap'=>'WRAP',
        'wrap_span'=>'span','wrap_spaninline'=>'inline','wrap_spanwrap'=>'wrap',
    ];

    /** Only called inside a native reference scan; cache is local to that scan. */
    private static function verifiedWrap(): bool {
        $base=realpath(DOKU_PLUGIN);
        if($base===false) return false;
        $root=$base.'/wrap';
        if(is_link($root)||realpath($root)!==$root||!is_dir($root)) return false;
        foreach(['syntax','conf'] as $dir) {
            $p=$root.'/'.$dir;
            if(is_link($p)||realpath($p)!==$p||!is_dir($p)) return false;
        }
        foreach(self::WRAP_FILES as $name=>[$size,$expected]) {
            $file=$root.'/'.$name;
            clearstatcache(true,$file);
            if(is_link($file)||realpath($file)!==$file||!is_file($file)||@filesize($file)!==$size) return false;
            $actual=@hash_file('sha256',$file);
            if(!is_string($actual)||!hash_equals($expected,$actual)) return false;
        }
        return true;
    }

    /** Recognize exactly the upstream Handler::addPluginCall shape. */
    public static function isReviewedWrapCall(mixed $args,?bool &$verified): bool {
        if(!is_array($args)||array_keys($args)!==[0,1,2,3]||
            !is_string($args[0])||!is_int($args[2])||!is_string($args[3])) return false;
        [$name,$data,$state,$match]=$args;
        if($name==='wrap_closesection') {
            if($state!==DOKU_LEXER_SPECIAL||$data!==[]||$match!=='') return false;
        } else {
            if(!isset(self::WRAP_TAGS[$name])||!is_array($data)||array_keys($data)!==[0,1]||
                $data[0]!==$state||!is_string($data[1])) return false;
            $tag=self::WRAP_TAGS[$name];
            if($state===DOKU_LEXER_EXIT) {
                if($match!=='</'.$tag.'>'||$data[1]!=='') return false;
            } elseif(in_array($state,[DOKU_LEXER_ENTER,DOKU_LEXER_SPECIAL],true)) {
                if(!preg_match('/^<'.preg_quote($tag,'/').'\\b/sD',$match)||
                    !str_ends_with($match,$state===DOKU_LEXER_SPECIAL?'/>':'>')) return false;
                // Same scalar attribute extraction as the pinned handler.
                if($data[1]!==strtolower(trim(substr($match,(int)strpos($match,' '),-1)," \\t\\n/"))) return false;
            } else return false;
        }
        // Never allow unknown/modified plugin code merely because a parser call
        // happens to look like a WRAP instruction.
        return $verified??=self::verifiedWrap();
    }
}
