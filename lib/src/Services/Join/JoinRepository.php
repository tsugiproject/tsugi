<?php

namespace Tsugi\Services\Join;

use Tsugi\Core\LTIX;
use Tsugi\Services\Catalog\CatalogRepository;

/**
 * Course join PIN, token, and expiry. One row per course.
 */
class JoinRepository {

    const TOKEN_LEN = 32;
    const PIN_MIN = 4;
    const PIN_MAX = 16;
    const MAX_DAYS = 7;

    /**
     * True when lti_course_join exists and has the enabled switch.
     */
    public static function tableReady() {
        global $CFG, $PDOX;
        if ( $PDOX === null || $PDOX === false ) {
            $PDOX = LTIX::getConnection();
        }
        $table = $CFG->dbprefix.'lti_course_join';
        if ( $PDOX->metadata($table) === false ) {
            return false;
        }
        return $PDOX->columnExists('enabled', $table);
    }

    /**
     * Public join URL for a token. Empty when the token is missing.
     *
     * @param mixed $token
     * @return string
     */
    public static function joinUrl($token) {
        global $CFG;
        $token = self::normalizeToken($token);
        if ( $token === '' ) {
            return '';
        }
        $base = '';
        if ( isset($CFG) && is_object($CFG) ) {
            if ( isset($CFG->apphome) && is_string($CFG->apphome) && $CFG->apphome ) {
                $base = rtrim($CFG->apphome, '/');
            } else if ( isset($CFG->wwwroot) ) {
                $base = rtrim((string) $CFG->wwwroot, '/');
            }
        }
        return $base.'/join/'.$token;
    }

    /**
     * Load or create the join row for this course.
     * A new row starts closed. Save, Extend, or Turn on opens joining.
     *
     * @param mixed $context_id
     * @return array<string,mixed>|null
     */
    public static function ensureForContext($context_id) {
        $cid = (int) $context_id;
        if ( $cid < 1 || ! self::tableReady() ) {
            return null;
        }
        $row = self::loadByContext($cid);
        if ( is_array($row) ) {
            return $row;
        }
        return self::insertForContext($cid);
    }

    /**
     * @param mixed $context_id
     * @return array<string,mixed>|null
     */
    public static function loadByContext($context_id) {
        global $CFG, $PDOX;
        $cid = (int) $context_id;
        if ( $cid < 1 || ! self::tableReady() ) {
            return null;
        }
        LTIX::getConnection();
        $row = $PDOX->rowDie(
            "SELECT J.join_id, J.context_id, J.token, J.pin, J.expires_at, J.enabled,
                    (J.enabled = 1 AND J.expires_at >= NOW()) AS join_open,
                    (J.expires_at >= NOW()) AS join_unexpired,
                    C.title AS course_title
             FROM {$CFG->dbprefix}lti_course_join AS J
             JOIN {$CFG->dbprefix}lti_context AS C ON C.context_id = J.context_id
             WHERE J.context_id = :CID
               AND (C.deleted IS NULL OR C.deleted = 0)",
            array(':CID' => $cid)
        );
        return is_array($row) ? $row : null;
    }

    /**
     * @param mixed $token
     * @return array<string,mixed>|null
     */
    public static function loadByToken($token) {
        global $CFG, $PDOX;
        $token = self::normalizeToken($token);
        if ( $token === '' || ! self::tableReady() ) {
            return null;
        }
        LTIX::getConnection();
        $row = $PDOX->rowDie(
            "SELECT J.join_id, J.context_id, J.token, J.pin, J.expires_at, J.enabled,
                    (J.enabled = 1 AND J.expires_at >= NOW()) AS join_open,
                    (J.expires_at >= NOW()) AS join_unexpired,
                    C.title AS course_title
             FROM {$CFG->dbprefix}lti_course_join AS J
             JOIN {$CFG->dbprefix}lti_context AS C ON C.context_id = J.context_id
             WHERE J.token = :TOK
               AND (C.deleted IS NULL OR C.deleted = 0)",
            array(':TOK' => $token)
        );
        return is_array($row) ? $row : null;
    }

