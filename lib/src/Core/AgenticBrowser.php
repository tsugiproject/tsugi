<?php

namespace Tsugi\Core;

use Tsugi\Util\Net;

/**
 * Tsugi's view of whether this request looks like an agentic browser.
 *
 * Net inspects the request headers. This class adds the localhost test
 * cookie and is what the rest of Tsugi calls. The check is observational.
 */
class AgenticBrowser {

    /**
     * Browser cookie that pretends this request is an agentic browser.
     * The admin usage page sets it. Value must be the string "true".
     */
    public const AGENTIC_FAKE_COOKIE = 'x-tsugi-fake-agentic';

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
     * are educated guesses, so they return false here. The localhost test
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
     * True when this site is a localhost install, where the test cookie is honored.
     */
    public static function fakeAgenticCookieAllowed() {
        global $CFG;
        $root = (is_object($CFG) && isset($CFG->wwwroot)) ? $CFG->wwwroot : '';
        if ( ! is_string($root) || $root === '' ) {
            return false;
        }
        $host = parse_url($root, PHP_URL_HOST);
        if ( ! is_string($host) || $host === '' ) {
            return false;
        }
        $host = strtolower($host);
        return $host === 'localhost' || $host === '127.0.0.1' || $host === '::1';
    }

    /**
     * True when this browser is pretending, via the admin test cookie.
     */
    public static function fakeAgenticCookieEnabled() {
        if ( ! self::fakeAgenticCookieAllowed() ) {
            return false;
        }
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
