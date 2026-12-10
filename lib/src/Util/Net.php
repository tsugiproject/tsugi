<?php

namespace Tsugi\Util;

use \Tsugi\Util\U;

/**
 * Outbound HTTP using the PHP curl extension.
 *
 * GET and POST (and other body methods) require ext-curl. There is no
 * stream or socket fallback.
 */
class Net {

    public static $VERIFY_PEER = false;

    /**
     * Browser cookie that pretends this request is an agentic browser.
     * The admin usage page sets it. Value must be the string "true".
     */
    public const AGENTIC_FAKE_COOKIE = 'x-tsugi-fake-agentic';

    /** @var bool */
    private static $agenticBrowserResolved = false;

    /** @var array<string, mixed>|false */
    private static $agenticBrowser = false;

    /**
     * Documented agentic browsers that sign with Web Bot Auth.
     *
     * The host is the Signature-Agent origin. Crawlers and user-triggered
     * fetchers are not listed, even when the same operator runs them.
     * OpenAI's cloud browser uses "https://chatgpt.com". Google-Agent uses
     * g="https://agent.bot.goog". The other hosts are published key-directory
     * origins for agent browsers. A signature is not checked here.
     *
     * @var array<string, array{agent:string, identifier:string}>
     */
    private static $agenticSignatureHosts = array(
        'chatgpt.com' => array(
            'agent' => 'ChatGPT',
            'identifier' => 'https://chatgpt.com',
        ),
        'agent.bot.goog' => array(
            'agent' => 'Google-Agent',
            'identifier' => 'https://agent.bot.goog',
        ),
        'www.browserbase.com' => array(
            'agent' => 'Browserbase',
            'identifier' => 'https://www.browserbase.com',
        ),
        'api.manus.im' => array(
            'agent' => 'Manus',
            'identifier' => 'https://api.manus.im',
        ),
        'muse.ai' => array(
            'agent' => 'Muse',
            'identifier' => 'https://muse.ai',
        ),
        'www.kernel.sh' => array(
            'agent' => 'Kernel',
            'identifier' => 'https://www.kernel.sh',
        ),
        'api.anchorbrowser.io' => array(
            'agent' => 'Anchor Browser',
            'identifier' => 'https://api.anchorbrowser.io',
        ),
        'agent.getonlane.com' => array(
            'agent' => 'Lane',
            'identifier' => 'https://agent.getonlane.com',
        ),
        'cloudsurf.shopify.io' => array(
            'agent' => 'Shopify Cloudsurf',
            'identifier' => 'https://cloudsurf.shopify.io',
        ),
        'web-bot-auth.cloudflare-browser-rendering-085.workers.dev' => array(
            'agent' => 'Cloudflare Browser Run',
            'identifier' => 'https://web-bot-auth.cloudflare-browser-rendering-085.workers.dev',
        ),
    );

    /**
     * Documented User-Agent product tokens for agentic browsers.
     *
     * Google-Agent is the token Google documents for agents that navigate
     * and act on a user's request. Claude-Agent is the token Anthropic
     * documents for browsers it hosts. Ordinary Chrome and the operators'
     * crawlers do not use these tokens.
     *
     * @var array<string, array{agent:string, identifier:string}>
     */
    private static $agenticUserAgentTokens = array(
        'Google-Agent' => array(
            'agent' => 'Google-Agent',
            'identifier' => 'Google-Agent',
        ),
        'Claude-Agent' => array(
            'agent' => 'Claude-Agent',
            'identifier' => 'Claude-Agent',
        ),
    );

    public static function getLastGETURL() {
        global $LastGETURL;
        return $LastGETURL;
    }
    public static function getLastGETImpl() {
        global $LastGETImpl;
        return $LastGETImpl;
    }
    public static function getLastHeadersSent() {
        global $LastHeadersSent;
        return $LastHeadersSent;
    }
    public static function getLastHttpResponse() {
        global $last_http_response;
        return $last_http_response;
    }
    public static function getLastCurlError() {
        global $LastCurlError;
        return $LastCurlError;
    }
    public static function getLastHeadersReceived() {
        global $LastHeadersReceived;
        return $LastHeadersReceived;
    }
    public static function getLastBODYURL() {
        global $LastBODYURL;
        return $LastBODYURL;
    }
    public static function getLastBODYMethod() {
        global $LastBODYMethod;
        return $LastBODYMethod;
    }
    public static function getLastBODYImpl() {
        global $LastBODYImpl;
        return $LastBODYImpl;
    }
    public static function getLastBODYContent() {
        global $LastBODYContent;
        return $LastBODYContent;
    }

