<?php

require_once "src/Controllers/Join.php";
require_once "src/Controllers/Tool.php";
require_once "src/Config/ConfigInfo.php";
require_once "src/Lumos/Application.php";
require_once "src/Lumos/Router.php";
require_once "src/Util/U.php";

use \Tsugi\Controllers\Join;
use \Tsugi\Lumos\Application;

if ( ! function_exists('__') ) {
    function __($message) {
        return $message;
    }
}

class JoinControllerTest extends \PHPUnit\Framework\TestCase
{
    private $originalCFG;
    private $mockApp;

    protected function setUp(): void
    {
        global $CFG;
        $this->originalCFG = $CFG;
        $CFG = new \Tsugi\Config\ConfigInfo(basename(__FILE__), 'http://localhost');
        $CFG->wwwroot = 'http://localhost/tsugi';
        $CFG->apphome = 'http://localhost/app';
        $CFG->dirroot = dirname(__DIR__, 3);

        if (!isset($CFG->loader)) {
            $autoloaderPath = __DIR__ . '/../../vendor/autoload.php';
            if (file_exists($autoloaderPath)) {
                $CFG->loader = require $autoloaderPath;
            } else {
                $CFG->loader = new \stdClass();
            }
        }

        $this->mockApp = new Application((object) array('output' => (object) array('buffer' => true)));
    }

    protected function tearDown(): void
    {
        global $CFG;
        $CFG = $this->originalCFG;
    }

    public function testRouteConstant()
    {
        $this->assertSame('/join', Join::ROUTE);
    }

    public function testRoutesRegister()
    {
        Join::routes($this->mockApp);
        $uris = array();
        foreach ( $this->mockApp->router->getRoutes() as $route ) {
            $uris[] = $route['uri'];
        }
        $this->assertContains('/join', $uris);
        $this->assertContains('/join/{token:[A-Fa-f0-9]{32}}', $uris);
    }

    public function testJoinHomeUrlUsesApphome()
    {
        $this->assertSame('http://localhost/app/join', Join::joinHomeUrl());
    }
}
