<?php

namespace Tsugi\Controllers;

use Tsugi\Core\LTIX;
use Tsugi\Core\ReqScope;
use Tsugi\Lumos\Application;
use Tsugi\UI\Output;
use Tsugi\Util\Net;
use Tsugi\Util\U;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Site admin console, mounted by admin/route-controller.php.
 *
 * The passphrase session ($_SESSION['admin'] === 'yes') is the only
 * administrator. Each action passes a capability name. That session is
 * allowed every capability. A later tenant admin or organization admin
 * can be given a subset of those names and a scope on the same actions.
 *
 * Paths are relative to /admin because the front controller lives there.
 * Symfony's path info is /catalog for /admin/catalog.
 */
class Admin extends Tool {

    const ROUTE = '/admin';

    /** The database did not answer. */
    const IDENTITY_DOWN = 'down';

    /** The user table could not be read. Upgrade Database must still open. */
    const IDENTITY_UNAVAILABLE = 'unavailable';

    /** A user was loaded, or this request has no signed-in user. */
    const IDENTITY_READY = 'ready';

    /** @var string Capability for this action. The passphrase session allows all of them. */
    protected $capability = 'admin';

    public static function routes(Application $app) {
        self::map($app, self::class, 'index', self::paths(''));
        self::map($app, self::class, 'upgrade', self::paths('upgrade'));
        self::map($app, self::class, 'beacon', self::paths('beacon'));
        self::map($app, self::class, 'clear12345', self::paths('clear12345'));
        self::map($app, self::class, 'patchProfile', self::paths('patch_profile'));
        self::map($app, self::class, 'proxy', self::paths('proxy_small_json'));

        Admin\Check::routes($app);
        Admin\Guid::routes($app);
        Admin\Blob::routes($app);
        Admin\Activity::routes($app);
        Admin\Badges::routes($app);
        Admin\Catalog::routes($app);
        Admin\Context::routes($app);
        Admin\Trash::routes($app);
        Admin\Expire::routes($app);
        Admin\External::routes($app);
        Admin\Install::routes($app);
        Admin\Key::routes($app);
        Admin\Mail::routes($app);
        Admin\Org::routes($app);
        Admin\Permissions::routes($app);
        Admin\Profile::routes($app);
        Admin\Site::routes($app);
        Admin\Users::routes($app);
    }

    /**
     * @param class-string $class
     * @param array<int, string> $paths
     */
    public static function map(Application $app, $class, $method, array $paths) {
        $handler = '\\'.$class.'@'.$method;
        foreach ( $paths as $path ) {
            $app->router->get($path, $handler);
            $app->router->post($path, $handler);
        }
    }

    /**
     * Folder indexes accept the directory, a slash, and index.php.
     * Scripts accept the bare name, a slash, and .php.
     *
     * @return array<int, string>
     */
    public static function paths($urlPath, $folder = false) {
        if ( $urlPath === '' || $urlPath === '/' ) {
            return array('/', '/index', '/index.php');
        }
        $urlPath = '/'.trim((string) $urlPath, '/');
        if ( $folder ) {
            return array($urlPath, $urlPath.'/', $urlPath.'/index', $urlPath.'/index.php');
        }
        return array($urlPath, $urlPath.'/', $urlPath.'.php');
    }

    /**
     * @return RedirectResponse|Response|null Null when this request may continue.
     */
    protected function gate($capability, $denied = 'form') {
        global $CFG;

        $this->capability = (string) $capability;
        $identity = $this->provisionAdminIdentity();

        if ( $denied === 'forbid' ) {
            if ( ! \Tsugi\Services\Admin\AdminService::isAdmin() ) {
                Net::send403();
                echo 'Must be admin';
                exit;
            }
            return null;
        }

        if ( $CFG->adminpw === false ) {
            unset($_SESSION['admin']);
            die('Please set $CFG->adminpw to a plaintext or hashed string');
        }

        // Login, then the passphrase, then the session flag.
        // A failed user query is an old schema. Stay here so Upgrade Database can run.
        // A query that succeeds with no row is still logged out.
        if ( $identity === self::IDENTITY_READY && $CFG->google_client_id && ! ReqScope::isLoggedIn() ) {
            Login::setReturnUrl($this->here());
            return new RedirectResponse(U::addSession(Login::loginUrl()));
        }

        $early = $this->unlockPost();
        if ( $early ) {
            return $early;
        }

        if ( \Tsugi\Services\Admin\AdminService::isAdmin() ) {
            return null;
        }

        return $this->lockScreen();
    }