    public static function getLastBODYDebug() {
        global $LastBODYContent;
        global $LastBODYImpl;
        global $LastBODYMethod;
        global $LastBODYURL;
        global $LastHeadersReceived;
        global $LastHeadersSent;
        global $last_http_response;
        global $LastCurlError;

        // Caller knows the body_sent
        $retval = array();
        $retval['code'] = $last_http_response;
        $retval['body_impl'] = $LastBODYImpl;
        $retval['headers_sent'] = $LastHeadersSent;
        $retval['headers_received'] = $LastHeadersReceived;
        return $retval;
    }


    /**
     * Extract a set of header lines into an array
     *
     * Takes a newline separated header string and returns a key/value array.
     * Keys are kept as received (HTTP/2 and HTTP/3 send them lowercase).
     * Header names are case-insensitive (RFC 7230 / RFC 9110), so look
     * them up with U::getIgnoreCase() rather than U::get().
     */
    public static function parseHeaders($headerstr=false) {
        if ( $headerstr === false ) $headerstr = self::getLastHeadersReceived();
        $lines = explode("\n",$headerstr);
        $headermap = array();

        foreach ($lines as $line) {
            $pos = strpos($line, ':');
            if ( $pos < 1 ) continue;
            $key = substr($line,0,$pos);
            $value = trim(substr($line, $pos+1));
            if ( empty($key) || empty($value) ) continue;
            $headermap[$key] = $value;
        }
        return $headermap;
    }

    public static function doGet($url, $header = false) {
        global $LastGETURL;
        global $LastGETImpl;
        global $LastHeadersSent;
        global $last_http_response;
        global $LastCurlError;
        global $LastHeadersReceived;

        $LastGETURL = $url;
        $LastGETImpl = "CURL";
        $LastHeadersSent = false;
        $last_http_response = false;
        $LastCurlError = false;
        $LastHeadersReceived = false;

        return Net::getCurl($url, $header);
    }

    /**
     * Build the User-Agent string used for outbound HTTP requests.
     *
     * Canvas and other LMS platforms reject requests without a User-Agent
     * (PHP file_get_contents sends none / empty and gets HTTP 403).
     * Override via the CFG extension mechanism in your config.php file:
     *
     *     $CFG->setExtension('user_agent', 'MyTool/1.0 Tsugi/25.05');
     *
     * The default looks like this, using TSUGI_VERSION from setup.php:
     *
     *     Tsugi/26.11.5 (https://www.py4e.com/tsugi) PHP/8.4.1
     *
     * @return string
     */
    public static function getUserAgent() {
        global $CFG;

        $wwwroot = (isset($CFG) && is_object($CFG) && isset($CFG->wwwroot))
            ? $CFG->wwwroot : 'https://www.tsugi.org';

        $default_agent = 'Tsugi/' .
            (defined('TSUGI_VERSION') ? TSUGI_VERSION : 'dev') .
            ' (' . $wwwroot . ')' .
            ' PHP/' . phpversion();

        if ( isset($CFG) && is_object($CFG) && method_exists($CFG, 'getExtension') ) {
            return $CFG->getExtension('user_agent', $default_agent);
        }
        return $default_agent;
    }

    /**
     * Ensure a header string includes a User-Agent line.
     *
     * @param string|false $header Existing headers (newline-separated) or false
     * @return string Headers including User-Agent
     */
    public static function ensureUserAgentHeader($header=false) {
        $headers = is_string($header) ? trim($header) : '';
        if ( stripos($headers, 'User-Agent:') !== false ) {
            return $headers;
        }
        $ua = 'User-Agent: ' . self::getUserAgent();
        return U::strlen($headers) > 0 ? $headers . "\r\n" . $ua : $ua;
    }

    /**
     * Set the User-Agent header on a cURL handle.
     *
     * @param resource $ch A cURL handle
     * @return void
     */
    public static function setUserAgentCurl($ch) {
        curl_setopt($ch, CURLOPT_USERAGENT, self::getUserAgent());
    }


    private static function requireCurl() : void {
        if ( ! function_exists('curl_init') ) {
            throw new \Exception('The PHP curl extension is required for outbound HTTP');
        }
    }

    // Note - handles port numbers in URL automatically
    public static function getCurl($url, $header=false) {
      self::requireCurl();
      global $last_http_response;
      global $LastCurlError;
      global $LastHeadersSent;
      global $LastHeadersReceived;

      $ch = curl_init();
      curl_setopt($ch, CURLOPT_URL, $url);

      // Make sure that the header is an array and pitch white space
      $LastHeadersSent = trim($header);
      $header = explode("\n", trim($header));
      $htrim = Array();
      foreach ( $header as $h ) {
        $htrim[] = trim($h);
      }
      curl_setopt ($ch, CURLOPT_HTTPHEADER, $htrim);

      curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1); // ask for results to be returned
      curl_setopt($ch, CURLOPT_HEADER, 1);

