<?php

namespace Tsugi\Controllers;


use \Tsugi\Util\U;
use Tsugi\Util\CCFileBase;
use Tsugi\Util\LTI;
use Tsugi\Core\Guid;
use Tsugi\Core\LTIX;
use Tsugi\Core\Membership;
use Tsugi\Grades\GradeUtil;
use Tsugi\Lumos\Application;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\JsonResponse;

use Tsugi\Core\Manifest;
use Tsugi\Core\ReqScope;
use Tsugi\Services\Outbound\Lti11TestLaunch;
use Tsugi\Services\Outbound\Lti13TestLaunch;
use Tsugi\Services\Outbound\LtiContentService;

/**
 * Base class for LMS tool controllers
 * 
 * Provides common functionality for controllers that need LMS utilities
 * like instructor checking, analytics recording, etc.
 */
abstract class Tool {

    /**
     * When set after an outbound LTI 1.1 launch, the next {@see \Tsugi\Controllers\Lessons::get()}
     * or {@see \Tsugi\Controllers\LaunchController::returnFromTool()} run clears the grade cache via
     * {@see applyGradeRefreshAfterLaunchReturn()}.
     */
    public const SESSION_LESSONS_GRADE_REFRESH_AFTER_LAUNCH = 'tsugi_lessons_refresh_grades_on_view';

    /**
     * After an outbound LTI launch, if {@see SESSION_LESSONS_GRADE_REFRESH_AFTER_LAUNCH} is set,
     * invalidate the current user's grade cache and clear the flag (next page load / return handler).
     */
    public static function applyGradeRefreshAfterLaunchReturn() {
        if ( empty($_SESSION[self::SESSION_LESSONS_GRADE_REFRESH_AFTER_LAUNCH]) ) {
            return;
        }
        GradeUtil::invalidateGradesCurrentUser();
        unset($_SESSION[self::SESSION_LESSONS_GRADE_REFRESH_AFTER_LAUNCH]);
    }

    /**
     * Site home for redirects: {@see ConfigInfo::$apphome} when set and non-empty, else {@see ConfigInfo::$wwwroot}.
     *
     * @return string Non-empty path or URL (defaults to '/')
     */
    public static function configuredHomeUrl() {
        global $CFG;
        if ( isset($CFG->apphome) && is_string($CFG->apphome) && trim($CFG->apphome) !== '' ) {
            return rtrim($CFG->apphome, '/');
        }
        if ( isset($CFG->wwwroot) && is_string($CFG->wwwroot) && trim($CFG->wwwroot) !== '' ) {
            return rtrim($CFG->wwwroot, '/');
        }
        return '/';
    }

    /**
     * Hidden CSRF_TOKEN input for cookie-session HTML forms that POST to Tsugi.
     *
     * Mints a session token if the current session does not have one yet
     * (Google site login historically did not set CSRF_TOKEN; LTI launch does).
     * Do not use this on LTI launches or signed webhooks.
     *
     * @return string
     */
    public static function csrfField() {
        $token = LTIX::ensureCsrfToken();
        return '<input type="hidden" name="CSRF_TOKEN" value="'.htmlspecialchars($token).'">';
    }

    /**
     * True when POST CSRF_TOKEN (or X-CSRF-TOKEN) matches the session token,
     * or the browser marks this POST as same-origin.
     *
     * Cookie-session pages (admin unlock) can lose the GET session cookie on the
     * following POST; Chrome still sends Sec-Fetch-Site/Origin, which is enough
     * to reject cross-site CSRF. LTI launches must not use this helper.
     *
     * @return bool
     */
    public static function csrfOk() {
        $token = $_SESSION['CSRF_TOKEN'] ?? '';
        if ( is_string($token) && $token !== '' ) {
            $posted = U::get($_POST, 'CSRF_TOKEN', '');
            if ( is_string($posted) && $posted !== '' && hash_equals($token, $posted) ) {
                return true;
            }
            $header = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_SERVER['HTTP_X_CSRFTOKEN'] ?? '';
            if ( is_string($header) && $header !== '' && hash_equals($token, $header) ) {
                return true;
            }
        }
        return self::sameOriginPost();
    }

