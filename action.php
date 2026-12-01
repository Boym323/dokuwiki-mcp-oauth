<?php
declare(strict_types=1);
use dokuwiki\Extension\ActionPlugin;
use dokuwiki\Extension\EventHandler;
require_once __DIR__.'/src/MediaGuard.php';

/** Acquire shared lock during event system initialization, before request dispatch. */
final class action_plugin_mcpoauth extends ActionPlugin {
    public function register(EventHandler $controller) {
        \DokuWikiMcpOAuth\MediaGuard::beginNativeRequest();
    }
}