    /**
     * Save a teacher PIN and expiry date for this course.
     *
     * @param mixed $context_id
     * @param mixed $pin
     * @param mixed $expires_date Y-m-d
     * @return array{ok:true}|array{ok:false,error:string}
     */
    public static function save($context_id, $pin, $expires_date) {
        $pin = self::normalizePin($pin);
        if ( $pin === false ) {
            return array('ok' => false, 'error' => 'PIN must be 4 to 16 letters or digits.');
        }
        if ( ! self::dateInWindow($expires_date) ) {
            return array('ok' => false, 'error' => 'Expiration must be today through 7 days from now.');
        }
        $row = self::ensureForContext($context_id);
        if ( ! is_array($row) ) {
            return array('ok' => false, 'error' => 'Join table is missing. Run Upgrade Database.');
        }
        return self::writePinDate((int) $row['context_id'], $pin, trim((string) $expires_date));
    }

    /**
     * Push expiry to 7 days from now. PIN stays the same.
     *
     * @param mixed $context_id
     * @return array{ok:true}|array{ok:false,error:string}
     */
    public static function extend($context_id) {
        $row = self::ensureForContext($context_id);
        if ( ! is_array($row) ) {
            return array('ok' => false, 'error' => 'Join table is missing. Run Upgrade Database.');
        }
        return self::writeExtend((int) $row['context_id']);
    }

    /**
     * Stop admitting students now. PIN, URL, and expiry stay as stored.
     *
     * @param mixed $context_id
     * @return array{ok:true}|array{ok:false,error:string}
     */
    public static function close($context_id) {
        $row = self::ensureForContext($context_id);
        if ( ! is_array($row) ) {
            return array('ok' => false, 'error' => 'Join table is missing. Run Upgrade Database.');
        }
        return self::writeEnabled((int) $row['context_id'], 0);
    }

    /**
     * Admit students again. An expired PIN is extended for one week.
     *
     * @param mixed $context_id
     * @return array{ok:true}|array{ok:false,error:string}
     */
    public static function open($context_id) {
        $row = self::ensureForContext($context_id);
        if ( ! is_array($row) ) {
            return array('ok' => false, 'error' => 'Join table is missing. Run Upgrade Database.');
        }
        if ( ! self::isUnexpired($row) ) {
            return self::writeExtend((int) $row['context_id']);
        }
        return self::writeEnabled((int) $row['context_id'], 1);
    }

    /**
     * True when this row can still admit a student.
     *
     * @param array<string,mixed>|null $row
     * @return bool
     */
    public static function isOpen($row) {
        if ( ! is_array($row) ) {
            return false;
        }
        if ( array_key_exists('join_open', $row) ) {
            return (int) $row['join_open'] === 1;
        }
        if ( ! self::isEnabled($row) ) {
            return false;
        }
        return self::isUnexpired($row);
    }

    /**
     * True when the instructor has joining switched on.
     *
     * @param array<string,mixed>|null $row
     * @return bool
     */
    public static function isEnabled($row) {
        if ( ! is_array($row) ) {
            return false;
        }
        if ( ! array_key_exists('enabled', $row) ) {
            return true;
        }
        return (int) $row['enabled'] === 1;
    }

    /**
     * True when expires_at is still in the future on the DB clock when known.
     *
     * @param array<string,mixed>|null $row
     * @return bool
     */
    public static function isUnexpired($row) {
        if ( ! is_array($row) ) {
            return false;
        }
        if ( array_key_exists('join_unexpired', $row) ) {
            return (int) $row['join_unexpired'] === 1;
        }
        if ( ! isset($row['expires_at']) ) {
            return false;
        }
        $expires = strtotime((string) $row['expires_at']);
        if ( $expires === false ) {
            return false;
        }
        return $expires >= time();
    }

