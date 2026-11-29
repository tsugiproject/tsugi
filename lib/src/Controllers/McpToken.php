<?php

namespace Tsugi\Controllers;

use Tsugi\Core\ReqScope;
use Tsugi\Lumos\Application;
use Tsugi\Mcp\Page;
use Tsugi\Util\U;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Course door for the same MCP token page as tool/mcp.
 *
 * /courses/{id}/mcp is the page for a Google login or a Plus launch in that
 * course. Manifest and file-based lessons share it: the token is the user
 * and the course, not the outline. /mcp-token sends a logged-in course
 * session there. The protocol endpoint stays /mcp.
 */
class McpToken extends Tool {

    const ROUTE = '/mcp';
    const SITE_ROUTE = '/mcp-token';

    public static function routes(Application $app, $prefix = self::ROUTE) {
        $app->router->get($prefix, 'McpToken@course');
        $app->router->get($prefix.'/', 'McpToken@course');
        $app->router->post($prefix, 'McpToken@course');
        $app->router->post($prefix.'/', 'McpToken@course');

        // A closure, so a Plus launch is not stopped for leaving the course.
        // This URL only forwards into /courses/{id}/mcp.
        $site = function (Request $request) {
            return self::fromSite();
        };
        $app->router->get(self::SITE_ROUTE, $site);
        $app->router->get(self::SITE_ROUTE.'/', $site);
        $app->router->post(self::SITE_ROUTE, $site);
        $app->router->post(self::SITE_ROUTE.'/', $site);
    }

    /**
     * @return RedirectResponse|null
     */
    public function course(Request $request) {
        $location = Page::handle(self::courseReturnUrl());
        if ( is_string($location) ) {
            return new RedirectResponse($location);
        }
        return null;
    }

    /**
     * @return RedirectResponse|null
     */
    public static function fromSite() {
        global $CFG;
        $root = rtrim((string) ($CFG->wwwroot ?? ''), '/');
        $contextId = ReqScope::currentContextId();
        if ( $contextId < 1 ) {
            $contextId = ReqScope::currentContextIdLegacy();
        }
        if ( $contextId > 0 && $root !== '' ) {
            return new RedirectResponse(U::addSession($root.'/courses/'.$contextId.'/mcp'));
        }
        $location = Page::handle(U::addSession($root.self::SITE_ROUTE));
        if ( is_string($location) ) {
            return new RedirectResponse($location);
        }
        return null;
    }

    public static function courseReturnUrl() {
        global $CFG;
        $root = rtrim((string) ($CFG->wwwroot ?? ''), '/');
        $contextId = Courses::courseIdFromRequest();
        if ( $contextId < 1 ) {
            $contextId = ReqScope::currentContextId();
        }
        if ( $contextId < 1 || $root === '' ) {
            return U::addSession($root.self::SITE_ROUTE);
        }
        return U::addSession($root.'/courses/'.$contextId.'/mcp');
    }
}
