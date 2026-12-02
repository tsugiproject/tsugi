<?php

namespace Tsugi\Mcp;

use Tsugi\Core\LTIX;

/**
 * The current MCP bearer token for one user.
 *
 * One row in lti_mcp_token. The PHP session does not hold the token.
 * An expired secret is cleared as soon as this class sees it. expires_at
 * stays so the student page can say when the token expired.
 */
class StoredToken {

    /**
     * The presented bearer token is the current row for this user.
     *
     * Delete removes the row. Generate replaces it. Either one rejects
     * the previous token on the next call.
     */
    public static function accepts(
        int $userId,
        #[\SensitiveParameter]
        string $jwt
    ) {
        if ( $userId < 1 || $jwt === '' ) {
            return false;
        }
        $stored = self::current($userId);
        if ( $stored === null ) {
            return false;
        }
        $token = $stored['token'];
        if ( strlen($token) !== strlen($jwt) ) {
            return false;
        }
        return hash_equals($token, $jwt);
    }

    /**
     * @return array{token: string, expires_at: int}|null
     */
    public static function current(int $userId) {
        if ( $userId < 1 ) {
            return null;
        }
        global $CFG;
        $row = self::row(
            "SELECT token, expires_at FROM {$CFG->dbprefix}lti_mcp_token WHERE user_id = :UID",
            array(':UID' => $userId)
        );
        if ( $row === null ) {
            return null;
        }
        $token = $row['token'] ?? null;
        $exp = $row['expires_at'] ?? null;
        if ( ! is_string($token) || strlen($token) > 8192 || ! is_numeric($exp) ) {
            self::deleteObserved($userId, $token, $exp);
            return null;
        }
        $expiresAt = (int) $exp;
        if ( $expiresAt < 1 ) {
            self::deleteObserved($userId, $token, $expiresAt);
            return null;
        }
        if ( $token === '' ) {
            return null;
        }
        if ( $expiresAt <= time() ) {
            self::clearExpired($userId, $token, $expiresAt);
            return null;
        }
        return array(
            'token' => $token,
            'expires_at' => $expiresAt,
        );
    }

    /**
     * When the stored secret expired, the calendar date to tell the student.
     *
     * A live token and a deleted row return null. Calling this clears an
     * expired secret before it reads the date.
     *
     * @return int|null Unix time the token expired
     */
    public static function expiredOn(int $userId) {
        if ( $userId < 1 ) {
            return null;
        }
        self::current($userId);
        global $CFG;
        $row = self::row(
            "SELECT token, expires_at FROM {$CFG->dbprefix}lti_mcp_token WHERE user_id = :UID",
            array(':UID' => $userId)
        );
        if ( $row === null ) {
            return null;
        }
        $token = $row['token'] ?? null;
        $exp = $row['expires_at'] ?? null;
        if ( ! is_string($token) || $token !== '' || ! is_numeric($exp) ) {
            return null;
        }
        $expiresAt = (int) $exp;
        if ( $expiresAt < 1 || $expiresAt > time() ) {
            return null;
        }
        return $expiresAt;
    }

    /**
     * Site-local calendar date for an expiry timestamp.
     */
    public static function expiredOnDate(int $expiresAt) {
        if ( $expiresAt < 1 ) {
            return '';
        }
        $text = date('F j, Y', $expiresAt);
        return is_string($text) ? $text : '';
    }

    /**
     * Remove the secret and keep expires_at. A newer token for this user stays.
     */
    public static function clearExpired(
        int $userId,
        #[\SensitiveParameter]
        string $jwt,
        int $expiresAt
    ) {
        if ( $userId < 1 || $jwt === '' || strlen($jwt) > 8192 || $expiresAt < 1 || $expiresAt > time() ) {
            return;
        }
        global $CFG, $PDOX;
        $PDOX = LTIX::getConnection();
        $PDOX->queryDie(
            "UPDATE {$CFG->dbprefix}lti_mcp_token
             SET token = ''
             WHERE user_id = :UID AND token = :TOK AND expires_at = :EXP",
            array(
                ':UID' => $userId,
                ':TOK' => $jwt,
                ':EXP' => $expiresAt,
            )
        );
    }

    public static function save(int $userId, string $token, int $expiresAt) {
        if ( $userId < 1 || $token === '' || strlen($token) > 8192 || $expiresAt < 1 ) {
            return false;
        }
        global $CFG, $PDOX;
        $PDOX = LTIX::getConnection();
        $PDOX->queryDie(
            "INSERT INTO {$CFG->dbprefix}lti_mcp_token (user_id, token, expires_at)
             VALUES (:UID, :TOK, :EXP)
             ON DUPLICATE KEY UPDATE token = VALUES(token), expires_at = VALUES(expires_at), created_at = CURRENT_TIMESTAMP",
            array(':UID' => $userId, ':TOK' => $token, ':EXP' => $expiresAt)
        );
        return true;
    }

    /**
     * Remove the row current() just read. A newer token for this user stays.
     *
     * @param mixed $token
     * @param mixed $expiresAt
     */
    private static function deleteObserved(int $userId, $token, $expiresAt) {
        if ( $userId < 1 ) {
            return;
        }
        global $CFG, $PDOX;
        $PDOX = LTIX::getConnection();
        $PDOX->queryDie(
            "DELETE FROM {$CFG->dbprefix}lti_mcp_token
             WHERE user_id = :UID AND token <=> :TOK AND expires_at <=> :EXP",
            array(
                ':UID' => $userId,
                ':TOK' => is_scalar($token) ? (string) $token : null,
                ':EXP' => is_numeric($expiresAt) ? (string) $expiresAt : null,
            )
        );
    }

    public static function delete(int $userId) {
        if ( $userId < 1 ) {
            return;
        }
        global $CFG, $PDOX;
        $PDOX = LTIX::getConnection();
        $PDOX->queryDie(
            "DELETE FROM {$CFG->dbprefix}lti_mcp_token WHERE user_id = :UID",
            array(':UID' => $userId)
        );
    }

    /**
     * @param array<string, int|string> $params
     * @return array<string, mixed>|null
     */
    private static function row(string $sql, array $params) {
        global $PDOX;
        $PDOX = LTIX::getConnection();
        $row = $PDOX->rowDie($sql, $params);
        return is_array($row) ? $row : null;
    }
}
