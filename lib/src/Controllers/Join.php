<?php

namespace Tsugi\Controllers;

use Tsugi\Lumos\Application;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

use Tsugi\Core\LTIX;
use Tsugi\Core\ReqScope;
use Tsugi\Services\Catalog\CatalogRepository;
use Tsugi\Services\Courses\CoursesService;
use Tsugi\Services\Join\JoinRepository;
use Tsugi\Util\U;

/**
 * Login-protected course join. Students open /join or /join/{token},
 * enter the instructor PIN, and receive learner membership.
 */
class Join extends Tool {

    const ROUTE = '/join';

    public static function routes(Application $app, $prefix=self::ROUTE) {
        $app->router->get($prefix, 'Join@index');
        $app->router->get($prefix.'/', 'Join@index');
        $app->router->post($prefix, 'Join@index');
        $app->router->post($prefix.'/', 'Join@index');
        $app->router->get($prefix.'/{token:[A-Fa-f0-9]{32}}', 'Join@course');
        $app->router->get($prefix.'/{token:[A-Fa-f0-9]{32}}/', 'Join@course');
        $app->router->post($prefix.'/{token:[A-Fa-f0-9]{32}}', 'Join@course');
        $app->router->post($prefix.'/{token:[A-Fa-f0-9]{32}}/', 'Join@course');
    }

    /**
     * Naked /join: login, then paste the course join URL and PIN.
     */
    public function index(Request $request)
    {
        $gate = $this->requireJoinLogin(self::joinHomeUrl());
        if ( $gate ) {
            return $gate;
        }
        if ( $request->isMethod('POST') ) {
            return $this->indexPost();
        }
        return $this->renderForm(array(
            'token' => '',
            'course_title' => '',
            'need_token' => true,
            'open' => true,
            'action' => U::addSession(self::joinHomeUrl()),
        ));
    }

    /**
     * Course join URL from the instructor QR or share link.
     *
     * @param string $token
     */
    public function course(Request $request, $token)
    {
        $token = JoinRepository::normalizeToken($token);
        $url = $token === '' ? self::joinHomeUrl() : JoinRepository::joinUrl($token);
        $gate = $this->requireJoinLogin($url);
        if ( $gate ) {
            return $gate;
        }
        if ( $token === '' ) {
            U::flashError(__('That join link was not found.'));
            return new RedirectResponse(U::addSession(self::joinHomeUrl()));
        }
        $row = JoinRepository::loadByToken($token);
        if ( ! is_array($row) ) {
            U::flashError(__('That join link was not found.'));
            return new RedirectResponse(U::addSession(self::joinHomeUrl()));
        }
        if ( $request->isMethod('POST') ) {
            return $this->redeemPost($token, $url);
        }
        $already = $this->alreadyMember((int) $row['context_id']);
        if ( $already ) {
            return $this->enterCourse((int) $row['context_id'], true);
        }
        return $this->renderForm(array(
            'token' => $token,
            'course_title' => (string) ($row['course_title'] ?? ''),
            'need_token' => false,
            'open' => JoinRepository::isOpen($row),
            'action' => U::addSession($url),
        ));
    }

    /**
     * Absolute /join URL.
     */
    public static function joinHomeUrl() {
        global $CFG;
        $base = '';
        if ( isset($CFG->apphome) && is_string($CFG->apphome) && $CFG->apphome ) {
            $base = rtrim($CFG->apphome, '/');
        } else if ( isset($CFG->wwwroot) ) {
            $base = rtrim((string) $CFG->wwwroot, '/');
        }
        return $base.self::ROUTE;
    }

    /**
     * @return RedirectResponse|Response|null
     */
    private function requireJoinLogin($return) {
        if ( ! ReqScope::isLoggedIn() ) {
            Login::setReturnUrl($return);
            return new RedirectResponse(Login::loginUrl());
        }
        LTIX::getConnection();
        if ( ! Courses::isGoogleLoginSession() ) {
            return new Response(
                'Join a course from a site login. This session came from an LMS launch.',
                403
            );
        }
        return null;
    }

    /**
     * @return RedirectResponse
     */
    private function indexPost()
    {
        $home = U::addSession(self::joinHomeUrl());
        $csrf = self::requireCsrf($home);
        if ( $csrf ) {
            return $csrf;
        }
        $token = JoinRepository::tokenFromInput(U::get($_POST, 'join_url', ''));
        if ( $token === '' ) {
            U::flashError(__('Paste the join URL or the join code from your instructor.'));
            return new RedirectResponse($home);
        }
        return $this->redeemPost($token, JoinRepository::joinUrl($token));
    }

    /**
     * @param string $token
     * @param string $url
     * @return RedirectResponse
     */
    private function redeemPost($token, $url)
    {
        $back = U::addSession($url);
        $csrf = self::requireCsrf($back);
        if ( $csrf ) {
            return $csrf;
        }
        $result = JoinRepository::redeem($token, U::get($_POST, 'pin', ''), ReqScope::loggedInUserId());
        if ( empty($result['ok']) ) {
            U::flashError(__($result['error'] ?? 'Could not join that course.'));
            return new RedirectResponse($back);
        }
        return $this->enterCourse((int) $result['context_id'], ! empty($result['already']));
    }

    /**
     * @param int $context_id
     * @return bool
     */
    private function alreadyMember($context_id) {
        $uid = ReqScope::loggedInUserId();
        if ( $context_id < 1 || $uid < 1 ) {
            return false;
        }
        return JoinRepository::isActiveMember($context_id, $uid);
    }

    /**
     * @param int $context_id
     * @param bool $already
     * @return RedirectResponse|Response
     */
    private function enterCourse($context_id, $already)
    {
        $homeId = CatalogRepository::homeContextId();
        if ( $homeId > 0 && $context_id === $homeId ) {
            $dest = Courses::appHomeUrl();
            if ( $dest === '' ) {
                $dest = Courses::courseHomeUrl($context_id);
            }
            if ( ! $already ) {
                U::flashSuccess(__('You joined the course.'));
            }
            return new RedirectResponse($dest);
        }
        $switched = Courses::ensureActiveContext($context_id);
        if ( $switched !== true ) {
            return new Response(is_string($switched) ? $switched : 'Could not enter that course.', 400);
        }
        CoursesService::touchVisited($context_id);
        if ( ! $already ) {
            U::flashSuccess(__('You joined the course.'));
        }
        return new RedirectResponse(Courses::courseHomeUrl($context_id));
    }

    /**
     * @param array{token:string,course_title:string,need_token:bool,open:bool,action:string} $view
     * @return string
     */
    private function renderForm(array $view)
    {
        global $OUTPUT;
        $OUTPUT->header();
        $OUTPUT->bodyStart();
        $OUTPUT->topNav();
        $OUTPUT->flashMessages();
        $token = $view['token'];
        $course_title = $view['course_title'];
        $need_token = $view['need_token'];
        $open = $view['open'];
        $action = $view['action'];
        include __DIR__ . '/templates/Join/index.inc.php';
        $OUTPUT->footer();
        return '';
    }
}
