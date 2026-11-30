<?php

use Tsugi\Core\ReqScope;
use Tsugi\Core\User;
use Tsugi\Services\Admin\AdminService;

class AdminServiceIdentityTest extends \PHPUnit\Framework\TestCase
{
    private $originalCFG;
    private $sessionBefore;

    protected function setUp(): void
    {
        global $CFG;
        $this->originalCFG = $CFG;
        $this->sessionBefore = isset($_SESSION) && is_array($_SESSION) ? $_SESSION : array();
        $_SESSION = array();
        $CFG = new \Tsugi\Config\ConfigInfo(basename(__FILE__), 'http://localhost');
        $CFG->wwwroot = 'http://localhost';
        $CFG->adminemails = false;
        ReqScope::reset();
    }

    protected function tearDown(): void
    {
        global $CFG;
        $CFG = $this->originalCFG;
        $_SESSION = $this->sessionBefore;
        ReqScope::reset();
    }

    public function testEmailComesFromTheLoadedUser() {
        global $CFG;

        $_SESSION['email'] = 'other@example.edu';
        ReqScope::provision(0, 0, null, ReqScope::ORIGIN_SITE);
        $user = new User();
        $user->id = 7;
        $user->email = 'Ada@Example.edu';
        ReqScope::current()->user = $user;
        AdminService::noteOperatorEmail('other@example.edu');

        $this->assertTrue(ReqScope::isLoggedIn());
        $this->assertSame(7, ReqScope::loggedInUserId());
        $this->assertSame('Ada@Example.edu', AdminService::loggedInEmail());

        $CFG->adminemails = array('ada@example.edu');
        $this->assertTrue(AdminService::adminEmailAllowed());
        $CFG->adminemails = 'other@example.edu';
        $this->assertFalse(AdminService::adminEmailAllowed());
    }

    public function testANotedEmailIsUsedWhenNoUserWasLoaded() {
        global $CFG;

        $_SESSION['email'] = 'ada@example.edu';
        $this->assertSame('', AdminService::loggedInEmail());
        $this->assertFalse(ReqScope::isLoggedIn());

        AdminService::noteOperatorEmail('  Ada@Example.edu ');
        $this->assertSame('Ada@Example.edu', AdminService::loggedInEmail());
        $CFG->adminemails = array('ada@example.edu');
        $this->assertTrue(AdminService::adminEmailAllowed());
    }

    public function testAnEmptyAllowlistAcceptsAnyOperator() {
        global $CFG;

        $CFG->adminemails = false;
        $this->assertTrue(AdminService::adminEmailAllowed());
        $CFG->adminemails = '';
        $this->assertTrue(AdminService::adminEmailAllowed());
        $CFG->adminemails = array();
        $this->assertTrue(AdminService::adminEmailAllowed());
    }
}
