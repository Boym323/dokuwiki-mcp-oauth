<?php
declare(strict_types=1);
// Public positive-control endpoint. Returns only a matching non-secret random
// setup probe, never configuration or key material.
if(!defined('DOKU_INC')) define('DOKU_INC',__DIR__.'/../../../');
define('NOSESSION',true);
require_once DOKU_INC.'inc/init.php';
require_once __DIR__.'/src/UpdateLock.php';
\DokuWikiMcpOAuth\UpdateLock::endpoint();
require_once __DIR__.'/src/Storage.php';
header('Cache-Control: no-store');
header('Content-Type: text/plain; charset=UTF-8');
header('X-Content-Type-Options: nosniff');
try {
    $id=$_GET['check']??null;
    if($_SERVER['REQUEST_METHOD']!=='GET'||!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id)) throw new RuntimeException();
    $file=\DokuWikiMcpOAuth\Storage::directory().'/probe-'.$id.'.txt';
    if(is_link($file)||!is_file($file)||filesize($file)>128||file_get_contents($file)!=='mcpoauth-probe-'.$id) throw new RuntimeException();
    echo 'mcpoauth-probe-'.$id;
} catch(Throwable) {http_response_code(404);}
