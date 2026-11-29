<?php

namespace Tsugi\Mcp;

use Tsugi\Core\LTIX;
use Tsugi\Core\ReqScope;

/**
 * The student and course an MCP request is allowed to see.
 *
 * Issuing reads the launch already stored by LTIX::requireData().
 * Authenticating reads the Authorization bearer token and the database.
 * Neither path reads a user id, course id, or tenant id from the request.
 */
class Identity {

    /** @var self|null */
    private static $current = null;

    /**
     * @param string $sessionType ReqScope::SESSION_GOOGLE, SESSION_PLUS, or SESSION_LTI
     */
    public function __construct(
        public readonly string $sessionType,
        public readonly int $userId,
        public readonly string $displayname,
        public readonly int $contextId,
        public readonly string $title,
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
     * A missing, expired, or altered token leaves the request anonymous.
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
                return;
            }
            self::$current = self::resolve(
                $claims['session_type'],
                $claims['user_id'],
                $claims['context_id'],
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
     *   context_id: int,
     *   title: string,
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
            'context_id' => $identity->contextId,
            'title' => $identity->title,
            'key_id' => $identity->keyId,
            'expires_at' => gmdate('Y-m-d\TH:i:s\Z', $identity->expiresAt),
        );
    }

    /**
     * The launch's student and course, ignoring request parameters.
     */
    public static function launchSubject() {
        if ( ! self::launchIsStudent() ) {
            return null;
        }
        // The launch is on ReqScope::current(), filled by LTIX::requireData().
        // The legacy readers prefer $_SESSION['id'] and can miss the course
        // on a cookieless tool session.
        $userId = ReqScope::loggedInUserId();
        $contextId = ReqScope::currentContextId();
        $keyId = ReqScope::keyId();
        $sessionType = self::launchSessionType();
        if ( $userId < 1 || $contextId < 1 || $sessionType === null ) {
            return null;
        }
        return self::resolve($sessionType, $userId, $contextId, $keyId, null, 0);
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
     * Sign a token for launchSubject(). Null when the launch cannot have one.
     *
     * @return array{token: non-empty-string, expires_at: int}|null
     */
    public static function issueFromLaunch() {
        $subject = self::launchSubject();
        if ( ! $subject instanceof self ) {
            return null;
        }
        $deployment = self::deploymentFor($subject->keyId);
        if ( $deployment === null ) {
            return null;
        }
        $now = time();
        $token = Token::issue(
            $subject->sessionType,
            $subject->userId,
            $subject->contextId,
            $subject->keyId,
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
     * Load the user and course named by a trusted id set.
     *
     * $expectedDeployment null skips the deployment compare (launch preview).
     * A string, including "", must match lti_key.deploy_key.
     */
    private static function resolve(
        string $sessionType,
        int $userId,
        int $contextId,
        int $keyId,
        ?string $expectedDeployment,
        int $expiresAt
    ) {
        global $CFG, $PDOX;
        if ( $userId < 1 || $contextId < 1 || $keyId < 0 ) {
            return null;
        }
        if ( $sessionType !== ReqScope::SESSION_GOOGLE
            && $sessionType !== ReqScope::SESSION_PLUS
            && $sessionType !== ReqScope::SESSION_LTI ) {
            return null;
        }
        $PDOX = LTIX::getConnection();
        $p = $CFG->dbprefix;
        $row = $PDOX->rowDie(
            "SELECT u.user_id, u.displayname, u.key_id, u.deleted AS user_deleted,
                    c.context_id, c.title, c.key_id AS context_key_id, c.deleted AS context_deleted,
                    k.key_key, k.deploy_key, k.deleted AS key_deleted,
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
        $keyId = $rowKey;
        if ( empty($row['membership_id']) ) {
            return null;
        }
        $keyKey = is_string($row['key_key'] ?? null) ? $row['key_key'] : '';
        if ( ! self::keyMatchesSession($sessionType, $keyKey) ) {
            return null;
        }
        $deployment = is_string($row['deploy_key'] ?? null) ? $row['deploy_key'] : '';
        if ( $expectedDeployment !== null && ! hash_equals($expectedDeployment, $deployment) ) {
            return null;
        }
        $displayname = is_string($row['displayname'] ?? null) ? trim($row['displayname']) : '';
        if ( $displayname === '' ) {
            $displayname = 'User ' . $userId;
        }
        $title = is_string($row['title'] ?? null) ? trim($row['title']) : '';
        if ( $title === '' ) {
            $title = 'Context ' . $contextId;
        }
        return new self($sessionType, $userId, $displayname, $contextId, $title, $keyId, $expiresAt);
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

    private static function keyMatchesSession(string $sessionType, string $keyKey) {
        if ( $sessionType === ReqScope::SESSION_GOOGLE ) {
            return $keyKey === ReqScope::GOOGLE_KEY;
        }
        if ( $sessionType === ReqScope::SESSION_LTI ) {
            // LTI 1.3 keys often have no consumer key. They are still not the Google login.
            return $keyKey !== ReqScope::GOOGLE_KEY;
        }
        return true;
    }
}
