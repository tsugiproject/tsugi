<?php

namespace Tsugi\Mcp;

use Tsugi\Core\LTIX;

/**
 * The current MCP bearer token for one user.
 *
 * One row in lti_mcp_token. The PHP session does not hold the token.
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
        if ( ! is_string($token) || $token === '' || strlen($token) > 8192 || ! is_numeric($exp) ) {
            self::deleteObserved($userId, $token, $exp);
            return null;
        }
        $expiresAt = (int) $exp;
        if ( $expiresAt <= time() ) {
            self::deleteObserved($userId, $token, $expiresAt);
            return null;
        }
        return array(
            'token' => $token,
            'expires_at' => $expiresAt,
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