    /**
     * Check the PIN for an open join row.
     *
     * @param array<string,mixed>|null $row
     * @param mixed $pin
     * @return bool
     */
    public static function pinMatches($row, $pin) {
        if ( ! is_array($row) || ! isset($row['pin']) ) {
            return false;
        }
        $given = self::normalizePin($pin);
        if ( $given === false ) {
            return false;
        }
        return hash_equals((string) $row['pin'], $given);
    }

    /**
     * Grant learner membership when the PIN is right and the join is open.
     *
     * @param mixed $token
     * @param mixed $pin
     * @param mixed $user_id
     * @return array{ok:true,context_id:int,already:bool}|array{ok:false,error:string}
     */
    public static function redeem($token, $pin, $user_id) {
        $uid = (int) $user_id;
        if ( $uid < 1 ) {
            return array('ok' => false, 'error' => 'Must be logged in.');
        }
        $row = self::loadByToken($token);
        if ( ! is_array($row) ) {
            return array('ok' => false, 'error' => 'That join link was not found.');
        }
        $cid = (int) $row['context_id'];
        $already = self::isActiveMember($cid, $uid);
        if ( $already ) {
            return array('ok' => true, 'context_id' => $cid, 'already' => true);
        }
        if ( ! self::isOpen($row) ) {
            return array('ok' => false, 'error' => 'Joining is closed. Ask the instructor to open it.');
        }
        if ( ! self::pinMatches($row, $pin) ) {
            return array('ok' => false, 'error' => 'That PIN is not correct.');
        }
        if ( ! self::admitLearner($cid, $uid) ) {
            return array('ok' => false, 'error' => 'Could not join that course.');
        }
        return array('ok' => true, 'context_id' => $cid, 'already' => false);
    }

    /**
     * True when this user has a current (not soft-deleted) membership.
     *
     * @param mixed $context_id
     * @param mixed $user_id
     * @return bool
     */
    public static function isActiveMember($context_id, $user_id) {
        global $CFG, $PDOX;

        $cid = (int) $context_id;
        $uid = (int) $user_id;
        if ( $cid < 1 || $uid < 1 ) {
            return false;
        }
        LTIX::getConnection();
        $row = $PDOX->rowDie(
            "SELECT membership_id FROM {$CFG->dbprefix}lti_membership
             WHERE context_id = :CID AND user_id = :UID
               AND (deleted IS NULL OR deleted = 0)",
            array(':CID' => $cid, ':UID' => $uid)
        );
        return is_array($row) && isset($row['membership_id']);
    }

    /**
     * Pull a 32-character token out of a pasted URL or raw code.
     *
     * @param mixed $raw
     * @return string Empty when none found
     */
    public static function tokenFromInput($raw) {
        if ( ! is_string($raw) ) {
            return '';
        }
        $raw = trim($raw);
        $direct = self::normalizeToken($raw);
        if ( $direct !== '' ) {
            return $direct;
        }
        if ( preg_match('#/join/([A-Fa-f0-9]{32})(?:/|$|\?)#', $raw, $m) ) {
            return strtolower($m[1]);
        }
        return '';
    }

    /**
     * @param mixed $token
     * @return string
     */
    public static function normalizeToken($token) {
        if ( ! is_string($token) ) {
            return '';
        }
        $token = strtolower(trim($token));
        if ( strlen($token) !== self::TOKEN_LEN || ! ctype_xdigit($token) ) {
            return '';
        }
        return $token;
    }

    /**
     * @param mixed $pin
     * @return string|false
     */
    public static function normalizePin($pin) {
        if ( ! is_string($pin) && ! is_numeric($pin) ) {
            return false;
        }
        $pin = trim((string) $pin);
        $len = strlen($pin);
        if ( $len < self::PIN_MIN || $len > self::PIN_MAX ) {
            return false;
        }
        if ( ! preg_match('/^[A-Za-z0-9]+$/', $pin) ) {
            return false;
        }
        return $pin;
    }

