<?php

namespace Tsugi\Mcp;

use Tsugi\Core\LTIX;

/**
 * Courses a user has chosen to share with MCP.
 *
 * The bearer token does not carry this list. A row here is the permission.
 */
class Access {

    public static function isShared(int $userId, int $contextId) {
        if ( $userId < 1 || $contextId < 1 ) {
            return false;
        }
        $row = self::row(
            "SELECT mcp_access_id FROM {$GLOBALS['CFG']->dbprefix}lti_mcp_access
             WHERE user_id = :UID AND context_id = :CID",
            array(':UID' => $userId, ':CID' => $contextId)
        );
        return is_array($row);
    }

    /**
     * Record permission for a user who still belongs to the course.
     */
    public static function grant(int $userId, int $contextId, int $keyId) {
        if ( ! self::member($userId, $contextId, $keyId) ) {
            return false;
        }
        if ( self::isShared($userId, $contextId) ) {
            return true;
        }
        global $CFG, $PDOX;
        $PDOX = LTIX::getConnection();
        $PDOX->queryDie(
            "INSERT INTO {$CFG->dbprefix}lti_mcp_access (user_id, context_id) VALUES (:UID, :CID)",
            array(':UID' => $userId, ':CID' => $contextId)
        );
        return true;
    }

    public static function revoke(int $userId, int $contextId) {
        if ( $userId < 1 || $contextId < 1 ) {
            return;
        }
        global $CFG, $PDOX;
        $PDOX = LTIX::getConnection();
        $PDOX->queryDie(
            "DELETE FROM {$CFG->dbprefix}lti_mcp_access WHERE user_id = :UID AND context_id = :CID",
            array(':UID' => $userId, ':CID' => $contextId)
        );
    }

    /**
     * One shared course this user still belongs to, or null.
     *
     * @return array{context_id: int, title: string}|null
     */
    public static function sharedCourse(int $userId, int $keyId, int $contextId) {
        if ( $userId < 1 || $keyId < 1 || $contextId < 1 ) {
            return null;
        }
        global $CFG, $PDOX;
        $PDOX = LTIX::getConnection();
        $p = $CFG->dbprefix;
        $row = $PDOX->rowDie(
            "SELECT c.context_id, c.title
             FROM {$p}lti_mcp_access AS a
             JOIN {$p}lti_context AS c
               ON c.context_id = a.context_id AND c.deleted = 0 AND c.key_id = :KID
             JOIN {$p}lti_membership AS m
               ON m.user_id = a.user_id AND m.context_id = c.context_id AND m.deleted = 0
             WHERE a.user_id = :UID AND c.context_id = :CID",
            array(':UID' => $userId, ':KID' => $keyId, ':CID' => $contextId)
        );
        return self::courseRow($row);
    }

    /**
     * Courses this user has shared and still belongs to.
     *
     * @return list<array{context_id: int, title: string}>
     */
    public static function courses(int $userId, int $keyId) {
        if ( $userId < 1 || $keyId < 1 ) {
            return array();
        }
        global $CFG, $PDOX;
        $PDOX = LTIX::getConnection();
        $p = $CFG->dbprefix;
        $rows = $PDOX->allRowsDie(
            "SELECT c.context_id, c.title
             FROM {$p}lti_mcp_access AS a
             JOIN {$p}lti_context AS c
               ON c.context_id = a.context_id AND c.deleted = 0 AND c.key_id = :KID
             JOIN {$p}lti_membership AS m
               ON m.user_id = a.user_id AND m.context_id = c.context_id AND m.deleted = 0
             WHERE a.user_id = :UID
             ORDER BY c.context_id",
            array(':UID' => $userId, ':KID' => $keyId)
        );
        if ( ! is_array($rows) ) {
            return array();
        }
        $courses = array();
        foreach ( $rows as $row ) {
            if ( ! is_array($row) ) {
                continue;
            }
            $course = self::courseRow($row);
            if ( $course !== null ) {
                $courses[] = $course;
            }
        }
        return $courses;
    }

    /**
     * @param mixed $row
     * @return array{context_id: int, title: string}|null
     */
    private static function courseRow($row) {
        if ( ! is_array($row) ) {
            return null;
        }
        $contextId = (int) ($row['context_id'] ?? 0);
        if ( $contextId < 1 ) {
            return null;
        }
        $title = is_string($row['title'] ?? null) ? trim($row['title']) : '';
        if ( $title === '' ) {
            $title = 'Context ' . $contextId;
        }
        return array(
            'context_id' => $contextId,
            'title' => $title,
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

    private static function member(int $userId, int $contextId, int $keyId) {
        if ( $userId < 1 || $contextId < 1 || $keyId < 1 ) {
            return false;
        }
        global $CFG;
        $p = $CFG->dbprefix;
        $row = self::row(
            "SELECT m.membership_id
             FROM {$p}lti_membership AS m
             JOIN {$p}lti_user AS u ON u.user_id = m.user_id
             JOIN {$p}lti_context AS c ON c.context_id = m.context_id
             JOIN {$p}lti_key AS k ON k.key_id = u.key_id
             WHERE m.user_id = :UID AND m.context_id = :CID AND m.deleted = 0
               AND u.deleted = 0 AND c.deleted = 0 AND k.deleted = 0
               AND u.key_id = :KID AND c.key_id = :KID",
            array(':UID' => $userId, ':CID' => $contextId, ':KID' => $keyId)
        );
        return is_array($row);
    }
}
