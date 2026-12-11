<?php

namespace Tsugi\Core;

use Tsugi\Util\Net;

/**
 * Tsugi's view of whether this request looks like an agentic browser.
 *
 * Net inspects the request headers. This class adds the admin test
 * cookie and is what the rest of Tsugi calls. The check is observational.
 * A logged-in session records one match. Later requests in that session
 * do not write again. The flag uses the tsugi_permanent_ prefix so a
 * cookieless relaunch keeps it, the same way login counting does.
 */
class AgenticBrowser {

    /**
     * Browser cookie that pretends this request is an agentic browser.
     * The admin usage page sets it. Value must be the string "true".
     */
    public const AGENTIC_FAKE_COOKIE = 'x-tsugi-fake-agentic';

    /**
     * Session flag set after this session has recorded an agentic browser.
     *
     * The tsugi_permanent_ prefix is the login debounce. A cookieless
     * relaunch drops every other session key and keeps this one.
     * Logout clears it, so the next login counts again.
     */
    public const SESSION_NOTED = 'tsugi_permanent_agentic_noted';

    /** @var bool */
    private static $resolved = false;

    /** @var array<string, mixed>|false */
    private static $detected = false;

    /**
     * Observational check used by the current login count and avatar badge.
     *
     * This is the likely match, not the sure match. A later feature that
     * takes a real consequence should call sureAgenticBrowser() instead.
     *
     * @return array{agent:string, identifier:string, source:string, verified:bool, certainty:string}|false
     */
    public static function detectAgenticBrowser() {
        return self::likelyAgenticBrowser();
    }

    /**
     * A soft match: this request looks like an agentic browser.
     *
     * Asks Net what the headers suggest, then treats the test cookie as a
     * sure match. The result is memoized for this PHP request.
     *
     * @return array{agent:string, identifier:string, source:string, verified:bool, certainty:string}|false
     */
    public static function likelyAgenticBrowser() {
        if ( self::$resolved ) {
            return self::$detected;
        }
        $fake = self::fromFakeCookie();
        if ( is_array($fake) ) {
            self::$detected = $fake;
        } else {
            self::$detected = Net::detectAgenticBrowser();
        }
        self::$resolved = true;
        return self::$detected;
    }

    /**
     * A strict match: this request is an agentic browser we can stand behind.
     *
     * Returns the detection only when certainty is "sure". Header matches
     * are educated guesses, so they return false here. The admin test
     * cookie is sure, so this path can be exercised without a real agent.
     * A verified signature can join this method later by setting certainty
     * to "sure".
     *
     * @return array{agent:string, identifier:string, source:string, verified:bool, certainty:string}|false
     */
    public static function sureAgenticBrowser() {
        $found = self::likelyAgenticBrowser();
        if ( ! is_array($found) ) {
            return false;
        }
        if ( ($found['certainty'] ?? '') !== 'sure' ) {
            return false;
        }
        return $found;
    }

    /**
     * True when this browser is pretending, via the admin test cookie.
     */
    public static function fakeAgenticCookieEnabled() {
        $value = $_COOKIE[self::AGENTIC_FAKE_COOKIE] ?? null;
        return is_string($value) && $value === 'true';
    }

    /**
     * Set or clear the test cookie and forget the memoized detection.
     *
     * @param bool $on
     */
    public static function setFakeAgenticCookie($on) {
        $name = self::AGENTIC_FAKE_COOKIE;
        if ( $on ) {
            setcookie($name, 'true', array(
                'expires' => 0,
                'path' => '/',
                'samesite' => 'Lax',
                'httponly' => true,
            ));
            $_COOKIE[$name] = 'true';
        } else {
            setcookie($name, '', array(
                'expires' => time() - 3600,
                'path' => '/',
                'samesite' => 'Lax',
                'httponly' => true,
            ));
            unset($_COOKIE[$name]);
        }
        self::resetAgenticBrowserDetection();
    }

    /**
     * Record this request on the logged-in user, once per PHP session.
     *
     * Called from the request path after the session exists. A logged-out
     * session is left alone so a later request can record. A session that
     * does not look agentic is left alone so a later request in that same
     * session can still record. The first write, successful or not, sets
     * a tsugi_permanent_ session flag. A cookieless relaunch keeps that
     * flag, so it does not count again.
     */
    public static function noteSession() {
        if ( ! isset($_SESSION) || ! is_array($_SESSION) ) {
            return;
        }
        if ( ! empty($_SESSION[self::SESSION_NOTED]) ) {
            return;
        }
        $userId = self::sessionUserId();
        if ( $userId < 1 ) {
            return;
        }
        $agent = self::likelyAgenticBrowser();
        if ( ! is_array($agent) ) {
            return;
        }
        global $CFG, $PDOX;
        if ( ! isset($CFG) || ! isset($PDOX) || ! $PDOX ) {
            return;
        }
        $encoded = json_encode($agent, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ( ! is_string($encoded) ) {
            return;
        }
        $sql = "UPDATE {$CFG->dbprefix}lti_user SET agentic_count=agentic_count+1,"
            ." agentic_at=NOW(), agentic_json=:AGENTIC_JSON WHERE user_id = :user_id";
        $stmt = $PDOX->queryReturnError($sql, array(
            ':AGENTIC_JSON' => $encoded,
            ':user_id' => $userId,
        ));
        $_SESSION[self::SESSION_NOTED] = true;
        if ( is_object($stmt) && ! empty($stmt->success) ) {
            return;
        }
        $detail = (is_object($stmt) && isset($stmt->errorImplode)) ? $stmt->errorImplode : '';
        error_log('Unable to record agentic browser user_id='.$userId.' '.$detail);
    }

    /**
     * Forget the memoized detection. The next call reads the request again.
     */
    public static function resetAgenticBrowserDetection() {
        self::$resolved = false;
        self::$detected = false;
        Net::resetAgenticBrowserDetection();
    }

    /**
     * Agent name stored in agentic_json, or an empty string.
     *
     * @param mixed $json
     */
    public static function agenticBrowserName($json) {
        $data = null;
        if ( is_array($json) ) {
            $data = $json;
        } else if ( is_string($json) && $json !== '' ) {
            $decoded = json_decode($json, true);
            if ( is_array($decoded) ) {
                $data = $decoded;
            }
        }
        if ( ! is_array($data) ) {
            return '';
        }
        $name = $data['agent'] ?? '';
        if ( ! is_string($name) ) {
            return '';
        }
        return $name;
    }

    /**
     * Logged-in user for this session, or 0.
     *
     * Site login stores $_SESSION['id']. A cookieless tool launch stores
     * the user on the launch row.
     */
    private static function sessionUserId() {
        if ( isset($_SESSION['id']) ) {
            $id = (int) $_SESSION['id'];
            if ( $id > 0 ) {
                return $id;
            }
        }
        $ltiKey = defined('TSUGI_SESSION_LTI') ? TSUGI_SESSION_LTI : 'lti';
        $row = $_SESSION[$ltiKey] ?? null;
        if ( ! is_array($row) ) {
            return 0;
        }
        $id = (int) ($row['user_id'] ?? 0);
        return $id > 0 ? $id : 0;
    }

    /**
     * @return array{agent:string, identifier:string, source:string, verified:bool, certainty:string}|false
     */
    private static function fromFakeCookie() {
        if ( ! self::fakeAgenticCookieEnabled() ) {
            return false;
        }
        return array(
            'agent' => 'Fake Agentic Browser',
            'identifier' => self::AGENTIC_FAKE_COOKIE,
            'source' => 'cookie',
            'verified' => false,
            'certainty' => 'sure',
        );
    }

}