      // Thanks to more and more PHP's not shipping with CA's installed
      // This becomes necessary
      if ( self::$VERIFY_PEER ) {
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
      } else {
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
      }

      self::setUserAgentCurl($ch); // Set the User-Agent header

      // Send to remote and return data to caller.
      $result = curl_exec($ch);
      if ( $result === false ) {
              $LastCurlError = curl_error($ch);
      }
      $info = curl_getinfo($ch);
      $last_http_response = $info['http_code'];
      $header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
      $LastHeadersReceived = substr($result, 0, $header_size);
      $body = substr($result, $header_size);
      if ( $body === false ) $body = "";
      return $body;
    }

    public static function getBodySentDebug() {
        global $LastBODYURL;
        global $LastBODYMethod;
        global $LastBODYImpl;
        global $LastHeadersSent;

        $ret = $LastBODYMethod . " Used: " . $LastBODYImpl . "\n" .
             $LastBODYURL . "\n\n" .
             $LastHeadersSent . "\n";
        return $ret;
    }

    public static function getBodyReceivedDebug() {
        global $LastBODYURL;
        global $LastBODYMethod;
        global $LastBODYImpl;
        global $LastHeadersReceived;
        global $last_http_response;
        global $LastCurlError;

        $ret = $LastBODYMethod . " Used: " . $LastBODYImpl . "\n" .
             $LastBODYURL . "\n" .
             (is_string($LastCurlError) ? "Curl Error: " . $LastCurlError . "\n" : ' ').
             "HTTP Response Code: " . $last_http_response . "\n" .
             $LastHeadersReceived . "\n";
        return $ret;
    }

    public static function getGetSentDebug() {
        global $LastGETImpl;
        global $LastGETURL;
        global $LastHeadersSent;

        $ret = "GET Used: " . $LastGETImpl . "\n" .
             $LastGETURL . "\n\n" .
             $LastHeadersSent . "\n";
        return $ret;
    }

    public static function getGetReceivedDebug() {
        global $LastGETURL;
        global $last_http_response;
        global $LastCurlError;
        global $LastGETImpl;
        global $LastHeadersReceived;

        $ret = "GET Used: " . $LastGETImpl . "\n" .
             $LastGETURL . "\n" .
             (is_string($LastCurlError) ? "Curl Error: " . $LastCurlError . "\n" : ' ').
             "HTTP Response: " . $last_http_response . "\n" .
             $LastHeadersReceived . "\n";
        return $ret;
    }

    public static function doBody($url, $method, $body, $header) {
        global $LastBODYURL;
        global $LastBODYMethod;
        global $LastBODYImpl;
        global $LastHeadersSent;
        global $last_http_response;
        global $LastCurlError;
        global $LastHeadersReceived;
        global $LastBODYContent;

        $LastBODYURL = $url;
        $LastBODYMethod = $method;
        $LastBODYImpl = "CURL";
        $LastHeadersSent = false;
        $last_http_response = false;
        $LastCurlError = false;
        $LastHeadersReceived = false;
        $LastBODYContent = false;

        $LastBODYContent = self::bodyCurl($url, $method, $body, $header);
        return $LastBODYContent;
    }

    // Note - handles port numbers in URL automatically
    public static function bodyCurl($url, $method, $body, $header) {
      self::requireCurl();
      global $last_http_response;
      global $LastCurlError;
      global $LastHeadersSent;
      global $LastHeadersReceived;
      global $LastBODYImpl;
      global $LastBODYMethod;
      global $LastBODYContent;

      $ch = curl_init();
      curl_setopt($ch, CURLOPT_URL, $url);

      // Make sure that the header is an array and pitch white space
      $LastHeadersSent = trim($header);
      $header = explode("\n", trim($header));
      $htrim = Array();
      foreach ( $header as $h ) {
        $htrim[] = trim($h);
      }
      curl_setopt ($ch, CURLOPT_HTTPHEADER, $htrim);

      if ( $method == "POST" ) {
        curl_setopt($ch, CURLOPT_POST, 1);
      } else {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
      }

      curl_setopt($ch, CURLOPT_POSTFIELDS, $body);

      curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1); // ask for results to be returned
      curl_setopt($ch, CURLOPT_HEADER, 1);

      // Thanks to more and more PHP's not shipping with CA's installed
      // This becomes necessary
      if ( static::$VERIFY_PEER ) {
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
      } else {
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
      }

      self::setUserAgentCurl($ch); // Set the User-Agent header

      // Send to remote and return data to caller.
      $result = curl_exec($ch);
      if ( $result === false ) {
          $LastCurlError = curl_error($ch);
      }
      $info = curl_getinfo($ch);
      $last_http_response = $info['http_code'];
      if(curl_errno($ch))
      {
          error_log('Curl error: ' . curl_error($ch));
      }
      $header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
      $LastHeadersReceived = substr($result, 0, $header_size);
      $body = substr($result, $header_size);
      if ( $body === false ) $body = ''; // Handle empty body
      $LastBODYContent = $body;
      $LastBODYImpl = "CURL";
      $LastBODYMethod = $method;
      return $body;
    }

    /**
     * Send a 403 header
     */
    public static function send403($msg=null, $detail=null) {
        if ( headers_sent() ) {
            echo("Headers sent - they would be:\n");
            echo("HTTP/1.1 403 Forbidden"."\n");
            if ( is_string($msg) ) echo("X-Error-Message: ".$msg."\n");
            if ( is_string($detail) ) echo("X-Error-Detail: ".$detail."\n");
        } else {
            header("HTTP/1.1 403 Forbidden");
            if ( is_string($msg) ) header("X-Error-Message: ".$msg);
            if ( is_string($detail) ) header("X-Error-Detail: ".$detail);
        }
    }

    /**
     * Send a 400 (Malformed request) header
     */
    public static function send400($msg='Malformed request', $detail=null) {
        if ( headers_sent() ) {
            echo("Headers sent - they would be:\n");
            echo("HTTP/1.1 400 ".$msg."\n");
            if ( is_string($detail) ) echo("X-Error-Detail: ".$detail."\n");
        } else {
            header("HTTP/1.1 400 ".$msg);
            if ( is_string($detail) ) header("X-Error-Detail: ".$detail);
        }
    }

    /**
     * Get the actual IP address of the incoming request.
     *
     * Handle being behind a load balancer or a proxy like Cloudflare.
     * This will often return NULL when talking to localhost to make sure
     * to test code using this on a real IP address.
     *
     * Adapted from: https://www.chriswiegman.com/2014/05/getting-correct-ip-address-php/
     * With some additional explode goodness via: http://stackoverflow.com/a/25193833/1994792
     *
     * @return string The IP address of the incoming request or NULL if it cannot be determined.
     */
    public static function getIP() {

        global $CFG;

        //Just get the headers if we can or else use the SERVER global
        if ( function_exists( 'apache_request_headers' ) ) {
            $rawheaders = apache_request_headers();
        } else {
            $rawheaders = $_SERVER;
        }

        // Lower case headers
        $headers = array();
        foreach($rawheaders as $key => $value) {
            $key = trim(strtolower($key));
            if ( !is_string($key) || empty($key) ) continue;
            $headers[$key] = $value;
        }

        // $filter_option = FILTER_FLAG_IPV4;
        // $filter_option = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        $filter_option = 0;

        $the_ip = false;

        // When not behind proxy, trust IP from web server over headers
        if ( $CFG->trust_forwarded_ip === false && array_key_exists( 'REMOTE_ADDR', $_SERVER ) ) {
            $the_ip = filter_var( $_SERVER['REMOTE_ADDR'], FILTER_VALIDATE_IP, $filter_option );
        }

        // Check Cloudflare headers
        if ( $the_ip === false && array_key_exists( 'http_cf_connecting_ip', $headers ) ) {
            $pieces = explode(',',$headers['http_cf_connecting_ip']);
            $the_ip = filter_var(current($pieces),FILTER_VALIDATE_IP, $filter_option );
        }

        if ( $the_ip === false && array_key_exists( 'cf-connecting-ip', $headers ) ) {
            $pieces = explode(',',$headers['cf-connecting-ip']);
            $the_ip = filter_var(current($pieces),FILTER_VALIDATE_IP, $filter_option );
        }

        // Get the forwarded IP from more traditional places
        if ( $the_ip == false && array_key_exists( 'x-forwarded-for', $headers ) ) {
            $pieces = explode(',',$headers['x-forwarded-for']);
            $the_ip = filter_var(current($pieces),FILTER_VALIDATE_IP, $filter_option );
        }

        if ( $the_ip === false && array_key_exists( 'http_x_forwarded_for', $headers ) ) {
            $pieces = explode(',',$headers['http_x_forwarded_for']);
            $the_ip = filter_var(current($pieces),FILTER_VALIDATE_IP, $filter_option );
        }

        if ( $the_ip === false && array_key_exists( 'remote_addr', $headers ) ) {
            $the_ip = filter_var( $headers['remote_addr'], FILTER_VALIDATE_IP, $filter_option );
        }

        // Fall through and get *something*
        if ( $the_ip === false && array_key_exists( 'REMOTE_ADDR', $_SERVER ) ) {
            $the_ip = filter_var( $_SERVER['REMOTE_ADDR'], FILTER_VALIDATE_IP, $filter_option );
        }

        if ( $the_ip === false ) $the_ip = NULL;
        return $the_ip;
    }

    /**
     * Return the IP Address of the current server
     */
    // https://stackoverflow.com/questions/3219178/php-how-to-get-local-ip-of-system
    public static function serverIP() {
        return getHostByName(getHostName());
    }

    /**
     * True when PHP's private and reserved flags accept the address.
     *
     * This is the check for a client address. A URL that Tsugi itself will
     * fetch uses isDangerousAddress(), which also refuses mapped, shared,
     * documentation, and multicast ranges.
     *
     * https://stackoverflow.com/questions/13818064/check-if-an-ip-address-is-private
     */
    public static function isRoutable($ipaddr) {
        return $ipaddr == filter_var(
            $ipaddr,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE |  FILTER_FLAG_NO_RES_RANGE
        );
    }

    /**
     * A hostname that is only digits.
     *
     * absent: not all digits. rejected: every all-digit host. Curl and the
     * system resolver treat that form as an IPv4 address, and a leading zero
     * as octal, so 01200000001 is 10.0.0.1 there and 71.134.140.1 in decimal.
     * fetchTarget() refuses a rejected host instead of resolving it.
     *
     * @param mixed $host
     * @return array{kind: string}
     */
    public static function integerHost($host) {
        if ( ! is_string($host) || preg_match('/^\d+$/', $host) !== 1 ) {
            return array('kind' => 'absent');
        }
        return array('kind' => 'rejected');
    }

    /**
     * Absolute http or https URL with a host and no userinfo.
     *
     * @param mixed $url
     */
    public static function absoluteHttpUrl($url) {
        return self::httpParts($url) !== null;
    }

    /**
     * Host from an absolute http(s) URL, or an empty string.
     *
     * Brackets around an IPv6 address are removed. The host is lowercased.
     *
     * @param mixed $url
     */
    public static function urlHost($url) {
        $parts = self::httpParts($url);
        if ( $parts === null ) {
            return '';
        }
        return $parts['host'];
    }

    /**
     * Addresses a URL may be fetched from, after one resolution.
     *
     * reason is empty, scheme, blocked, unresolved, or ok. ok carries the
     * addresses to pin. An all-digit host, and a dotted numeric host that is
     * not a canonical address, are blocked and are not resolved. $allowLocal
     * must be boolean true to accept loopback and private addresses. It does
     * not accept link-local, multicast, or the other special-use ranges.
     *
     * @param mixed $url
     * @param mixed $allowLocal
     * @return array{reason: string, host: string, ips: array<int, string>}
     */
    public static function fetchTarget($url, $allowLocal = false) {
        $none = array('host' => '', 'ips' => array());
        if ( ! is_string($url) || trim($url) === '' ) {
            return $none + array('reason' => 'empty');
        }
        $parts = self::httpParts($url);
        if ( $parts === null ) {
            return $none + array('reason' => 'scheme');
        }
        $ips = self::addressesForHost($parts['host']);
        if ( $ips === null ) {
            return array('reason' => 'blocked', 'host' => $parts['host'], 'ips' => array());
        }
        if ( $ips === array() ) {
            return array('reason' => 'unresolved', 'host' => $parts['host'], 'ips' => array());
        }
        foreach ( $ips as $ip ) {
            if ( ! self::addressAllowedForFetch($ip, $allowLocal) ) {
                return array('reason' => 'blocked', 'host' => $parts['host'], 'ips' => array());
            }
        }
        return array('reason' => 'ok', 'host' => $parts['host'], 'ips' => $ips);
    }

    /**
     * True when this address may be the target of a fetch.
     *
     * $allowLocal must be boolean true to accept loopback and private
     * addresses. Every other dangerous address stays refused.
     *
     * @param mixed $ip
     * @param mixed $allowLocal
     */
    public static function addressAllowedForFetch($ip, $allowLocal = false) {
        if ( $allowLocal === true && self::isLocalAddress($ip) ) {
            return true;
        }
        return ! self::isDangerousAddress($ip);
    }

    /**
     * True when this address must not be the target of a fetch Tsugi makes.
     *
     * Invalid input is dangerous. Loopback, private, link-local, reserved,
     * multicast, and the other special-use ranges are dangerous. An IPv4
     * address written as IPv6 is judged as the IPv4 address. This does not
     * look at $CFG->qa_demo_login; a caller that allows a local catalog
     * checks isLocalAddress() itself.
     *
     * @param mixed $ip
     */
    public static function isDangerousAddress($ip) {
        $ip = self::canonicalAddress($ip);
        if ( $ip === null ) {
            return true;
        }
        $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        if ( filter_var($ip, FILTER_VALIDATE_IP, $flags) === false ) {
            return true;
        }
        return self::addressIsSpecialUse($ip);
    }

    /**
     * True for loopback or private (RFC1918, or IPv6 unique-local).
     *
     * Link-local and the other special-use ranges are not local. An IPv4
     * address written as IPv6 is judged as the IPv4 address.
     *
     * @param mixed $ip
     */
    public static function isLocalAddress($ip) {
        $ip = self::canonicalAddress($ip);
        if ( $ip === null ) {
            return false;
        }
        if ( self::addressIsLoopback($ip) ) {
            return true;
        }
        return filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE) === false;
    }

    /**
     * Parsed absolute http(s) URL, or null.
     *
     * @param mixed $url
     * @return array{scheme: string, host: string}|null
     */
    private static function httpParts($url) {
        if ( ! is_string($url) ) {
            return null;
        }
        $url = trim($url);
        if ( $url === '' || strlen($url) > 2048 ) {
            return null;
        }
        if ( preg_match('/[\x00-\x20]/', $url) ) {
            return null;
        }
        $parts = parse_url($url);
        if ( ! is_array($parts) ) {
            return null;
        }
        $scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : '';
        if ( $scheme !== 'http' && $scheme !== 'https' ) {
            return null;
        }
        if ( isset($parts['user']) || isset($parts['pass']) ) {
            return null;
        }
        $host = isset($parts['host']) ? self::normalizeHost($parts['host']) : '';
        if ( $host === '' ) {
            return null;
        }
        return array('scheme' => $scheme, 'host' => $host);
    }

    /**
     * @param string $host
     */
    private static function normalizeHost($host) {
        $host = strtolower(trim($host));
        if ( str_starts_with($host, '[') && str_ends_with($host, ']') ) {
            $host = substr($host, 1, -1);
        }
        return $host;
    }

    /**
     * Addresses for a host, or null when the host spelling is refused.
     *
     * Null is not a failed lookup. An all-digit host, a dotted host whose
     * labels are all digits but which is not a canonical IPv4 address, and
     * a colon form that is not an IPv6 address are refused before DNS.
     *
     * @param string $host
     * @return array<int, string>|null
     */
    private static function addressesForHost($host) {
        if ( self::integerHost($host)['kind'] !== 'absent' ) {
            return null;
        }
        if ( str_contains($host, ':') ) {
            if ( filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false ) {
                return null;
            }
            return array($host);
        }
        if ( self::decimalDotted($host) ) {
            if ( ! self::canonicalDottedV4($host) ) {
                return null;
            }
            return array($host);
        }
        $ips = array();
        $v4 = @gethostbynamel($host);
        if ( is_array($v4) ) {
            foreach ( $v4 as $ip ) {
                if ( is_string($ip) && $ip !== '' ) {
                    $ips[] = $ip;
                }
            }
        }
        if ( function_exists('dns_get_record') ) {
            $aaaa = @dns_get_record($host, DNS_AAAA);
            if ( is_array($aaaa) ) {
                foreach ( $aaaa as $row ) {
                    if ( is_array($row) && isset($row['ipv6']) && is_string($row['ipv6']) && $row['ipv6'] !== '' ) {
                        $ips[] = $row['ipv6'];
                    }
                }
            }
        }
        return array_values(array_unique($ips));
    }

    /**
     * @param string $host
     */
    private static function decimalDotted($host) {
        if ( ! str_contains($host, '.') ) {
            return false;
        }
        foreach ( explode('.', $host) as $label ) {
            if ( $label === '' || preg_match('/^\d+$/', $label) !== 1 ) {
                return false;
            }
        }
        return true;
    }

    /**
     * @param string $host
     */
    private static function canonicalDottedV4($host) {
        if ( filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false ) {
            return false;
        }
        foreach ( explode('.', $host) as $label ) {
            if ( strlen($label) > 1 && $label[0] === '0' ) {
                return false;
            }
        }
        return true;
    }

    /**
     * A validated address, with an IPv4-mapped IPv6 address reduced to IPv4.
     *
     * @param mixed $ip
     * @return string|null
     */
    private static function canonicalAddress($ip) {
        if ( ! is_string($ip) || filter_var($ip, FILTER_VALIDATE_IP) === false ) {
            return null;
        }
        $mapped = self::mappedV4($ip);
        if ( $mapped !== null ) {
            return $mapped;
        }
        return $ip;
    }

    /**
     * @param string $ip
     */
    private static function addressIsLoopback($ip) {
        if ( filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ) {
            return str_starts_with($ip, '127.');
        }
        $packed = @inet_pton($ip);
        return $packed !== false && $packed === inet_pton('::1');
    }

    /**
     * @param string $ip
     * @return string|null
     */
    private static function mappedV4($ip) {
        $packed = @inet_pton($ip);
        if ( $packed === false || strlen($packed) !== 16 ) {
            return null;
        }
        $prefix = substr($packed, 0, 12);
        if ( $prefix !== "\x00\x00\x00\x00\x00\x00\x00\x00\x00\x00\xff\xff" ) {
            return null;
        }
        $v4 = inet_ntop(substr($packed, 12));
        return is_string($v4) ? $v4 : null;
    }

    /**
     * Ranges PHP's private and reserved flags do not cover.
     *
     * @param string $ip
     */
    private static function addressIsSpecialUse($ip) {
        if ( filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ) {
            $n = ip2long($ip);
            if ( $n === false ) {
                return true;
            }
            $n = (int) sprintf('%u', $n);
            $ranges = array(
                array('100.64.0.0', '100.127.255.255'),
                array('192.0.0.0', '192.0.0.255'),
                array('192.0.2.0', '192.0.2.255'),
                array('192.88.99.0', '192.88.99.255'),
                array('198.18.0.0', '198.19.255.255'),
                array('198.51.100.0', '198.51.100.255'),
                array('203.0.113.0', '203.0.113.255'),
                array('224.0.0.0', '239.255.255.255'),
            );
            foreach ( $ranges as $range ) {
                $start = (int) sprintf('%u', ip2long($range[0]));
                $end = (int) sprintf('%u', ip2long($range[1]));
                if ( $n >= $start && $n <= $end ) {
                    return true;
                }
            }
            return false;
        }
        $packed = @inet_pton($ip);
        if ( $packed === false || strlen($packed) !== 16 ) {
            return true;
        }
        if ( (ord($packed[0]) & 0xFF) === 0xFF ) {
            return true;
        }
        $prefixes = array(
            array('100::', 64),
            array('64:ff9b::', 96),
            array('64:ff9b:1::', 48),
            array('2001:2::', 48),
        );
        foreach ( $prefixes as $prefix ) {
            $want = @inet_pton($prefix[0]);
            if ( $want !== false && self::packedPrefix($packed, $want, $prefix[1]) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param string $packed
     * @param string $want
     * @param int $bits
     */
    private static function packedPrefix($packed, $want, $bits) {
        $bytes = intdiv($bits, 8);
        if ( substr($packed, 0, $bytes) !== substr($want, 0, $bytes) ) {
            return false;
        }
        $rem = $bits % 8;
        if ( $rem === 0 ) {
            return true;
        }
        $mask = (0xFF << (8 - $rem)) & 0xFF;
        return (ord($packed[$bytes]) & $mask) === (ord($want[$bytes]) & $mask);
    }

    /**
     * Return true if the http code is 2xx (success)
     */
    public static function httpSuccess($httpcode) {
        return ($httpcode >= 200) && ($httpcode < 300);
    }

    /**
     * Put as much oomph into setting a cookie as we can
     *
     * @param string $name Cookie name
     * @param string $value Cookie value
     * @param string $domain Cookie domain
     * @param int $expires Unix timestamp for expiration
     * @param bool $partitioned Add Partitioned attribute (CHIPS) for iframe/third-party use
     */
    public static function setCookieStrong($name, $value, $domain, $expires, $partitioned = true) {
        $old_value = U::get($_COOKIE, $name);
        if (is_string($old_value) && U::strlen($old_value) > 1 ) {
            if ( $old_value == $value ) return;
        } else {
            if ( $partitioned && PHP_VERSION_ID >= 80500 ) {
                setcookie(
                    $name,
                    $value,
                    [
                        'expires' => $expires,
                        'path' => '/',
                        'domain' => $domain,
                        'samesite' => 'None',
                        'secure' => true,
                        'partitioned' => true,
                    ]
                );
            } elseif ( $partitioned && PHP_VERSION_ID < 80500 ) {
                $expires_str = gmdate('D, d M Y H:i:s \G\M\T', $expires);
                header(sprintf(
                    'Set-Cookie: %s=%s; expires=%s; path=/; domain=%s; secure; samesite=None; partitioned',
                    $name,
                    rawurlencode($value),
                    $expires_str,
                    $domain
                ));
            } else {
                setcookie(
                    $name,
                    $value,
                    [
                        'expires' => $expires,
                        'path' => '/',
                        'domain' => $domain,
                        'samesite' => 'None',
                        'secure' => true,
                    ]
                );
            }
        }
    }

    /**
     * Identify a documented agentic browser on this request.
     *
     * Returns metadata or false. The result is memoized for this PHP
     * request. This reads headers and the test cookie only: no database,
     * no network, and no cryptographic verification. verified is false
     * until a signature is actually checked. Add a browser by extending
     * the host or token maps.
     *
     * @return array{agent:string, identifier:string, source:string, verified:bool}|false
     */
    public static function detectAgenticBrowser() {
        if ( self::$agenticBrowserResolved ) {
            return self::$agenticBrowser;
        }
        $fake = self::agenticFromFakeCookie();
        if ( is_array($fake) ) {
            self::$agenticBrowser = $fake;
        } else {
            self::$agenticBrowser = self::identifyAgenticBrowser(self::agenticRequestHeaders());
        }
        self::$agenticBrowserResolved = true;
        return self::$agenticBrowser;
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
     * Forget the memoized detection. The next call reads the request again.
     */
    public static function resetAgenticBrowserDetection() {
        self::$agenticBrowserResolved = false;
        self::$agenticBrowser = false;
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
     * @return array{agent:string, identifier:string, source:string, verified:bool}|false
     */
    private static function agenticFromFakeCookie() {
        if ( ! self::fakeAgenticCookieEnabled() ) {
            return false;
        }
        return array(
            'agent' => 'Fake Agentic Browser',
            'identifier' => self::AGENTIC_FAKE_COOKIE,
            'source' => 'cookie',
            'verified' => false,
        );
    }

    /**
     * @param array<string, string> $headers
     * @return array{agent:string, identifier:string, source:string, verified:bool}|false
     */
    private static function identifyAgenticBrowser(array $headers) {
        $signed = self::agenticFromSignatureAgent($headers['Signature-Agent'] ?? '');
        if ( is_array($signed) ) {
            return $signed;
        }
        return self::agenticFromUserAgent($headers['User-Agent'] ?? '');
    }

    /**
     * @return array<string, string>
     */
    private static function agenticRequestHeaders() {
        $headers = array();
        $server = array(
            'HTTP_SIGNATURE_AGENT' => 'Signature-Agent',
            'HTTP_USER_AGENT' => 'User-Agent',
        );
        foreach ( $server as $key => $name ) {
            if ( isset($_SERVER[$key]) && is_string($_SERVER[$key]) && $_SERVER[$key] !== '' ) {
                $headers[$name] = $_SERVER[$key];
            }
        }
        if ( ! function_exists('getallheaders') ) {
            return $headers;
        }
        $all = getallheaders();
        if ( ! is_array($all) ) {
            return $headers;
        }
        foreach ( $all as $name => $value ) {
            if ( ! is_string($name) || ! is_string($value) || $value === '' ) {
                continue;
            }
            if ( strcasecmp($name, 'Signature-Agent') === 0 && ! isset($headers['Signature-Agent']) ) {
                $headers['Signature-Agent'] = $value;
            } else if ( strcasecmp($name, 'User-Agent') === 0 && ! isset($headers['User-Agent']) ) {
                $headers['User-Agent'] = $value;
            }
        }
        return $headers;
    }

    /**
     * @return array{agent:string, identifier:string, source:string, verified:bool}|false
     */
    private static function agenticFromSignatureAgent($header) {
        if ( ! is_string($header) || $header === '' ) {
            return false;
        }
        if ( ! preg_match_all('/"([^"\\\\]*)"/', $header, $matches) ) {
            return false;
        }
        foreach ( $matches[1] as $quoted ) {
            $host = self::httpsOriginHost($quoted);
            if ( $host === null || ! isset(self::$agenticSignatureHosts[$host]) ) {
                continue;
            }
            $known = self::$agenticSignatureHosts[$host];
            return array(
                'agent' => $known['agent'],
                'identifier' => $known['identifier'],
                'source' => 'signature-agent',
                'verified' => false,
            );
        }
        return false;
    }

    /**
     * @return array{agent:string, identifier:string, source:string, verified:bool}|false
     */
    private static function agenticFromUserAgent($header) {
        if ( ! is_string($header) || $header === '' ) {
            return false;
        }
        foreach ( self::$agenticUserAgentTokens as $token => $known ) {
            $pattern = '/(^|[^A-Za-z0-9_-])'.preg_quote($token, '/').'([^A-Za-z0-9_-]|$)/';
            if ( ! preg_match($pattern, $header) ) {
                continue;
            }
            return array(
                'agent' => $known['agent'],
                'identifier' => $known['identifier'],
                'source' => 'user-agent',
                'verified' => false,
            );
        }
        return false;
    }

    /**
     * Host of a quoted https origin, or null when it is not one.
     */
    private static function httpsOriginHost($value) {
        if ( ! is_string($value) ) {
            return null;
        }
        $value = trim($value);
        if ( $value === '' || preg_match('/\s/', $value) ) {
            return null;
        }
        $parts = parse_url($value);
        if ( ! is_array($parts) || ($parts['scheme'] ?? '') !== 'https' ) {
            return null;
        }
        if ( ! isset($parts['host']) || $parts['host'] === '' ) {
            return null;
        }
        if ( isset($parts['user']) || isset($parts['pass']) || isset($parts['port'])
            || isset($parts['query']) || isset($parts['fragment']) ) {
            return null;
        }
        $path = $parts['path'] ?? '';
        if ( $path !== '' && $path !== '/' ) {
            return null;
        }
        return strtolower($parts['host']);
    }

}
