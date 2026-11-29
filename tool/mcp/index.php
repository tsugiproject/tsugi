<?php

require_once __DIR__ . '/../config.php';

use Tsugi\Core\LTIX;
use Tsugi\Mcp\Page;

LTIX::requireData();

$returnUrl = addSession($CFG->wwwroot . '/tool/mcp/index.php');
$location = Page::handle($returnUrl);
if ( is_string($location) ) {
    header('Location: ' . $location);
}