    /**
     * Load the signed-in user onto this request.
     *
     * Skipped when the database is down so the passphrase and the upgrade
     * page still open. The session email is kept for that case, on this
     * request only, when no user row was loaded.
     *
     * A failed user query is reported separately from a query that finds no
     * row. The failure is an old schema, and Upgrade Database still has to
     * open. A missing row is a logged-out request.
     *
     * @return string IDENTITY_DOWN, IDENTITY_UNAVAILABLE, or IDENTITY_READY.
     */
    protected function provisionAdminIdentity() {
        global $CFG, $PDOX;

        $ready = $this->databaseReady();
        $identity = $ready ? self::IDENTITY_READY : self::IDENTITY_DOWN;
        if ( $ready ) {
            $user_id = 0;
            if ( isset($_SESSION) && is_array($_SESSION) && array_key_exists('id', $_SESSION) ) {
                $user_id = (int) $_SESSION['id'];
            }
            if ( $user_id < 1 ) {
                $user_id = 0;
            }
            // provision() loads the user with rowDie(). The same select has to
            // succeed here first. A missing column on an old database would
            // otherwise stop Upgrade Database before it could add the column.
            if ( $user_id > 0 && is_object($PDOX) ) {
                $probe = $PDOX->queryReturnError(
                    "SELECT user_id, user_key, displayname, email, locale, image, guid AS user_guid
                     FROM {$CFG->dbprefix}lti_user
                     WHERE user_id = :UID AND (deleted IS NULL OR deleted = 0)",
                    array(':UID' => $user_id)
                );
                $loaded = is_object($probe) && ! empty($probe->success);
                if ( $loaded && method_exists($probe, 'closeCursor') ) {
                    $probe->closeCursor();
                }
                if ( ! $loaded ) {
                    $user_id = 0;
                    $identity = self::IDENTITY_UNAVAILABLE;
                }
            }
            try {
                ReqScope::provision($user_id, 0, null, ReqScope::ORIGIN_SITE);
            } catch ( \Throwable $ex ) {
                error_log('Admin ReqScope provision failed: '.$ex->getMessage());
                $identity = self::IDENTITY_UNAVAILABLE;
            }
        }
        $email = '';
        if ( isset($_SESSION) && is_array($_SESSION) && isset($_SESSION['email']) && is_string($_SESSION['email']) ) {
            $email = $_SESSION['email'];
        }
        \Tsugi\Services\Admin\AdminService::noteOperatorEmail($email);
        return $identity;
    }

    /**
     * @return RedirectResponse|null
     */
    protected function unlockPost() {
        global $CFG;

        if ( ! isset($_POST['passphrase']) ) {
            return null;
        }

        $here = $this->here();

        $operator = \Tsugi\Services\Admin\AdminService::loggedInEmail();
        $who = ReqScope::isLoggedIn()
            ? ' id='.ReqScope::loggedInUserId().' email='.$operator
            : ' developer mode';

        if ( ! \Tsugi\Services\Admin\AdminService::adminEmailAllowed() ) {
            unset($_SESSION['admin']);
            error_log('Admin unlock denied email='.$operator.
                ' IP='.$_SERVER['REMOTE_ADDR']);
            U::flashError('This account is not allowed to unlock admin');
            return new RedirectResponse(U::addSession($here));
        }

        if ( ! Tool::csrfOk() ) {
            U::flashError('Missing or invalid CSRF token');
            return new RedirectResponse(U::addSession($here));
        }

        if ( \Tsugi\Services\Admin\AdminService::adminUnlockBanned() ) {
            U::flashError('Too many failed admin unlock attempts. Try again in 5 minutes.');
            return new RedirectResponse(U::addSession($here));
        }

        unset($_SESSION['admin']);
        $apw = $CFG->adminpw;
        $phrase = $_POST['passphrase'];
        $hash = 'sha256:'.lti_sha256($phrase);
        if ( (strpos($apw, 'sha256:') === false && $phrase === $apw) ||
            (strpos($apw, 'sha256:') === 0 && $hash === $apw) ) {
            \Tsugi\Services\Admin\AdminService::adminUnlockClearFails();
            $_SESSION['admin'] = 'yes';
            session_regenerate_id(true);
            error_log('Admin login IP='.$_SERVER['REMOTE_ADDR'].$who);
        } else {
            $locked = \Tsugi\Services\Admin\AdminService::adminUnlockRecordFail();
            error_log('Admin bad pw IP='.$_SERVER['REMOTE_ADDR'].$who.
                ($locked ? ' locked=5m' : ''));
            if ( $locked ) {
                U::flashError('Too many failed admin unlock attempts. Try again in 5 minutes.');
            }
        }

        return new RedirectResponse(U::addSession($here));
    }

