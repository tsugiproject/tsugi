<?php

namespace Tsugi\Mcp;

use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Tsugi\Core\ReqScope;

/**
 * Signed bearer token for the public MCP endpoint.
 *
 * HS256 via firebase/php-jwt, the same library that signs OIDC state.
 * The key is $CFG->mcp_secret, not cookiesecret. The payload is readable
 * by the holder, so it carries ids only.
 *
 * The token names a user. It does not name a course. Which courses
 * that user has shared live in lti_mcp_access. jti is unused.
 * Identity accepts the token only when it is the current lti_mcp_token row.
 */
class Token {

    public const SCOPE = 'mcp:read';

    public const ALG = 'HS256';

    /** Seven days. A later grant cannot stretch this. */
    public const TTL = 604800;

    public const PLACEHOLDER = 'warning:please-change-mcp-secret';

    /**
     * @return non-empty-string|null
     */
    public static function secret() {
        global $CFG;
        if ( ! isset($CFG) || ! is_object($CFG) ) {
            return null;
        }
        $secret = $CFG->mcp_secret ?? '';
        if ( ! is_string($secret) ) {
            return null;
        }
        $secret = trim($secret);
        if ( strlen($secret) < 32 || str_starts_with($secret, 'warning:') ) {
            return null;
        }
        $cookie = $CFG->cookiesecret ?? '';
        if ( is_string($cookie) && $cookie !== '' && hash_equals($cookie, $secret) ) {
            return null;
        }
        return $secret;
    }

    public static function issuer() {
        global $CFG;
        if ( ! isset($CFG) || ! is_object($CFG) || ! is_string($CFG->wwwroot ?? null) ) {
            return '';
        }
        return rtrim($CFG->wwwroot, '/');
    }

    public static function audience() {
        $issuer = self::issuer();
        if ( $issuer === '' ) {
            return '';
        }
        return $issuer . '/mcp';
    }

    /**
     * Sign a token for a user this server already checked.
     *
     * $sessionType is ReqScope::SESSION_GOOGLE or SESSION_LTI.
     * A Plus visit uses SESSION_GOOGLE when the user is the Google login.
     *
     * @return non-empty-string|null
     */
    public static function issue(
        string $sessionType,
        int $userId,
        int $keyId,
        string $deployment,
        ?int $now = null
    ) {
        $secret = self::secret();
        $issuer = self::issuer();
        $audience = self::audience();
        if ( $secret === null || $issuer === '' || $audience === '' ) {
            return null;
        }
        if ( ! self::sessionTypeOk($sessionType) || $userId < 1 || $keyId < 1 ) {
            return null;
        }
        $now = $now ?? time();
        if ( $now < 1 ) {
            return null;
        }
        try {
            $jti = bin2hex(random_bytes(16));
        } catch ( \Throwable ) {
            return null;
        }
        $claims = array(
            'jti' => $jti,
            'idt' => $sessionType,
            'uid' => $userId,
            'kid' => $keyId,
            'dep' => $deployment,
            'iss' => $issuer,
            'aud' => $audience,
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + self::TTL,
            'scope' => self::SCOPE,
        );
        try {
            return JWT::encode($claims, $secret, self::ALG);
        } catch ( \Throwable ) {
            return null;
        }
    }

    /**
     * Verify signature, algorithm, issuer, audience, scope, and lifetime.
     *
     * Returns null on every failure, including expiry. Does not look up the user.
     *
     * A token that still carries a course id is rejected.
     *
     * @return array{
     *   jti: string,
     *   session_type: string,
     *   user_id: int,
     *   key_id: int,
     *   deployment: string,
     *   expires_at: int
     * }|null
     */
    public static function verify(
        #[\SensitiveParameter]
        string $jwt,
        ?int $now = null
    ) {
        $read = self::read($jwt, $now);
        if ( $read === null || $read['expired'] ) {
            return null;
        }
        return $read['claims'];
    }

