<?php

declare(strict_types=1);

// Binary responses must not include incidental bootstrap/config output.
$binaryLibraryResponse = preg_match('~^/main/(?:libraryfile/[a-f0-9]{32}/?|cadfile/[a-f0-9]{32}/(?:html|svg|dxf|json|report|program)/?)(?:\?|$)~', $_SERVER['REQUEST_URI'] ?? '') === 1;
if ($binaryLibraryResponse) {
    @ini_set('zlib.output_compression', '0');
    ob_start();
}
require_once dirname(__DIR__) . '/core/bootstrap.php';
require_once MARA_CONFIG . '/config.php';
require_once MARA_CONFIG . '/init.php';

use mara\core\Router;

Router::run();

?>