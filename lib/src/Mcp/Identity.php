<?php

namespace Tsugi\Mcp;

use Tsugi\Core\LTIX;
use Tsugi\Core\ReqScope;

/**
 * The user an MCP request is allowed to speak for.
 *
 * Issuing reads the launch already stored by the course page or the LTI tool.
 * Authenticating reads the Authorization bearer token and the database.
 * Neither path reads a user id or tenant id from the request.
 * Courses the user has shared are Tsugi\Mcp\Access, not claims in the token.
 */
class Identity {

    /** @var self|null */
    private static $current = null;

    /**
     * @param string $sessionType ReqScope::SESSION_GOOGLE or SESSION_LTI
     */
    public function __construct(
        public readonly string $sessionType,
        public readonly int $userId,
        public readonly string $displayname,
        public readonly int $keyId,
        public readonly int $expiresAt
    ) {
    }

    public static function current() {
        return self::$current;
    }

    /**
     * Header value, or an empty string. Never logged.
     */
    public static function authorizationHeader() {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
        if ( is_string($header) && $header !== '' ) {
            return $header;
        }
        if ( function_exists('apache_request_headers') ) {
            $headers = apache_request_headers();
            if ( is_array($headers) ) {
                foreach ( $headers as $name => $value ) {
                    if ( is_string($name) && strcasecmp($name, 'Authorization') === 0 && is_string($value) ) {
                        return $value;
                    }
                }
            }
        }
        return '';
    }

    /**
     * Establish the request identity from a bearer header.
     *
     * A missing, expired, altered, deleted, or replaced token leaves the request anonymous.
     * It does not fall back to a session or to any other user.
     */
    public static function authenticate(
        #[\SensitiveParameter]
        string $header
    ) {
        self::$current = null;
        $jwt = self::bearerToken($header);
        if ( $jwt === null ) {
            return;
        }
        try {
            $claims = Token::verify($jwt);
            if ( $claims === null ) {
                $expired = Token::expiredClaims($jwt);
                if ( is_array($expired) ) {
                    StoredToken::clearExpired($expired['user_id'], $jwt, $expired['expires_at']);
                }
                return;
            }
            if ( ! StoredToken::accepts($claims['user_id'], $jwt) ) {
                return;
            }
            self::$current = self::loadUser(
                $claims['session_type'],
                $claims['user_id'],
                $claims['key_id'],
                $claims['deployment'],
                $claims['expires_at']
            );
        } catch ( \Throwable ) {
            self::$current = null;
        }
    }

    /**
     * whoami payload, or null when this request has no authenticated identity.
     *
     * @return array{
     *   session_type: string,
     *   user_id: int,
     *   displayname: string,
     *   key_id: int,
     *   expires_at: string
     * }|null
     */
    public static function describe() {
        $identity = self::$current;
        if ( ! $identity instanceof self ) {
            return null;
        }
        return array(
            'session_type' => $identity->sessionType,
            'user_id' => $identity->userId,
            'displayname' => $identity->displayname,
            'key_id' => $identity->keyId,
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', $identity->expiresAt),
        );
    }

    /**
     * Courses this token's user has shared. Null when the request is anonymous.
     *
     * @return list<array{context_id: int, title: string}>|null
     */
    public static function courses() {
        $identity = self::$current;
        if ( ! $identity instanceof self ) {
            return null;
        }
        return Access::courses($identity->userId, $identity->keyId);
    }

    /**
     * Published pages in one shared course.
     *
     * Null when the request is anonymous. False when that course is not shared.
     *
     * @return array{context_id: int, title: string, pages: list<array<string, mixed>>}|false|null
     */
    public static function pages(int $contextId) {
        $course = self::sharedCourse($contextId);
        if ( ! is_array($course) ) {
            return $course;
        }
        return array(
            'context_id' => $course['context_id'],
            'title' => $course['title'],
            'pages' => CourseMaterial::pages($course['context_id']),
        );
    }

    /**
     * Files a student can open in one shared course, with text contents.
     *
     * Null when the request is anonymous. False when that course is not shared.
     *
     * @return array{context_id: int, title: string, files: list<array<string, mixed>>}|false|null
     */
    public static function files(int $contextId) {
        $course = self::sharedCourse($contextId);
        if ( ! is_array($course) ) {
            return $course;
        }
        return array(
            'context_id' => $course['context_id'],
            'title' => $course['title'],
            'files' => CourseMaterial::files($course['context_id']),
        );
    }

    /**
     * Student outline for one shared course.
     *
     * Null when the request is anonymous. False when that course is not shared.
     *
     * @return array{context_id: int, title: string, url: string|null, html: string}|false|null
     */
    public static function outline(int $contextId) {
        $identity = self::$current;
        $course = self::sharedCourse($contextId);
        if ( ! is_array($course) || ! $identity instanceof self ) {
            return $course;
        }
        $outline = CourseMaterial::outline($course['context_id'], $identity->userId);
        return array(
            'context_id' => $course['context_id'],
            'title' => $course['title'],
            'url' => $outline['url'],
            'html' => $outline['html'],
        );
    }