    /**
     * @return RedirectResponse|Response
     */
    protected function lockScreen() {
        global $CFG, $OUTPUT;

        $OUTPUT->buffer = true;
        $html = $OUTPUT->header();
        $html .= $OUTPUT->bodyStart();
        $html .= $OUTPUT->topNav();
        $html .= $OUTPUT->flashMessages();
        if ( ! \Tsugi\Services\Admin\AdminService::adminEmailAllowed() ) {
            $html .= '<p>This account is not allowed to unlock admin.</p>'."\n";
            $html .= $OUTPUT->footer();
            $OUTPUT->buffer = false;
            return new Response($html);
        }
        if ( \Tsugi\Services\Admin\AdminService::adminUnlockBanned() ) {
            $html .= '<p>Too many failed admin unlock attempts. Try again in 5 minutes.</p>'."\n";
            $html .= $OUTPUT->footer();
            $OUTPUT->buffer = false;
            return new Response($html);
        }
        $action = htmlspecialchars((string) $CFG->wwwroot).'/admin/';
        $html .= '<form method="post" action="'.$action.'">'."\n";
        $html .= Tool::csrfField();
        $html .= '<label for="passphrase">Admin Unlock:<br/>'."\n";
        $html .= '<input type="password" autocomplete="off" name="passphrase" size="80">'."\n";
        $html .= '</label>'."\n";
        $html .= '<input type="submit">'."\n";
        $html .= '</form>'."\n";
        $html .= $OUTPUT->footer();
        $OUTPUT->buffer = false;
        return new Response($html);
    }

    protected function databaseReady() {
        global $CFG, $PDOX;
        if ( ! defined('PDO_WILL_CATCH') ) define('PDO_WILL_CATCH', true);
        try {
            $PDOX = LTIX::getConnection();
            $stmt = $PDOX->queryReturnError("SELECT key_id FROM {$CFG->dbprefix}lti_key LIMIT 1");
            return $stmt->success;
        } catch (\PDOException $ex) {
            return false;
        }
    }

    /**
     * Absolute URL of this admin request, without a query string.
     */
    protected function here() {
        return LTIX::curPageUrlNoQuery();
    }

    /**
     * Run a page that used to be a script under admin/.
     * The include writes the response. Exit so the application does not send a second one.
     */
    protected function view($template, array $data = array()) {
        global $CFG, $OUTPUT, $PDOX, $LAUNCH, $USER, $CONTEXT, $LINK;
        extract($data, EXTR_SKIP);
        $path = __DIR__.'/templates/Admin/'.$template;
        if ( ! is_file($path) ) {
            throw new \RuntimeException('Missing admin template '.$template);
        }
        include $path;
        exit;
    }

    /**
     * Warning for the admin console command list when any qa_ setting is turned on.
     *
     * The unlock form does not call this.
     */
    public static function qaNotice() {
        global $CFG;
        if ( ! is_object($CFG) || ! method_exists($CFG, 'enabledQaSettings') ) {
            return '';
        }
        $names = $CFG->enabledQaSettings();
        if ( count($names) < 1 ) {
            return '';
        }
        $shown = array();
        foreach ( $names as $name ) {
            $shown[] = htmlspecialchars($name, ENT_QUOTES, 'UTF-8');
        }
        return '<div class="alert alert-warning" style="margin: 10px;">'."\n"
            .'<p>QA settings enabled, these settings are not suitable for production systems: '
            .implode(', ', $shown).".</p>\n"
            ."</div>\n";
    }

    public function index() {
        if ( $r = $this->gate('admin.console') ) return $r;
        $this->view('console/index.php');
    }

    public function upgrade() {
        global $CFG;
        if ( $r = $this->gate('upgrade.run') ) return $r;
        require_once $CFG->dirroot.'/admin/upgrade.php';
        tsugi_admin_upgrade_run();
        exit;
    }

    /**
     * Preview and send one beacon. Does not migrate.
     */
    public function beacon() {
        if ( $r = $this->gate('beacon.send') ) return $r;
        require_once __DIR__.'/../../../admin/upgrade.php';

        $entered = '';
        $error = '';
        $sent = null;
        if ( (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') ) {
            $entered = isset($_POST['comment']) && is_string($_POST['comment']) ? $_POST['comment'] : '';
            if ( ! Tool::csrfOk() ) {
                $error = 'Missing or invalid CSRF token';
            } else {
                $sent = tsugi_admin_upgrade_beacon_send(tsugi_admin_upgrade_manual_comment($entered));
            }
        }

        $preview = is_array($sent) ? $sent['payload'] : tsugi_admin_upgrade_report_payload(
            0,
            '',
            tsugi_admin_upgrade_mysql_version(),
            tsugi_admin_upgrade_manual_comment('')
        );
        $json = json_encode($preview, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        $this->view('console/beacon.php', array(
            'beaconUrl' => is_array($sent) ? $sent['url'] : tsugi_admin_upgrade_report_url(),
            'beaconJson' => is_string($json) ? $json : '',
            'beaconSent' => $sent,
            'beaconComment' => $entered,
            'beaconDefaultComment' => tsugi_admin_upgrade_manual_comment(''),
            'beaconError' => $error,
            'beaconSkip' => tsugi_admin_upgrade_report_skip_reason(),
        ));
    }

    public function clear12345() {
        if ( $r = $this->gate('admin.clear12345') ) return $r;
        $this->view('console/clear12345.php');
    }

    public function patchProfile() {
        if ( $r = $this->gate('admin.patch_profile') ) return $r;
        $this->view('console/patch_profile.php');
    }

    public function proxy() {
        if ( $r = $this->gate('admin.proxy', 'forbid') ) return $r;
        $this->view('console/proxy_small_json.php');
    }
}