    /**
     * True when this request is a same-origin navigation (not a cross-site CSRF POST).
     *
     * @return bool
     */
    public static function sameOriginPost() {
        global $CFG;
        $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? '';
        if ( is_string($site) && $site === 'same-origin' ) {
            return true;
        }
        $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
        if ( ! is_string($origin) || $origin === '' ) {
            return false;
        }
        foreach ( array($CFG->wwwroot ?? '', $CFG->apphome ?? '') as $base ) {
            if ( ! is_string($base) || $base === '' ) {
                continue;
            }
            $parts = parse_url($base);
            if ( ! is_array($parts) || empty($parts['host']) ) {
                continue;
            }
            $scheme = $parts['scheme'] ?? 'http';
            $expected = $scheme.'://'.$parts['host'];
            $port = isset($parts['port']) ? (int) $parts['port'] : 0;
            $default_port = ($scheme === 'https') ? 443 : 80;
            if ( $port > 0 && $port !== $default_port ) {
                $expected .= ':'.$port;
            }
            if ( hash_equals($expected, $origin) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * True when the CSRF token is valid (fail closed). Flashes on failure.
     *
     * @return bool
     */
    public static function checkCsrf() {
        if ( self::csrfOk() ) {
            return true;
        }
        U::flashError('Missing or invalid CSRF token');
        return false;
    }

    /**
     * Redirect back to $redirect when the CSRF token is missing or invalid.
     *
     * @param string $redirect
     * @return RedirectResponse|null Null when the token is valid.
     */
    public static function requireCsrf($redirect) {
        if ( self::checkCsrf() ) {
            return null;
        }
        return new RedirectResponse($redirect);
    }

    /**
     * For classic PHP tools that redirect with header('Location').
     *
     * @param string $url Already session-bearing Location target.
     * @return bool True when the caller should return (token was bad).
     */
    public static function csrfRedirect($url) {
        if ( self::csrfOk() ) {
            return false;
        }
        U::flashError('Missing or invalid CSRF token');
        header('Location: '.$url);
        return true;
    }

    /**
     * JSON 403 when the CSRF token is missing or invalid (no flash).
     *
     * @param array|null $payload
     * @return JsonResponse|null Null when the token is valid.
     */
    public static function requireCsrfJson($payload = null) {
        if ( self::csrfOk() ) {
            return null;
        }
        if ( $payload === null ) {
            $payload = array(
                'success' => false,
                'status' => 'error',
                'error' => 'Missing or invalid CSRF token',
                'detail' => 'Missing or invalid CSRF token',
            );
        }
        return new JsonResponse($payload, 403);
    }

    /**
     * Require LTI consumer session fields needed to sign an outbound LTI 1.1 launch.
     *
     * @return RedirectResponse|null Null if session is sufficient; redirect with flash otherwise.
     */
    public static function requireOutboundLti11LaunchSession(Application $app, $redirect_path) {
        if ( U::get($_SESSION,'secret') && U::get($_SESSION,'context_key')
                && U::get($_SESSION,'user_key') && U::get($_SESSION,'displayname') && U::get($_SESSION,'email') ) {
            return null;
        }
        $app->tsugiFlashError(__('Missing session data required for launch'));
        return new RedirectResponse($redirect_path);
    }

    /**
     * Course title for an outbound LTI launch.
     *
     * Precedence: $_SESSION['context_title'], then the LTI session
     * context_title, then $CFG->context_title.
     *
     * Sending the site default here used to overwrite lti_context.title via adjustData.
     */
    public static function outboundContextTitle() {
        global $CFG;
        $ltiKey = defined('TSUGI_SESSION_LTI') ? TSUGI_SESSION_LTI : 'lti';
        $lti = (isset($_SESSION[$ltiKey]) && is_array($_SESSION[$ltiKey])) ? $_SESSION[$ltiKey] : null;
        if ( ! LTIX::launchContextApplies($lti) ) {
            return isset($CFG->context_title) ? $CFG->context_title : '';
        }
        $title = U::get($_SESSION, 'context_title');
        if ( is_string($title) && trim($title) !== '' ) {
            return $title;
        }
        if ( is_array($lti) && isset($lti['context_title']) ) {
            $title = $lti['context_title'];
            if ( is_string($title) && trim($title) !== '' ) {
                return $title;
            }
        }
        return isset($CFG->context_title) ? $CFG->context_title : '';
    }

    /**
     * Build and print the auto-submit HTML for an LTI 1.1 basic-lti-launch-request to a tool URL
     * described by a lessons.json / lessons-items item (same shape as {@see \Tsugi\Services\Lessons\LessonsService::getLtiByRlid()}).
     *
     * @param Application $app
     * @param object $lti Must have resource_link_id; launch is required for LTI tools (discussions POST to {wwwroot}/tool/tdiscus)
     * @param string $launch_presentation_return_url Return URL after the external tool
     * @param string $redirect_path_on_error Session addSession path for flash+redirect on failure
     * @param string $fallback_resource_link_title Used when $lti->title is missing
     * @param string|null $grade_refresh_session_key If non-null, {@see GradeUtil::invalidateGradesCurrentUser()} and set this session key (typically {@see self::SESSION_LESSONS_GRADE_REFRESH_AFTER_LAUNCH})
     * @return RedirectResponse|string Empty string after HTML is printed; RedirectResponse on session failure only (caller handles other errors)
     */
    public static function sendLti11LaunchFromLessonsItem(
        Application $app,
        $lti,
        $launch_presentation_return_url,
        $redirect_path_on_error,
        $fallback_resource_link_title = '',
        $grade_refresh_session_key = null
    ) {
        $sessionRedirect = self::requireOutboundLti11LaunchSession($app, $redirect_path_on_error);
        if ( $sessionRedirect !== null ) {
            return $sessionRedirect;
        }

        if ( $grade_refresh_session_key !== null ) {
            GradeUtil::invalidateGradesCurrentUser();
            $_SESSION[$grade_refresh_session_key] = 1;
        }

        global $CFG;

        $resource_link_title = ( isset($lti->title) && $lti->title !== '' )
            ? $lti->title
            : $fallback_resource_link_title;

        $contentId = isset($lti->content_id) ? (int) $lti->content_id : 0;
        if ( $contentId > 0 ) {
            $row = \Tsugi\Services\Outbound\LtiContentService::find(ReqScope::currentContextIdLegacy(), $contentId);
            if ( $row === null ) {
                $app->tsugiFlashError(__('This tool is not provisioned.'));
                return new RedirectResponse($redirect_path_on_error);
            }
            return self::sendLti11LaunchFromContent(
                $app,
                $row,
                $launch_presentation_return_url,
                $redirect_path_on_error,
                $grade_refresh_session_key
            );
        }

        $toolDeploymentId = isset($lti->tool_deployment_id) ? (int) $lti->tool_deployment_id : 0;
        if ( $toolDeploymentId > 0 ) {
            return self::sendCourseToolResourceLink(
                $app,
                $lti,
                $toolDeploymentId,
                $resource_link_title,
                $launch_presentation_return_url,
                $redirect_path_on_error
            );
        }

        $launchUrl = \Tsugi\Services\Lessons\LessonsNormalize::launchUrlForItem($lti);
        $builtInDiscussion = \Tsugi\Services\Lessons\LessonsNormalize::typeOf($lti) === \Tsugi\Services\Lessons\LessonsNormalize::TYPE_DISCUSSION
            || \Tsugi\Services\Lessons\LessonsNormalize::isBuiltInDiscussionLaunch($launchUrl);
        if ( Manifest::resolvedId() > 0 && ! $builtInDiscussion ) {
            $app->tsugiFlashError(__('This tool is not provisioned.'));
            return new RedirectResponse($redirect_path_on_error);
        }

        $key = isset($_SESSION['oauth_consumer_key']) ? $_SESSION['oauth_consumer_key'] : false;
        $secret = false;
        if ( isset($_SESSION['secret']) ) {
            $secret = LTIX::decrypt_secret($_SESSION['secret']);
        }

        $resource_link_id = $lti->resource_link_id;
        $parms = array(
            'lti_message_type' => 'basic-lti-launch-request',
            'resource_link_id' => $resource_link_id,
            'resource_link_title' => $resource_link_title,
            'tool_consumer_info_product_family_code' => 'tsugi',
            'tool_consumer_info_version' => '1.1',
            'context_id' => $_SESSION['context_key'],
            'context_label' => self::outboundContextTitle(),
            'context_title' => self::outboundContextTitle(),
            'user_id' => $_SESSION['user_key'],
            'roles' => 'Learner',
            'launch_presentation_return_url' => $launch_presentation_return_url,
        );
        $sendName = ! property_exists($lti, 'send_name') || $lti->send_name;
        $sendEmail = ! property_exists($lti, 'send_email') || $lti->send_email;
        if ( $sendName && isset($_SESSION['displayname']) && $_SESSION['displayname'] !== '' ) {
            $parms['lis_person_name_full'] = $_SESSION['displayname'];
        }
        if ( $sendEmail && isset($_SESSION['email']) && $_SESSION['email'] !== '' ) {
            $parms['lis_person_contact_email_primary'] = $_SESSION['email'];
        }
        if ( isset($_SESSION['avatar']) && is_string($_SESSION['avatar'])
                && strncmp($_SESSION['avatar'], 'data:', 5) !== 0 ) {
            $parms['user_image'] = $_SESSION['avatar'];
        }

        if ( isset($lti->custom) ) {
            foreach ( $lti->custom as $custom ) {
                if ( isset($custom->value) ) {
                    $parms['custom_'.$custom->key] = $custom->value;
                }
                if ( isset($custom->json) ) {
                    $parms['custom_'.$custom->key] = json_encode($custom->json);
                }
            }
        }

        $sess_key = 'tsugi_top_nav_'.$CFG->wwwroot;
        if ( isset($_SESSION[$sess_key]) ) {
            // $parms['ext_tsugi_top_nav'] = $_SESSION[$sess_key];
        }

        $form_id = 'tsugi_form_id_'.bin2hex(openssl_random_pseudo_bytes(4));
        $parms['ext_lti_form_id'] = $form_id;

        $endpoint = \Tsugi\Services\Lessons\LessonsNormalize::launchUrlForItem($lti);
        \Tsugi\Services\Lessons\LessonsService::absolute_url_ref($endpoint);
        if ( isset($lti->resource_link_id) && $lti->resource_link_id !== '' && $lti->resource_link_id !== null ) {
            $endpoint = U::add_url_parm($endpoint, 'inherit', $lti->resource_link_id);
        }
        $parms = LTI::signParameters($parms, $endpoint, 'POST', $key, $secret,
            'Finish Launch', $CFG->wwwroot, $CFG->servicename);

        $debug = $CFG->getExtension('launch_debug', false);
        $content = LTI::postLaunchHTML($parms, $endpoint, $debug);
        print($content);
        return '';
    }

    /**
     * Lesson item that points at a deployment. The item is one resource link.
     *
     * @param Application $app
     * @param object $lti
     * @param int $toolDeploymentId
     * @param string $resource_link_title
     * @param string $launch_presentation_return_url
     * @param string $redirect_path_on_error
     * @return RedirectResponse|string
     */
    private static function sendCourseToolResourceLink(
        Application $app,
        $lti,
        $toolDeploymentId,
        $resource_link_title,
        $launch_presentation_return_url,
        $redirect_path_on_error
    ) {
        global $CFG;
        $contextId = ReqScope::currentContextIdLegacy();
        $userId = ReqScope::loggedInUserIdLegacy();
        $userKey = isset($_SESSION['user_key']) ? trim((string) $_SESSION['user_key']) : '';
        $resourceLinkId = isset($lti->resource_link_id) ? trim((string) $lti->resource_link_id) : '';
        $sendName = property_exists($lti, 'send_name') ? (bool) $lti->send_name : null;
        $sendEmail = property_exists($lti, 'send_email') ? (bool) $lti->send_email : null;
        $sendGrade = property_exists($lti, 'send_grade') ? (bool) $lti->send_grade : null;
        $launchUrl = \Tsugi\Services\Lessons\LessonsNormalize::launchUrlForItem($lti);
        if ( $launchUrl !== '' ) {
            \Tsugi\Services\Lessons\LessonsService::absolute_url_ref($launchUrl);
        }
        $lessonTarget = isset($lti->target) ? (string) $lti->target : '';
        $elementId = Lti11TestLaunch::embedsInline($lessonTarget)
            ? Lti11TestLaunch::parentFrameId($resourceLinkId)
            : '';
        try {
            $launch = Lti11TestLaunch::courseResourceLink(
                $contextId,
                $toolDeploymentId,
                $userId,
                $resourceLinkId,
                $resource_link_title,
                $launch_presentation_return_url,
                self::outboundLaunchRole(),
                $userKey,
                $sendName,
                $sendEmail,
                $launchUrl,
                $lessonTarget !== '' ? $lessonTarget : 'iframe',
                $elementId,
                $sendGrade
            );
        } catch ( \InvalidArgumentException $ex ) {
            $app->tsugiFlashError($ex->getMessage());
            return new RedirectResponse($redirect_path_on_error);
        }
        $debug = $CFG->getExtension('launch_debug', false);
        print(LTI::postLaunchHTML($launch['parameters'], $launch['endpoint'], $debug));
        return '';
    }

    /**
     * Sign a lesson launch from an lti_content row.
     *
     * @param Application $app
     * @param array<string, mixed> $row
     * @param string $launch_presentation_return_url
     * @param string $redirect_path_on_error
     * @param string|null $grade_refresh_session_key
     * @return RedirectResponse|string
     */
    public static function sendLti11LaunchFromContent(
        Application $app,
        array $row,
        $launch_presentation_return_url,
        $redirect_path_on_error,
        $grade_refresh_session_key = null
    ) {
        $sessionRedirect = self::requireOutboundLti11LaunchSession($app, $redirect_path_on_error);
        if ( $sessionRedirect !== null ) {
            return $sessionRedirect;
        }
        if ( $grade_refresh_session_key !== null ) {
            GradeUtil::invalidateGradesCurrentUser();
            $_SESSION[$grade_refresh_session_key] = 1;
        }
        global $CFG;
        $target = isset($row['target']) ? (string) $row['target'] : 'window';
        if ( $target === 'embed' || $target === 'inline' ) {
            $documentTarget = '';
            $embed = true;
        } else if ( $target === 'iframe' ) {
            $documentTarget = 'iframe';
            $embed = false;
        } else {
            $documentTarget = 'window';
            $embed = false;
        }
        $resourceLinkId = isset($row['resource_link_id']) ? (string) $row['resource_link_id'] : '';
        $sendName = array_key_exists('send_name', $row) && $row['send_name'] !== null
            ? ((int) $row['send_name']) === 1
            : null;
        $sendEmail = array_key_exists('send_email', $row) && $row['send_email'] !== null
            ? ((int) $row['send_email']) === 1
            : null;
        $sendGrade = array_key_exists('send_grade', $row) && $row['send_grade'] !== null
            ? ((int) $row['send_grade']) === 1
            : null;
        $userKey = isset($_SESSION['user_key']) ? trim((string) $_SESSION['user_key']) : '';
        $contextId = ReqScope::currentContextIdLegacy();
        $launchArgs = array(
            $contextId,
            (int) $row['tool_deployment_id'],
            ReqScope::loggedInUserIdLegacy(),
            $resourceLinkId,
            isset($row['title']) ? (string) $row['title'] : '',
            $launch_presentation_return_url,
            self::outboundLaunchRole(),
            $userKey,
            $sendName,
            $sendEmail,
            isset($row['launch_url']) ? (string) $row['launch_url'] : '',
            $documentTarget,
            $embed ? Lti11TestLaunch::parentFrameId($resourceLinkId) : '',
            $sendGrade,
            empty($row['link_id']),
        );
        try {
            $version = LtiContentService::version($contextId, (int) $row['tool_deployment_id']);
            if ( $version === '1.3' ) {
                $launch = Lti13TestLaunch::courseResourceLink(...$launchArgs);
                $protocol = '1.3';
            } else {
                $launch = Lti11TestLaunch::courseResourceLink(...$launchArgs);
                $protocol = '1.1';
            }
        } catch ( \InvalidArgumentException $ex ) {
            $app->tsugiFlashError($ex->getMessage());
            return new RedirectResponse($redirect_path_on_error);
        }
        $debug = $CFG->getExtension('launch_debug', false);
        print(LTI::postLaunchHTML($launch['parameters'], $launch['endpoint'], $debug, false, false, null, $protocol));
        return '';
    }

    /**
     * Instructor when this person teaches the current course. Otherwise Learner.
     *
     * @return string
     */
    private static function outboundLaunchRole() {
        if ( isset($_SESSION['admin']) && $_SESSION['admin'] == 'yes' ) {
            return 'Instructor';
        }
        $contextId = ReqScope::currentContextIdLegacy();
        $userId = ReqScope::loggedInUserIdLegacy();
        if ( $contextId && $userId ) {
            $membership = Membership::ensureInSession($contextId, $userId);
            if ( $membership && $membership->isInstructor() ) {
                return 'Instructor';
            }
        }
        return 'Learner';
    }

    /**
     * Get the base path for this tool (e.g., '/py4e/pages' or '/courses/2/pages')
     *
     * Looks at the current request URI and finds the tool's route within it,
     * so nested mounts keep generating nested URLs.
     *
     * @param string $route The route constant for this tool (e.g., '/pages', '/announcements')
     * @return string The base path including the route (e.g., '/py4e/pages')
     */
    protected function toolHome($route) {
        return self::determineToolHome($route);
    }

    /**
     * Static form of {@see toolHome()} for launch methods that have no instance.
     *
     * On a course-mounted page, a sibling tool keeps `/courses/{id}` even when
     * `$route` is not in this REQUEST_URI (Lessons → Quiz1).
     *
     * @param string $route The route constant (e.g., '/discussions')
     * @return string The mounted tool path (e.g., '/courses/2/discussions')
     */
    public static function determineToolHome($route) {
        $requestUri = self::requestPath();
        $routePos = strpos($requestUri, $route);
        if ($routePos !== false) {
            return substr($requestUri, 0, $routePos + strlen($route));
        }

        if ( preg_match('#^(.*?/courses/\d+)(?:/|$)#', $requestUri, $m) ) {
            return $m[1] . $route;
        }

        $path = U::rest_path();
        if ($path && isset($path->parent)) {
            $parent = rtrim((string) $path->parent, '/');
            return $parent . $route;
        }

        global $CFG;
        if ( isset($CFG->apphome) && is_string($CFG->apphome) ) {
            $home = rtrim(trim($CFG->apphome), '/');
            if ( $home !== '' ) {
                return $home . $route;
            }
        }
        return $route;
    }

    /**
     * REQUEST_URI path with query stripped and a single leading slash.
     *
     * `//courses` is a protocol-relative URL (host "courses"). Apache/proxies
     * sometimes leave a doubled slash in REQUEST_URI; collapse it so tool
     * links stay `/courses/123` instead of `//courses/123`.
     *
     * @return string
     */
    public static function requestPath() {
        $uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
        if ( ! is_string($uri) ) {
            return '';
        }
        $q = strpos($uri, '?');
        if ( $q !== false ) {
            $uri = substr($uri, 0, $q);
        }
        if ( $uri === '' ) {
            return '';
        }
        if ( preg_match('#^https?://#i', $uri) ) {
            return $uri;
        }
        if ( str_starts_with($uri, '//') ) {
            return '/' . ltrim($uri, '/');
        }
        return $uri;
    }

    /**
     * True when this request is /courses/{id}{route}... (not the unprefixed tool URL).
     *
     * Nested course dispatch rewrites pathInfo to $route but leaves
     * REQUEST_URI unchanged, so this is the reliable split between a
     * global tool URL and a course-mounted one. Do not use
     * ReqScope::currentContextId() here — a global visit can still have a course
     * in session.
     *
     * Uses static::ROUTE unless $route is passed. Controllers without
     * ROUTE return false unless $route is given.
     *
     * @param string|null $route Tool path including leading slash (e.g. '/settings')
     */
    public static function isCourseRoute($route = null) {
        if ( $route === null ) {
            if ( ! defined(static::class.'::ROUTE') ) {
                return false;
            }
            $route = static::ROUTE;
        }
        $route = (string) $route;
        if ( $route === '' ) {
            return false;
        }
        $path = self::requestPath();
        return (bool) preg_match('#/courses/\d+'.preg_quote($route, '#').'(?:/|$)#', $path);
    }

    /**
     * Bounce a course-mounted URL to a global (unprefixed) URL.
     *
     * @param string $globalUrl Already session-bearing when the caller wants a session cookie
     * @return RedirectResponse|null
     */
    protected function requireGlobalRoute($globalUrl) {
        if ( ! static::isCourseRoute() ) {
            return null;
        }
        return new RedirectResponse($globalUrl);
    }

    /**
     * Join a mounted tool home and a suffix without producing `//path`.
     *
     * @param string $home toolHome() result
     * @param string $suffix id or extra path (leading slash optional)
     * @return string
     */
    public static function joinToolHome($home, $suffix) {
        $home = rtrim((string) $home, '/');
        if ( $home !== '' && ! preg_match('#^https?://#i', $home) && str_starts_with($home, '//') ) {
            $home = '/' . ltrim($home, '/');
        }
        $suffix = ltrim((string) $suffix, '/');
        if ( $home === '' ) {
            return '/' . $suffix;
        }
        if ( $suffix === '' ) {
            return $home;
        }
        return $home . '/' . $suffix;
    }

    /**
     * Get the parent path one level above the tool home
     * 
     * This is useful for shared resources like static files that are mounted
     * at a common path above individual controllers.
     * 
     * @param string $route The route constant for this tool (e.g., '/pages', '/announcements')
     * @return string The parent path (e.g., '/py4e' if toolHome is '/py4e/pages')
     */
    protected function toolParent($route = null) {
        // If no route provided, try to determine from current context
        if ($route === null) {
            // Try to get route from the class constant if it exists
            $reflection = new \ReflectionClass($this);
            if ($reflection->hasConstant('ROUTE')) {
                $route = $reflection->getConstant('ROUTE');
            } else {
                // Fallback: use apphome
                global $CFG;
                $apphome = isset($CFG->apphome) ? $CFG->apphome : '/';
                // Normalize: return empty string if root to avoid double slashes in URL construction
                return ($apphome === '/') ? '' : $apphome;
            }
        }
        
        $toolHome = $this->toolHome($route);
        
        // Remove the route from the end to get parent
        if (substr($toolHome, -strlen($route)) === $route) {
            $parent = substr($toolHome, 0, -strlen($route));
            // Remove trailing slash
            $parent = rtrim($parent, '/');
            // Normalize: return empty string if root to avoid double slashes in URL construction
            return ($parent === '') ? '' : ($parent ?: '');
        }
        
        // Fallback: use apphome
        global $CFG;
        $apphome = isset($CFG->apphome) ? $CFG->apphome : '/';
        // Normalize: return empty string if root to avoid double slashes in URL construction
        return ($apphome === '/') ? '' : $apphome;
    }

    /**
     * Generate URL to another controller
     * 
     * @param string $controllerRoute The route of the target controller (e.g., '/pages', '/announcements')
     * @param string|null $currentRoute Optional current route (defaults to detecting from context)
     * @return string Full URL to the controller
     */
    protected function controllerUrl($controllerRoute, $currentRoute = null) {
        $parent = $this->toolParent($currentRoute);
        return $parent . $controllerRoute;
    }

    /**
     * Current course base URL for Common Cartridge file-base rewriting.
     *
     * Example: https://host/py4e or https://host/courses/2
     *
     * @param string $route The route constant for this tool (e.g. '/pages')
     * @return string Course base with no trailing slash
     */
    protected function courseFileBaseUrl($route) {
        global $CFG;
        $home = '';
        if ( isset($CFG->apphome) && is_string($CFG->apphome) && trim($CFG->apphome) !== '' ) {
            $home = $CFG->apphome;
        } else if ( isset($CFG->wwwroot) && is_string($CFG->wwwroot) && trim($CFG->wwwroot) !== '' ) {
            $home = $CFG->wwwroot;
        }
        return CCFileBase::courseBaseUrl($this->toolParent($route), $home);
    }

    /**
     * First path segments under the course base that are course content.
     *
     * Passed into {@see CCFileBase} so that util does not know about controllers.
     * Login, logout, admin, profile, and similar non-content routes are omitted.
     *
     * @return string[]
     */
    public static function courseLocalPrefixes() {
        $routes = array(
            Announcements::ROUTE,
            Assignments::ROUTE,
            Badges::ROUTE,
            Calendar::ROUTE,
            Discussions::ROUTE,
            Files::ROUTE,
            Grades::ROUTE,
            Home::ROUTE,
            LaunchController::ROUTE,
            Lessons::ROUTE,
            Content::ROUTE,
            Outline::ROUTE,
            Map::ROUTE,
            Pages::ROUTE,
            Quiz1::ROUTE,
            McpToken::ROUTE,
            StaticFiles::ROUTE,
            Topics::ROUTE,
            '/lessons_launch',
            '/content_launch',
            '/outline_launch',
        );
        $out = array();
        foreach ( $routes as $route ) {
            $seg = ltrim((string) $route, '/');
            if ( $seg !== '' ) {
                $out[] = $seg;
            }
        }
        return $out;
    }

    /**
     * Get link attributes for external vs same-site URLs
     *
     * Same-site links open in the current tab; external links get target="_blank"
     * and rel="noopener noreferrer". Uses $CFG->apphome to determine same-site.
     *
     * @param string $url The link URL
     * @param string $linkLabel Optional label for aria-label (default: 'Learn more')
     * @return array ['attrs' => string, 'aria_label' => string, 'external' => bool]
     */
    protected function externalLinkAttrs($url, $linkLabel = 'Learn more') {
        global $CFG;
        $apphome = isset($CFG->apphome) ? rtrim($CFG->apphome, '/') : '';
        $external = true;
        if ($apphome && (strpos($url, $apphome) === 0 || (strpos($url, '/') === 0 && !preg_match('#^//#', $url)))) {
            $external = false;
        } elseif (strpos($url, '/') === 0 && !preg_match('#^//#', $url)) {
            $external = false;
        }
        $attrs = $external ? ' target="_blank" rel="noopener noreferrer"' : '';
        $aria_label = $external ? $linkLabel . ' (opens in new window)' : $linkLabel;
        return ['attrs' => $attrs, 'aria_label' => $aria_label, 'external' => $external];
    }

    /**
     * Static helper to determine the parent path dynamically from the request
     * 
     * This is useful for static methods that need to determine the base path
     * without having a Tool instance. It uses the same logic as toolParent()
     * but works as a static method.
     * 
     * @param string|null $route Optional route to look for (if null, tries to detect from request)
     * @return string The parent path (e.g., '/py4e' or '/ca4e/tsugi')
     */
    public static function determineParentPath($route = null) {
        global $CFG;
        
        // Get the current request URI
        $requestUri = self::requestPath();
        
        if ($route !== null) {
            // If route provided, find it in the URI and extract parent
            $routePos = strpos($requestUri, $route);
            if ($routePos !== false) {
                $parentPath = substr($requestUri, 0, $routePos);
                $parentPath = rtrim($parentPath, '/');
                // Normalize: return empty string if root to avoid double slashes in URL construction
                return ($parentPath === '') ? '' : ($parentPath ?: '');
            }
        } else {
            // Try to detect by looking for common controller routes
            $controllerRoutes = ['/gclass', '/announcements', '/pages', '/badges', '/grades', '/home', '/lessons', '/content', '/outline', '/discussions', '/topics', '/launch', '/assignments', '/files', '/map', '/login', '/logout', '/quiz1'];
            foreach ($controllerRoutes as $testRoute) {
                $routePos = strpos($requestUri, $testRoute);
                if ($routePos !== false) {
                    $parentPath = substr($requestUri, 0, $routePos);
                    $parentPath = rtrim($parentPath, '/');
                    // Normalize: return empty string if root to avoid double slashes in URL construction
                    return ($parentPath === '') ? '' : ($parentPath ?: '');
                }
            }
        }
        
        // Fallback: try using rest_path
        $path = U::rest_path();
        if ($path && isset($path->parent)) {
            $parent = $path->parent;
            // Normalize: return empty string if root
            return ($parent === '/') ? '' : $parent;
        }
        
        // Last resort: use apphome
        $apphome = isset($CFG->apphome) ? $CFG->apphome : '/';
        // Normalize: return empty string if root to avoid double slashes in URL construction
        return ($apphome === '/') ? '' : $apphome;
    }

    /**
     * Check if the current logged-in user is an instructor/admin for the current context
     * 
     * This method checks:
     * 1. If user is site admin (passphrase session)
     * 2. If user has instructor role or role_override in lti_membership table
     * 3. If user owns the context or its key
     * 
     * Reads context via ReqScope::currentContextId(); user id via ReqScope::loggedInUserId() (session or globals).
     * Delegates to Membership::ensureInSession(), which caches a Membership instance in
     * context-scoped session cache via Membership::ensureInSession() (single lti_membership SELECT when missing;
     * ownership query only when role must be resolved).
     * 
     * @return bool True if user is instructor/admin for the context, false otherwise
     */
    protected function isInstructor() {
        // Context from session or $CONTEXT; user id from session or $USER (see lms_lib.php)
        $context_id = ReqScope::currentContextId();
        $user_id = ReqScope::loggedInUserId();

        // If context_id or user_id missing, user is not an instructor
        if ( ! $context_id || ! $user_id ) {
            return false;
        }
        
        // Check if user is site admin (always true for admins, no need to cache)
        if ( $this->isAdmin() ) {
            return true;
        }
        
        $m = Membership::ensureInSession($context_id, $user_id);
        return $m->isInstructor();
    }

    /**
     * Whether the current user may see due dates in this context (lti_membership.viewDueDates).
     *
     * Loads Membership via ensureInSession(); for non-admins also calls isInstructor() so
     * the same cached object is used for role checks in mixed call order.
     *
     * @return bool
     */
    protected function viewDueDates() {
        $context_id = ReqScope::currentContextId();
        $user_id = ReqScope::loggedInUserId();
        if ( ! $context_id || ! $user_id ) {
            return false;
        }
        $m = Membership::ensureInSession($context_id, $user_id);
        if ( ! $this->isAdmin() ) {
            $this->isInstructor();
        }
        return ! empty($m->viewDueDates);
    }

    /**
     * Check if the current user is a site administrator
     * 
     * @return bool True if user is admin, false otherwise
     */
    protected function isAdmin() {
        return isset( $_SESSION['admin']) && $_SESSION['admin'] == 'yes';
    }

    /**
     * Check authentication and context
     * 
     * @throws \Exception If user is not logged in or context is missing
     */
    protected function requireAuth() {
        if ( ! ReqScope::isLoggedIn() ) {
            die('Must be logged in');
        }
        if ( ! ReqScope::currentContextId() ) {
            $this->exitCourseRequired();
        }
    }

    /**
     * A site tool such as grades was opened with no course.
     *
     * Continue uses this tab's LTI return URL when one is stored, and the
     * app home when it is not. A Plus launch never reaches this: the router
     * stops it before the tool action.
     */
    protected function exitCourseRequired() {
        $response = new Response($this->courseRequiredHtml(), 403);
        $response->headers->set('Content-Type', 'text/html; charset=UTF-8');
        $response->send();
        exit;
    }

    /**
     * @return string
     */
    protected function courseRequiredHtml() {
        return self::renderLeavePage(array(
            'title' => __('This page needs a course'),
            'paragraphs' => array(
                __('This session does not have a course, so this page cannot open.'),
            ),
            'home' => self::appHomeUrl(),
        ));
    }

    /**
     * App home (home_path, else apphome, else wwwroot).
     *
     * @return string
     */
    protected static function appHomeUrl() {
        global $CFG;
        if ( ! isset($CFG) || ! is_object($CFG) || ! method_exists($CFG, 'getHomeUrl') ) {
            return '';
        }
        $url = $CFG->getHomeUrl();
        return is_string($url) ? $url : '';
    }

    /**
     * Check if user is instructor/admin, redirect if not
     * 
     * @param string $redirectUrl URL to redirect to if not authorized
     * @return bool True if user is instructor/admin, false otherwise (and redirects)
     */
    protected function requireInstructor($redirectUrl = null) {
        $this->requireAuth();
        if ( ! $this->isInstructor() ) {
            U::flashError("You must be an administrator or instructor for this context");
            if ( $redirectUrl === null ) {
                // Try to determine redirect URL from current route
                $redirectUrl = '/';
            }
            header('Location: ' . U::addSession($redirectUrl));
            exit();
        }
        return true;
    }

    /**
     * Build a stable path identifier for LMS tools (no query/session params).
     *
     * Examples:
     * - /lms/pages
     * - /lms/assignments
     *
     * @return string
     */
    protected function lmsAnalyticsPath() {
        // We want tool-level analytics, not per-resource within a tool:
        // ignore PATH_INFO and query parameters; use just the tool folder.
        $script = U::get($_SERVER, 'SCRIPT_NAME');
        if ( ! $script ) $script = U::get($_SERVER, 'PHP_SELF');
        if ( ! $script ) return '/';

        $dir = dirname($script);
        if ( ! $dir || $dir == '.' ) $dir = '/';

        // Normalize trailing slash (but keep root)
        if ( $dir && $dir != '/' ) $dir = rtrim($dir, '/');
        return $dir;
    }

    /**
     * Build a stable key for LMS analytics, distinct from LTI resource_link_id values.
     *
     * @param string|null $path
     * @return string
     */
    protected function lmsAnalyticsKey($path=null) {
        if ( $path === null ) $path = $this->lmsAnalyticsPath();
        return 'lms:' . $path;
    }

    /**
     * Ensure there is an `lti_link` row for a local LMS page/tool and return link_id.
     *
     * We intentionally store LMS "tools" as synthetic `lti_link` records scoped to the
     * already-selected `lti_context`, so we can reuse the existing analytics tables
     * (`lti_link_activity`, `lti_link_user_activity`) without schema changes.
     *
     * @param int $context_id
     * @param string $link_key
     * @param string|null $title
     * @param string|null $path
     * @return int|false
     */
    protected function lmsEnsureAnalyticsLink($context_id, $link_key, $title=null, $path=null) {
        global $CFG, $PDOX;

        if ( ! $context_id || ! $link_key ) return false;

        $sha = function_exists('lti_sha256') ? lti_sha256($link_key) : hash('sha256', $link_key);

        $row = $PDOX->rowDie(
            "SELECT link_id, title, path
             FROM {$CFG->dbprefix}lti_link
             WHERE context_id = :CID AND link_sha256 = :SHA",
            array(':CID' => $context_id, ':SHA' => $sha)
        );

        if ( ! $row ) {
            // link_key is required (TEXT NOT NULL) - we store our prefixed key
            $stmt = $PDOX->queryReturnError(
                "INSERT IGNORE INTO {$CFG->dbprefix}lti_link
                    (guid, link_sha256, link_key, context_id, title, path, updated_at)
                 VALUES
                    (UNHEX(:GUID), :SHA, :KEY, :CID, :TITLE, :PATH, NOW())",
                array(
                    ':GUID' => Guid::uuid7(),
                    ':SHA' => $sha,
                    ':KEY' => $link_key,
                    ':CID' => $context_id,
                    ':TITLE' => $title,
                    ':PATH' => $path
                )
            );
            if ( ! $stmt->success ) {
                error_log("Unable to create LMS analytics link context=".$context_id." key=".$link_key);
                return false;
            }

            $row = $PDOX->rowDie(
                "SELECT link_id, title, path
                 FROM {$CFG->dbprefix}lti_link
                 WHERE context_id = :CID AND link_sha256 = :SHA",
                array(':CID' => $context_id, ':SHA' => $sha)
            );
            if ( ! $row ) return false;
        }

        // Keep title/path reasonably fresh (best-effort)
        $new_title = U::isNotEmpty($title) ? $title : null;
        $new_path = U::isNotEmpty($path) ? $path : null;
        $need_update = false;
        if ( $new_title !== null && $new_title != U::get($row,'title') ) $need_update = true;
        if ( $new_path !== null && $new_path != U::get($row,'path') ) $need_update = true;
        if ( $need_update ) {
            $PDOX->queryReturnError(
                "UPDATE {$CFG->dbprefix}lti_link
                 SET title = COALESCE(:TITLE, title),
                     path = COALESCE(:PATH, path),
                     updated_at = NOW()
                 WHERE link_id = :LID",
                array(
                    ':TITLE' => $new_title,
                    ':PATH' => $new_path,
                    ':LID' => $row['link_id']
                )
            );
        }

        return $row['link_id'] + 0;
    }

    /**
     * Record LMS page/tool "launch" into Tsugi internal analytics, mirroring LTIX behavior.
     *
     * - Only records for learners (i.e., not instructors/admins)
     * - Stores data in lti_link_activity / lti_link_user_activity with event=0
     *
     * @param string $analytics_path Required stable path for this tool (e.g., '/lms/pages')
     * @param string|null $title Optional display title for this synthetic link
     * @return int|false The link_id if successful, false otherwise
     */
    protected function lmsRecordLaunchAnalytics($analytics_path, $title=null) {
        global $CFG, $PDOX;

        if ( ! isset($CFG->launchactivity) || ! $CFG->launchactivity ) return false;
        if ( ! ReqScope::isLoggedIn() || ! ReqScope::currentContextId() ) return false;
        if ( $this->isInstructor() ) return false; // mirror LTIX: only learner launches are logged

        // Ensure DB connection
        if ( ! isset($PDOX) ) {
            LTIX::getConnection();
        }

        $context_id = ReqScope::currentContextId();
        $user_id = ReqScope::loggedInUserId();

        $link_key = $this->lmsAnalyticsKey($analytics_path);

        $link_id = $this->lmsEnsureAnalyticsLink($context_id, $link_key, $title, $analytics_path);

        if ( ! $link_id ) return false;

        // ---- Link activity (all users) ----
        $row = $PDOX->rowDie(
            "SELECT link_count, activity
             FROM {$CFG->dbprefix}lti_link_activity
             WHERE link_id = :LID AND event = 0",
            array(':LID' => $link_id)
        );

        if ( ! $row ) {
            $PDOX->queryReturnError(
                "INSERT IGNORE INTO {$CFG->dbprefix}lti_link_activity
                    (link_id, event, link_count, updated_at)
                 VALUES
                    (:LID, 0, 0, NOW())",
                array(':LID' => $link_id)
            );
            $row = array('link_count' => 0, 'activity' => null);
        }

        $ent = new \Tsugi\Event\Entry();
        if ( U::get($row,'activity') ) $ent->deSerialize($row['activity']);
        $ent->total = (U::get($row,'link_count',0) + 0);
        $ent->click();
        $activity = $ent->serialize(LTIX::MAX_ACTIVITY);
        $PDOX->queryReturnError(
            "UPDATE {$CFG->dbprefix}lti_link_activity
             SET activity = :ACT, updated_at = NOW(), link_count = link_count + 1
             WHERE link_id = :LID AND event = 0",
            array(':ACT' => $activity, ':LID' => $link_id)
        );

        // ---- User activity (per-user) ----
        $urow = $PDOX->rowDie(
            "SELECT link_user_count, activity
             FROM {$CFG->dbprefix}lti_link_user_activity
             WHERE link_id = :LID AND user_id = :UID AND event = 0",
            array(':LID' => $link_id, ':UID' => $user_id)
        );

        if ( ! $urow ) {
            $PDOX->queryReturnError(
                "INSERT IGNORE INTO {$CFG->dbprefix}lti_link_user_activity
                    (link_id, user_id, event, link_user_count, updated_at)
                 VALUES
                    (:LID, :UID, 0, 0, NOW())",
                array(':LID' => $link_id, ':UID' => $user_id)
            );
            $urow = array('link_user_count' => 0, 'activity' => null);
        }

        $uent = new \Tsugi\Event\Entry();
        if ( U::get($urow,'activity') ) $uent->deSerialize($urow['activity']);
        $uent->total = (U::get($urow,'link_user_count',0) + 0);
        $uent->click();
        $uactivity = $uent->serialize(LTIX::MAX_ACTIVITY);
        $PDOX->queryReturnError(
            "UPDATE {$CFG->dbprefix}lti_link_user_activity
             SET activity = :ACT, updated_at = NOW(), link_user_count = link_user_count + 1
             WHERE link_id = :LID AND user_id = :UID AND event = 0",
            array(':ACT' => $uactivity, ':LID' => $link_id, ':UID' => $user_id)
        );

        return $link_id;
    }

    /**
     * Display analytics for an LMS tool
     * 
     * Automatically derives back_url and stable_path from the route.
     * 
     * @param string $route The route constant (e.g., '/pages', '/announcements')
     * @param string|null $title Optional display title (defaults to route without leading slash, capitalized)
     * @return string Empty string (outputs HTML directly)
     */
    protected function showAnalytics($route, $title = null) {
        global $CFG, $OUTPUT, $PDOX;
        
        $this->requireAuth();
        
        if (!$this->isInstructor() && !$this->isAdmin()) {
            die('Not authorized');
        }
        
        LTIX::getConnection();
        
        // Derive values from route
        $stable_path = $route;
        $back_url = $this->toolHome($route);
        
        // Derive title if not provided (remove leading slash and capitalize)
        if ($title === null) {
            $title = ucfirst(ltrim($route, '/'));
        }
        
        // Derive tool_name from route (remove leading slash)
        $tool_name = ltrim($route, '/');
        
        $context_id = ReqScope::currentContextId();
        
        // Compute analytics link
        $link_key = $this->lmsAnalyticsKey($stable_path);
        $analytics_link_id = $this->lmsEnsureAnalyticsLink($context_id, $link_key, $title, $stable_path);
        
        if (!$analytics_link_id) {
            die_with_error_log('Unable to locate analytics link');
        }
        
        $analytics_url = $CFG->wwwroot . '/api/analytics_cookie.php?link_id=' . $analytics_link_id;
        
        $OUTPUT->header();
        $OUTPUT->bodyStart();
        $OUTPUT->topNav();
        $OUTPUT->flashMessages();
        ?>
        <div class="container">
            <p>
                <a href="<?= U::addSession($back_url) ?>" class="btn btn-default">Back</a>
            </p>
            <h1>Analytics: <?= htmlspecialchars($title) ?></h1>
            <?= Analytics::graphBody() ?>
        </div>
        <?php
        $OUTPUT->footerStart();
        echo(Analytics::graphScript($analytics_url));
        $OUTPUT->footerEnd();
        
        return "";
    }

    /**
     * Generate URL for a controller-specific static file (JS, CSS, etc.)
     * 
     * Static files are served from tsugi/lib/src/Controllers/static/{ControllerName}/
     * This method generates the proper URL for accessing these static files.
     * 
     * @param string $filename Static filename (e.g., 'tsugi-announce.js')
     * @param string|null $controllerName Optional controller name (defaults to current controller)
     * @return string Full URL to the static file
     */
    protected function staticUrl($filename, $controllerName = null)
    {
        // If controller name not provided, derive it from the class name
        if ($controllerName === null) {
            $className = get_class($this);
            $parts = explode('\\', $className);
            $controllerName = end($parts);
        }
        
        // Use toolParent to determine the base path for static files
        $parentPath = $this->toolParent();
        // Normalize: if parent is "/", use empty string to avoid double slashes
        if ($parentPath === '/') {
            $parentPath = '';
        }
        $basePath = $parentPath . '/static';
        
        return \Tsugi\Controllers\StaticFiles::url($controllerName, $filename, $basePath);
    }
    
    /**
     * Alias for staticUrl() for backward compatibility
     * 
     * @deprecated Use staticUrl() instead
     */
    protected function assetUrl($filename, $controllerName = null)
    {
        return $this->staticUrl($filename, $controllerName);
    }

    /**
     * True when this request is a Plus launch on a site URL.
     *
     * /courses/{id}/… still belongs to the launch. The course id stays in the
     * session. A site tool that needs a course does not use it.
     */
    public static function plusLeftCourseApplies() {
        if ( ! ReqScope::isPlusSession() ) {
            return false;
        }
        if ( Courses::isCourseMountedRequest() ) {
            return false;
        }
        return true;
    }

    /**
     * Stop a Plus launch that opened a site tool.
     *
     * The Tsugi router calls this before every Tool action. A route that
     * is a closure has to call it itself. The page offers the launch course,
     * Log out, and Close Tab.
     * Close Tab is disabled while the browser tries to close the window.
     * If the tab is still open after three seconds, that button is removed
     * and the page says it could not close.
     */
    public static function exitPlusLeftCourse() {
        if ( ! self::plusLeftCourseApplies() ) {
            return;
        }
        $response = new Response(self::plusLeftCourseHtml(), 403);
        $response->headers->set('Content-Type', 'text/html; charset=UTF-8');
        $response->send();
        exit;
    }

    /**
     * Course id stored on the Plus launch row, or 0.
     */
    private static function plusLaunchContextId() {
        $ltiKey = defined('TSUGI_SESSION_LTI') ? TSUGI_SESSION_LTI : 'lti';
        if ( ! isset($_SESSION[$ltiKey]) || ! is_array($_SESSION[$ltiKey]) ) {
            return 0;
        }
        return (int) ($_SESSION[$ltiKey]['context_id'] ?? 0);
    }

    /**
     * Course title stored on the Plus launch row, or an empty string.
     */
    private static function plusLaunchContextTitle() {
        $ltiKey = defined('TSUGI_SESSION_LTI') ? TSUGI_SESSION_LTI : 'lti';
        if ( ! isset($_SESSION[$ltiKey]) || ! is_array($_SESSION[$ltiKey]) ) {
            return '';
        }
        $title = $_SESSION[$ltiKey]['context_title'] ?? '';
        return is_string($title) ? trim($title) : '';
    }

    /**
     * @return string
     */
    protected static function plusLeftCourseHtml() {
        $title = self::plusLaunchContextTitle();
        $contextId = self::plusLaunchContextId();
        if ( $title !== '' ) {
            $paragraph = str_replace(
                '%s',
                $title,
                __('You are currently logged into a single course titled %s. This URL does not serve that course.')
            );
        } else {
            $paragraph = __('You are currently logged into a single course. This URL does not serve that course.');
        }
        $courseUrl = $contextId > 0 ? Courses::courseUrlPrefix($contextId) : '';
        $logoutUrl = self::plusLogoutUrl();

        $inner = '<main class="container" id="main-content">';
        $inner .= '<h1>'.htmlspecialchars(__('This session is a direct launch')).'</h1>';
        $inner .= '<p>'.htmlspecialchars($paragraph).'</p>';
        $inner .= '<p id="course-switch-actions">';
        if ( $courseUrl !== '' ) {
            $inner .= '<a class="btn btn-primary" id="course-plus-return" href="'
                .htmlspecialchars($courseUrl).'">'
                .htmlspecialchars(__('Go back to course')).'</a> ';
        }
        if ( $logoutUrl !== '' ) {
            $inner .= '<a class="btn btn-default" id="course-plus-logout" href="'
                .htmlspecialchars($logoutUrl).'">'
                .htmlspecialchars(__('Log out')).'</a> ';
        }
        $inner .= '<button type="button" class="btn btn-default" id="course-switch-close">'
            .'<span id="course-plus-close-spin" style="display:none" aria-hidden="true">'
            .'<i class="fa fa-spinner fa-spin"></i> </span>'
            .htmlspecialchars(__('Close Tab')).'</button>';
        $inner .= '</p>';
        $inner .= '<div id="course-plus-close-failed" class="alert alert-warning" role="alert" style="display:none">'
            .htmlspecialchars(__('Could not close this browser tab.')).'</div>';
        $inner .= '<script>
(function () {
  var closeBtn = document.getElementById("course-switch-close");
  if (!closeBtn) return;
  closeBtn.onclick = function () {
    if (closeBtn.disabled) return;
    closeBtn.disabled = true;
    var spin = document.getElementById("course-plus-close-spin");
    if (spin) spin.style.display = "inline";
    window.close();
    setTimeout(function () {
      if (window.closed) return;
      closeBtn.style.display = "none";
      var note = document.getElementById("course-plus-close-failed");
      if (note) note.style.display = "block";
    }, 3000);
  };
})();
</script>';
        $inner .= '</main>';
        return self::wrapLeaveHtml($inner, __('This session is a direct launch'));
    }

    /**
     * Site logout for the Plus leave page.
     */
    private static function plusLogoutUrl() {
        global $CFG;
        if ( ! isset($CFG) || ! is_object($CFG) ) {
            return '';
        }
        $home = '';
        if ( isset($CFG->apphome) && is_string($CFG->apphome) && $CFG->apphome !== '' ) {
            $home = rtrim($CFG->apphome, '/');
        } else if ( isset($CFG->wwwroot) && is_string($CFG->wwwroot) ) {
            $home = rtrim($CFG->wwwroot, '/');
        }
        if ( $home === '' ) {
            return '';
        }
        return $home.'/logout';
    }

    /**
     * Error page with Close Tab and Continue.
     *
     * Continue starts at the app home. The page script points it at this
     * tab's launch return when session storage has one.
     *
     * @param array{title: string, paragraphs: array<int, string>, home: string} $copy
     * @return string
     */
    protected static function renderLeavePage(array $copy) {
        global $OUTPUT;

        $inner = '<main class="container" id="main-content">';
        $inner .= '<h1>'.htmlspecialchars($copy['title']).'</h1>';
        foreach ( $copy['paragraphs'] as $paragraph ) {
            $inner .= '<p>'.htmlspecialchars($paragraph).'</p>';
        }
        $continueHidden = ($copy['home'] === '') ? ' style="display:none"' : '';
        $inner .= '<p id="course-switch-actions">';
        $inner .= '<button type="button" class="btn btn-default" id="course-switch-close">'
            .htmlspecialchars(__('Close Tab')).'</button> ';
        $inner .= '<a class="btn btn-primary" id="course-switch-home" href="'.htmlspecialchars($copy['home']).'"'.$continueHidden.'>'
            .htmlspecialchars(__('Continue')).'</a>';
        $inner .= '</p>';
        $detail = isset($copy['paragraphs'][0]) ? $copy['paragraphs'][0] : $copy['title'];
        $inner .= self::leavePageReturnScript($detail);
        $inner .= '</main>';
        return self::wrapLeaveHtml($inner, $copy['title']);
    }

    /**
     * @param string $inner
     * @param string $title
     * @return string
     */
    private static function wrapLeaveHtml($inner, $title) {
        global $OUTPUT;

        if ( isset($OUTPUT) && is_object($OUTPUT) && method_exists($OUTPUT, 'header') ) {
            $was = $OUTPUT->buffer;
            $OUTPUT->buffer = true;
            try {
                $html = $OUTPUT->header();
                $html .= $OUTPUT->bodyStart(false);
                $html .= $OUTPUT->topNav();
                $html .= $inner;
                $html .= $OUTPUT->footer();
                $OUTPUT->buffer = $was;
                if ( is_string($html) && $html !== '' ) {
                    return $html;
                }
            } catch ( \Throwable $e ) {
                $OUTPUT->buffer = $was;
            }
        }

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><title>'
            .htmlspecialchars($title).'</title></head><body>'.$inner.'</body></html>';
    }

    /**
     * Point Continue at this tab's launch return before footer scripts
     * replace TSUGI_SESSION_DATA with the current page.
     *
     * Same read and preference as Output::htmlError: error return, then return URL.
     *
     * @param string $detail
     * @return string
     */
    protected static function leavePageReturnScript($detail) {
        $detail = is_string($detail) ? $detail : '';
        $err = json_encode($detail);
        return '<script>
(function () {
  var closeBtn = document.getElementById("course-switch-close");
  if (closeBtn) {
    closeBtn.onclick = function () {
      if (typeof window_close === "function") window_close();
      else window.close();
    };
  }
  var link = document.getElementById("course-switch-home");
  if (!link) return;
  var sess = null;
  try {
    if (window.sessionStorage) {
      var stored = window.sessionStorage.getItem("TSUGI_SESSION_DATA");
      if (stored && typeof stored === "string") {
        var parsed = JSON.parse(stored);
        if (parsed && typeof parsed === "object" && !Array.isArray(parsed)) sess = parsed;
      }
    }
  } catch (e) {
    sess = null;
  }
  var ltiErrorReturn = sess && sess.launch_presentation_error_return_url ? sess.launch_presentation_error_return_url : null;
  var ltiReturn = sess && sess.launch_presentation_return_url ? sess.launch_presentation_return_url : null;
  var ltiUrl = (ltiErrorReturn && ltiErrorReturn.length > 0) ? ltiErrorReturn : ltiReturn;
  if (!ltiUrl || typeof ltiUrl !== "string" || !/^https?:\\/\\//i.test(ltiUrl)) {
    return;
  }
  var errMsg = '.$err.';
  link.href = ltiUrl + (ltiUrl.indexOf("?") >= 0 ? "&" : "?") + "lti_errormsg=" + encodeURIComponent(errMsg);
  link.style.display = "";
})();
</script>';
    }
}