    /**
     * Calendar due-date list for one shared course.
     *
     * Null when the request is anonymous. False when that course is not shared.
     *
     * @return array{context_id: int, title: string, url: string|null, html: string}|false|null
     */
    public static function dueDates(int $contextId) {
        $identity = self::$current;
        $course = self::sharedCourse($contextId);
        if ( ! is_array($course) || ! $identity instanceof self ) {
            return $course;
        }
        $due = CourseMaterial::dueDates($course['context_id'], $identity->userId);
        return array(
            'context_id' => $course['context_id'],
            'title' => $course['title'],
            'url' => $due['url'],
            'html' => $due['html'],
        );
    }

    /**
     * The student standing in this course, and that course.
     *
     * Posted ids are ignored. Null when this launch cannot share or mint a token.
     *
     * @return array{
     *   session_type: string,
     *   user_id: int,
     *   displayname: string,
     *   key_id: int,
     *   context_id: int,
     *   title: string,
     *   shared: bool
     * }|null
     */
    public static function launchView() {
        if ( ! self::launchIsStudent() ) {
            return null;
        }
        $userId = ReqScope::loggedInUserId();
        $contextId = ReqScope::currentContextId();
        $keyId = ReqScope::keyId();
        $sessionType = self::launchSessionType();
        if ( $userId < 1 || $contextId < 1 || $sessionType === null ) {
            return null;
        }
        $visit = self::loadVisit($sessionType, $userId, $contextId, $keyId);
        if ( $visit === null ) {
            return null;
        }
        $visit['shared'] = Access::isShared($visit['user_id'], $visit['context_id']);
        return $visit;
    }

    /**
     * Sign a user token for launchView(). Null when this launch cannot have one.
     *
     * @return array{token: non-empty-string, expires_at: int}|null
     */
    public static function issueFromLaunch() {
        $view = self::launchView();
        if ( $view === null ) {
            return null;
        }
        $deployment = self::deploymentFor($view['key_id']);
        if ( $deployment === null ) {
            return null;
        }
        $now = time();
        $token = Token::issue(
            $view['session_type'],
            $view['user_id'],
            $view['key_id'],
            $deployment,
            $now
        );
        if ( ! is_string($token) || $token === '' ) {
            return null;
        }
        return array(
            'token' => $token,
            'expires_at' => $now + Token::TTL,
        );
    }

    /**
     * The shared course for this token, or null when anonymous, or false when not shared.
     *
     * @return array{context_id: int, title: string}|false|null
     */
    private static function sharedCourse(int $contextId) {
        $identity = self::$current;
        if ( ! $identity instanceof self ) {
            return null;
        }
        $course = Access::sharedCourse($identity->userId, $identity->keyId, $contextId);
        if ( $course === null ) {
            return false;
        }
        return $course;
    }

    /**
     * Share or stop sharing the course this launch is standing in.
     */
    public static function shareFromLaunch(bool $share) {
        $view = self::launchView();
        if ( $view === null ) {
            return false;
        }
        if ( $share ) {
            return Access::grant($view['user_id'], $view['context_id'], $view['key_id']);
        }
        Access::revoke($view['user_id'], $view['context_id']);
        return true;
    }

    public static function launchIsStudent() {
        global $USER;
        return is_object($USER) && empty($USER->instructor) && empty($USER->admin);
    }

    /**
     * @return non-empty-string|null
     */
    private static function bearerToken(
        #[\SensitiveParameter]
        string $header
    ) {
        $header = trim($header);
        if ( ! preg_match('/^Bearer[ \t]+(\S+)$/i', $header, $match) ) {
            return null;
        }
        $token = $match[1];
        if ( strlen($token) > 8192 || substr_count($token, '.') !== 2 ) {
            return null;
        }
        return $token;
    }

    /**
     * google, plus, or lti for this launch. Null when the launch has none.
     */
    private static function launchSessionType() {
        $sessionType = ReqScope::sessionType();
        if ( $sessionType === ReqScope::SESSION_GOOGLE
            || $sessionType === ReqScope::SESSION_PLUS
            || $sessionType === ReqScope::SESSION_LTI ) {
            return $sessionType;
        }
        $current = ReqScope::current();
        if ( $current && $current->origin === ReqScope::ORIGIN_LTI ) {
            return ReqScope::SESSION_LTI;
        }
        return null;
    }

    /**
     * google or lti for the user row. Plus uses google when the key is google.com.
     */
    private static function identityKind(string $sessionType, string $keyKey) {
        if ( $keyKey === ReqScope::GOOGLE_KEY ) {
            if ( $sessionType === ReqScope::SESSION_GOOGLE || $sessionType === ReqScope::SESSION_PLUS ) {
                return ReqScope::SESSION_GOOGLE;
            }
            return null;
        }
        if ( $sessionType === ReqScope::SESSION_LTI || $sessionType === ReqScope::SESSION_PLUS ) {
            return ReqScope::SESSION_LTI;
        }
        return null;
    }

