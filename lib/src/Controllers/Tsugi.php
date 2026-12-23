<?php

namespace Tsugi\Controllers;

class Tsugi extends \Tsugi\Lumos\Application {

    public function __construct($launch, $baseDir = null)
    {
        // If no baseDir provided, use the directory where this class is located
        if ( $baseDir === null ) {
            $baseDir = __DIR__;
        }
        parent::__construct($launch, $baseDir);
        $this['tsugi']->output->buffer = false;

        // Same initialization as the route list below. The service list
        // lives in Permission; a duplicate code aborts startup.
        \Tsugi\Services\Permission::assemble();

        // Register ServiceWorker route first (at root level, not in group)
        \Tsugi\Controllers\ServiceWorkerController::routes($this);

        // Register all controllers in a single group since they're all in the same namespace
        global $CFG;
        $this->router->group([
            'namespace' => 'Tsugi\Controllers',
        ], function () use ($CFG) {
            // Register StaticFiles routes first to ensure they're matched before other routes
            \Tsugi\Controllers\StaticFiles::routes($this);
            \Tsugi\Controllers\Analytics::routes($this);
            \Tsugi\Controllers\Announcements::routes($this);
            \Tsugi\Controllers\Assignments::routes($this);
            \Tsugi\Controllers\Badges::routes($this);
            \Tsugi\Controllers\Calendar::routes($this);
            \Tsugi\Controllers\Catalog::routes($this);
            \Tsugi\Controllers\Courses::routes($this);
            \Tsugi\Controllers\Discussions::routes($this);
            \Tsugi\Controllers\Files::routes($this);
            \Tsugi\Controllers\Grades::routes($this);
            \Tsugi\Controllers\Home::routes($this);
            \Tsugi\Controllers\Lessons::routes($this);
            \Tsugi\Controllers\Content::routes($this);
            \Tsugi\Controllers\Outline::routes($this);
            \Tsugi\Controllers\Settings::routes($this);
            \Tsugi\Controllers\Instructor::routes($this);
            \Tsugi\Controllers\Student::routes($this);
            \Tsugi\Controllers\LaunchController::routes($this);
            \Tsugi\Controllers\Login::routes($this);
            \Tsugi\Controllers\Join::routes($this);
            \Tsugi\Controllers\GoogleClassroom::routes($this);
            \Tsugi\Controllers\Logout::routes($this);
            \Tsugi\Controllers\Map::routes($this);
            \Tsugi\Controllers\McpToken::routes($this);
            \Tsugi\Controllers\Pages::routes($this);
            \Tsugi\Controllers\Profile::routes($this);
            \Tsugi\Controllers\Roster::routes($this);
            \Tsugi\Controllers\Quiz1::routes($this);
            if ( is_array($CFG->getExtension('stripe')) ) {
                \Tsugi\Controllers\Stripe::routes($this);
            }
            if ( \Tsugi\Services\Mail\MailService::isSesConfigured() ) {
                \Tsugi\Controllers\Ses::routes($this);
            }
            \Tsugi\Controllers\Topics::routes($this);
            \Tsugi\Controllers\Notifications::routes($this);
            \Tsugi\Controllers\ReqScopeDebug::routes($this);
        });
    }

    /**
     * A Plus launch on a site URL stops before the tool action runs.
     *
     * @param object $instance
     * @param string $method
     * @return void
     */
    protected function beforeControllerAction($instance, $method) {
        if ( $instance instanceof Tool ) {
            Tool::exitPlusLeftCourse();
        }
    }
}