    /**
     * Date the instructor sees in the form (Y-m-d).
     *
     * @param mixed $expires_at
     * @return string
     */
    public static function expiresDateValue($expires_at) {
        $raw = (string) $expires_at;
        if ( preg_match('/^(\d{4}-\d{2}-\d{2})/', $raw, $m) ) {
            return $m[1];
        }
        return self::maxExpiresDate();
    }

    /**
     * Latest calendar date the instructor may pick.
     *
     * @return string Y-m-d
     */
    public static function maxExpiresDate() {
        $clock = self::dbClock();
        if ( $clock !== null ) {
            return $clock['max_date'];
        }
        return date('Y-m-d', time() + self::MAX_DAYS * 86400);
    }

    /**
     * @return string Y-m-d
     */
    public static function todayDate() {
        $clock = self::dbClock();
        if ( $clock !== null ) {
            return $clock['today'];
        }
        return date('Y-m-d');
    }

    /**
     * True when $expires_date is today through 7 days from now on the DB clock.
     *
     * @param mixed $expires_date
     * @return bool
     */
    public static function dateInWindow($expires_date) {
        if ( ! is_string($expires_date) ) {
            return false;
        }
        $expires_date = trim($expires_date);
        if ( ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $expires_date) ) {
            return false;
        }
        return $expires_date >= self::todayDate() && $expires_date <= self::maxExpiresDate();
    }

    /**
     * Convert a posted date to a MySQL datetime, capped at 7 days from now.
     *
     * @param mixed $expires_date
     * @return string|false
     */
    public static function expiresAtFromDate($expires_date) {
        if ( ! is_string($expires_date) ) {
            return false;
        }
        $expires_date = trim($expires_date);
        if ( ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $expires_date) ) {
            return false;
        }
        $day = strtotime($expires_date.' 23:59:59');
        if ( $day === false ) {
            return false;
        }
        $today = strtotime(date('Y-m-d').' 00:00:00');
        $max = time() + self::MAX_DAYS * 86400;
        if ( $day < $today || strtotime($expires_date.' 00:00:00') > $max ) {
            return false;
        }
        if ( $day > $max ) {
            $day = $max;
        }
        return date('Y-m-d H:i:s', $day);
    }

    /**
     * @param int $context_id
     * @return array<string,mixed>|null
     */
    private static function insertForContext($context_id) {
        global $CFG, $PDOX;
        LTIX::getConnection();
        for ( $i = 0; $i < 5; $i++ ) {
            $token = bin2hex(random_bytes(16));
            $pin = sprintf('%06d', random_int(0, 999999));
            $stmt = $PDOX->queryReturnError(
                "INSERT INTO {$CFG->dbprefix}lti_course_join
                    (context_id, token, pin, expires_at, enabled, created_at, updated_at)
                 VALUES
                    (:CID, :TOK, :PIN, DATE_SUB(NOW(), INTERVAL 1 SECOND), 0, NOW(), NOW())",
                array(
                    ':CID' => $context_id,
                    ':TOK' => $token,
                    ':PIN' => $pin,
                )
            );
            if ( is_object($stmt) && $stmt->success ) {
                return self::loadByContext($context_id);
            }
            $again = self::loadByContext($context_id);
            if ( is_array($again) ) {
                return $again;
            }
        }
        return null;
    }

    /**
     * @param int $context_id
     * @param string $pin
     * @param string $expires_date Y-m-d
     * @return array{ok:true}|array{ok:false,error:string}
     */
    private static function writePinDate($context_id, $pin, $expires_date) {
        global $CFG, $PDOX;
        LTIX::getConnection();
        $stmt = $PDOX->queryReturnError(
            "UPDATE {$CFG->dbprefix}lti_course_join
             SET pin = :PIN,
                 expires_at = LEAST(CONCAT(:EXP, ' 23:59:59'), DATE_ADD(NOW(), INTERVAL 7 DAY)),
                 enabled = 1,
                 updated_at = NOW()
             WHERE context_id = :CID",
            array(
                ':PIN' => $pin,
                ':EXP' => $expires_date,
                ':CID' => $context_id,
            )
        );
        return self::writeResult($stmt);
    }

    /**
     * Restore a soft-deleted membership as a learner, or insert a learner row.
     *
     * @param int $context_id
     * @param int $user_id
     * @return bool
     */
    private static function admitLearner($context_id, $user_id) {
        global $CFG, $PDOX;

        $cid = (int) $context_id;
        $uid = (int) $user_id;
        if ( $cid < 1 || $uid < 1 ) {
            return false;
        }
        if ( self::isActiveMember($cid, $uid) ) {
            return true;
        }
        LTIX::getConnection();
        $stmt = $PDOX->queryReturnError(
            "UPDATE {$CFG->dbprefix}lti_membership
             SET deleted = 0, deleted_at = NULL, role = :ROLE, role_override = NULL, updated_at = NOW()
             WHERE context_id = :CID AND user_id = :UID AND deleted = 1",
            array(
                ':ROLE' => LTIX::ROLE_LEARNER,
                ':CID' => $cid,
                ':UID' => $uid,
            )
        );
        if ( ! is_object($stmt) || ! $stmt->success ) {
            return false;
        }
        if ( self::isActiveMember($cid, $uid) ) {
            return true;
        }
        return CatalogRepository::enrollLearner($cid, $uid);
    }

    /**
     * Push expiry to 7 days from now. The current PIN stays as stored.
     *
     * @param int $context_id
     * @return array{ok:true}|array{ok:false,error:string}
     */
    private static function writeExtend($context_id) {
        global $CFG, $PDOX;
        LTIX::getConnection();
        $stmt = $PDOX->queryReturnError(
            "UPDATE {$CFG->dbprefix}lti_course_join
             SET expires_at = DATE_ADD(NOW(), INTERVAL 7 DAY),
                 enabled = 1,
                 updated_at = NOW()
             WHERE context_id = :CID",
            array(
                ':CID' => $context_id,
            )
        );
        return self::writeResult($stmt);
    }

    /**
     * @param int $context_id
     * @param int $enabled
     * @return array{ok:true}|array{ok:false,error:string}
     */
    private static function writeEnabled($context_id, $enabled) {
        global $CFG, $PDOX;
        LTIX::getConnection();
        $stmt = $PDOX->queryReturnError(
            "UPDATE {$CFG->dbprefix}lti_course_join
             SET enabled = :EN,
                 updated_at = NOW()
             WHERE context_id = :CID",
            array(
                ':EN' => $enabled ? 1 : 0,
                ':CID' => $context_id,
            )
        );
        return self::writeResult($stmt);
    }

    /**
     * @param mixed $stmt
     * @return array{ok:true}|array{ok:false,error:string}
     */
    private static function writeResult($stmt) {
        if ( is_object($stmt) && $stmt->success ) {
            return array('ok' => true);
        }
        $msg = is_object($stmt) && isset($stmt->errorImplode) ? (string) $stmt->errorImplode : '';
        error_log('JoinRepository write failed '.$msg);
        return array('ok' => false, 'error' => 'Could not save the join PIN.');
    }

    /**
     * Today and max expiry date on the MySQL clock.
     *
     * @return array{today:string,max_date:string}|null
     */
    private static function dbClock() {
        global $PDOX;
        try {
            if ( ! isset($PDOX) || $PDOX === null || $PDOX === false ) {
                return null;
            }
            $row = $PDOX->rowDie(
                "SELECT CURDATE() AS today,
                        DATE(DATE_ADD(NOW(), INTERVAL 7 DAY)) AS max_date"
            );
            if ( ! is_array($row) || empty($row['today']) || empty($row['max_date']) ) {
                return null;
            }
            return array(
                'today' => (string) $row['today'],
                'max_date' => (string) $row['max_date'],
            );
        } catch ( \Throwable $e ) {
            return null;
        }
    }
}