    /**
     * @return self|null
     */
    private static function loadUser(
        string $sessionType,
        int $userId,
        int $keyId,
        ?string $expectedDeployment,
        int $expiresAt
    ) {
        global $CFG, $PDOX;
        if ( $userId < 1 || $keyId < 0 ) {
            return null;
        }
        if ( $sessionType !== ReqScope::SESSION_GOOGLE && $sessionType !== ReqScope::SESSION_LTI ) {
            return null;
        }
        $PDOX = LTIX::getConnection();
        $row = $PDOX->rowDie(
            "SELECT u.user_id, u.displayname, u.key_id, u.deleted AS user_deleted,
                    k.key_key, k.deploy_key, k.deleted AS key_deleted
             FROM {$CFG->dbprefix}lti_user AS u
             JOIN {$CFG->dbprefix}lti_key AS k ON k.key_id = u.key_id
             WHERE u.user_id = :UID",
            array(':UID' => $userId)
        );
        if ( ! is_array($row) ) {
            return null;
        }
        if ( (int) $row['user_deleted'] !== 0 || (int) $row['key_deleted'] !== 0 ) {
            return null;
        }
        $rowKey = (int) $row['key_id'];
        if ( $rowKey < 1 || ($keyId > 0 && $rowKey !== $keyId) ) {
            return null;
        }
        $keyKey = is_string($row['key_key'] ?? null) ? $row['key_key'] : '';
        if ( ! self::keyMatches($sessionType, $keyKey) ) {
            return null;
        }
        $deployment = is_string($row['deploy_key'] ?? null) ? $row['deploy_key'] : '';
        if ( $expectedDeployment !== null && ! hash_equals($expectedDeployment, $deployment) ) {
            return null;
        }
        return new self($sessionType, $userId, self::displayName($row, $userId), $rowKey, $expiresAt);
    }

    /**
     * @return array{
     *   session_type: string,
     *   user_id: int,
     *   displayname: string,
     *   key_id: int,
     *   context_id: int,
     *   title: string
     * }|null
     */
    private static function loadVisit(string $sessionType, int $userId, int $contextId, int $keyId) {
        global $CFG, $PDOX;
        $PDOX = LTIX::getConnection();
        $p = $CFG->dbprefix;
        $row = $PDOX->rowDie(
            "SELECT u.user_id, u.displayname, u.key_id, u.deleted AS user_deleted,
                    c.context_id, c.title, c.key_id AS context_key_id, c.deleted AS context_deleted,
                    k.key_key, k.deleted AS key_deleted,
                    m.membership_id
             FROM {$p}lti_user AS u
             JOIN {$p}lti_key AS k ON k.key_id = u.key_id
             JOIN {$p}lti_context AS c ON c.context_id = :CTX
             LEFT JOIN {$p}lti_membership AS m
               ON m.user_id = u.user_id AND m.context_id = c.context_id AND m.deleted = 0
             WHERE u.user_id = :UID",
            array(':CTX' => $contextId, ':UID' => $userId)
        );
        if ( ! is_array($row) ) {
            return null;
        }
        if ( (int) $row['user_deleted'] !== 0 || (int) $row['context_deleted'] !== 0 || (int) $row['key_deleted'] !== 0 ) {
            return null;
        }
        $rowKey = (int) $row['key_id'];
        if ( $rowKey < 1 || (int) $row['context_key_id'] !== $rowKey ) {
            return null;
        }
        if ( $keyId > 0 && $rowKey !== $keyId ) {
            return null;
        }
        if ( empty($row['membership_id']) ) {
            return null;
        }
        $keyKey = is_string($row['key_key'] ?? null) ? $row['key_key'] : '';
        $kind = self::identityKind($sessionType, $keyKey);
        if ( $kind === null ) {
            return null;
        }
        $title = is_string($row['title'] ?? null) ? trim($row['title']) : '';
        if ( $title === '' ) {
            $title = 'Context ' . $contextId;
        }
        return array(
            'session_type' => $kind,
            'user_id' => $userId,
            'displayname' => self::displayName($row, $userId),
            'key_id' => $rowKey,
            'context_id' => $contextId,
            'title' => $title,
        );
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function displayName(array $row, int $userId) {
        $displayname = is_string($row['displayname'] ?? null) ? trim($row['displayname']) : '';
        if ( $displayname === '' ) {
            return 'User ' . $userId;
        }
        return $displayname;
    }

    /**
     * @return string|null null when the key cannot be used
     */
    private static function deploymentFor(int $keyId) {
        global $CFG, $PDOX;
        $PDOX = LTIX::getConnection();
        $row = $PDOX->rowDie(
            "SELECT deploy_key, deleted FROM {$CFG->dbprefix}lti_key WHERE key_id = :KID",
            array(':KID' => $keyId)
        );
        if ( ! is_array($row) || (int) ($row['deleted'] ?? 1) !== 0 ) {
            return null;
        }
        return is_string($row['deploy_key'] ?? null) ? $row['deploy_key'] : '';
    }

    private static function keyMatches(string $sessionType, string $keyKey) {
        if ( $sessionType === ReqScope::SESSION_GOOGLE ) {
            return $keyKey === ReqScope::GOOGLE_KEY;
        }
        return $keyKey !== ReqScope::GOOGLE_KEY;
    }
}