    /**
     * A signature-valid token that is past exp.
     *
     * The other checks match verify(). A bad signature, a bad claim, or a
     * token that is still in date returns null. Does not look up the user.
     *
     * @return array{
     *   jti: string,
     *   session_type: string,
     *   user_id: int,
     *   key_id: int,
     *   deployment: string,
     *   expires_at: int
     * }|null
     */
    public static function expiredClaims(
        #[\SensitiveParameter]
        string $jwt,
        ?int $now = null
    ) {
        $read = self::read($jwt, $now);
        if ( $read === null || ! $read['expired'] ) {
            return null;
        }
        return $read['claims'];
    }

    /**
     * @return array{
     *   expired: bool,
     *   claims: array{
     *     jti: string,
     *     session_type: string,
     *     user_id: int,
     *     key_id: int,
     *     deployment: string,
     *     expires_at: int
     *   }
     * }|null
     */
    private static function read(
        #[\SensitiveParameter]
        string $jwt,
        ?int $now = null
    ) {
        $secret = self::secret();
        $issuer = self::issuer();
        $audience = self::audience();
        if ( $secret === null || $issuer === '' || $audience === '' ) {
            return null;
        }
        if ( $jwt === '' || strlen($jwt) > 8192 || substr_count($jwt, '.') !== 2 ) {
            return null;
        }
        $now = $now ?? time();
        if ( $now < 1 ) {
            return null;
        }
        $previous = JWT::$timestamp;
        JWT::$timestamp = $now;
        $expired = false;
        try {
            $payload = JWT::decode($jwt, new Key($secret, self::ALG));
        } catch ( ExpiredException $ex ) {
            $payload = $ex->getPayload();
            $expired = true;
        } catch ( \Throwable ) {
            return null;
        } finally {
            JWT::$timestamp = $previous;
        }
        if ( ! is_object($payload) ) {
            return null;
        }
        $sessionType = $payload->idt ?? null;
        $jti = $payload->jti ?? null;
        $scope = $payload->scope ?? null;
        $aud = $payload->aud ?? null;
        $iss = $payload->iss ?? null;
        $dep = $payload->dep ?? null;
        if ( ! is_string($sessionType) || ! self::sessionTypeOk($sessionType) ) {
            return null;
        }
        if ( ! is_string($jti) || ! preg_match('/^[0-9a-f]{32}$/', $jti) ) {
            return null;
        }
        if ( ! is_string($scope) || ! hash_equals(self::SCOPE, $scope) ) {
            return null;
        }
        if ( ! is_string($iss) || ! hash_equals($issuer, $iss) ) {
            return null;
        }
        if ( ! is_string($aud) || ! hash_equals($audience, $aud) ) {
            return null;
        }
        if ( ! is_string($dep) ) {
            return null;
        }
        if ( isset($payload->ctx) ) {
            return null;
        }
        if ( ! isset($payload->iat, $payload->exp, $payload->uid, $payload->kid) ) {
            return null;
        }
        if ( ! is_numeric($payload->iat) || ! is_numeric($payload->exp) ) {
            return null;
        }
        $iat = (int) $payload->iat;
        $exp = (int) $payload->exp;
        if ( $exp <= $iat || ($exp - $iat) > self::TTL ) {
            return null;
        }
        $userId = self::positiveInt($payload->uid);
        $keyId = self::positiveInt($payload->kid);
        if ( $userId === null || $keyId === null ) {
            return null;
        }
        if ( $exp <= $now ) {
            $expired = true;
        }
        return array(
            'expired' => $expired,
            'claims' => array(
                'jti' => $jti,
                'session_type' => $sessionType,
                'user_id' => $userId,
                'key_id' => $keyId,
                'deployment' => $dep,
                'expires_at' => $exp,
            ),
        );
    }

    /**
     * @return int|null
     */
    private static function positiveInt($value) {
        if ( is_int($value) ) {
            return $value > 0 ? $value : null;
        }
        if ( is_string($value) && preg_match('/^[1-9][0-9]*$/', $value) ) {
            $number = (int) $value;
            return $number > 0 ? $number : null;
        }
        if ( is_float($value) && $value > 0 && floor($value) === $value ) {
            return (int) $value;
        }
        return null;
    }

    private static function sessionTypeOk(string $sessionType) {
        return $sessionType === ReqScope::SESSION_GOOGLE
            || $sessionType === ReqScope::SESSION_LTI;
    }
}
