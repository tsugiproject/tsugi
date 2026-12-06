<?php

namespace Tsugi\Services\Lessons;

use Tsugi\Util\Net;

/**
 * Read one JSON Catalog.
 *
 * A JSON Catalog is a JSON Feed 1.1 document used as a list of resources.
 * The reader fetches the URL the author pasted, walks items in order, and
 * returns each item url. It does not store the catalog URL, publication
 * dates, or extension objects.
 */
class JsonCatalog {

    public const FEED_VERSION = 'https://jsonfeed.org/version/1.1';

    private const MAX_BYTES = 1048576;

    private const MAX_REDIRECTS = 5;

    private const TIMEOUT_SECONDS = 10;

    /**
     * Fetch a catalog URL and return the items an author can choose.
     *
     * @param string $url
     * @return array{ok:bool, error?:string, title?:string, description?:string, home_page_url?:string, items?:array<int, array{id:string, url:string, title:string, content_text:string}>}
     */
    public static function fetch($url) {
        if ( ! is_string($url) ) {
            return self::fail('Enter a catalog URL.');
        }
        $url = trim($url);
        $loaded = self::httpGet($url);
        if ( empty($loaded['ok']) ) {
            $message = isset($loaded['error']) && is_string($loaded['error'])
                ? $loaded['error']
                : 'Could not load that catalog.';
            return self::fail($message);
        }
        $body = isset($loaded['body']) && is_string($loaded['body']) ? $loaded['body'] : '';
        return self::parse($body);
    }

    /**
     * Decode a catalog document. Unknown fields and extension objects are ignored.
     *
     * @param string $json
     * @return array{ok:bool, error?:string, title?:string, description?:string, home_page_url?:string, items?:array<int, array{id:string, url:string, title:string, content_text:string}>}
     */
    public static function parse($json) {
        if ( ! is_string($json) ) {
            return self::fail('That is not a JSON Catalog.');
        }
        if ( str_starts_with($json, "\xEF\xBB\xBF") ) {
            $json = substr($json, 3);
        }
        try {
            $data = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch ( \JsonException $e ) {
            return self::fail('That is not a JSON Catalog.');
        }
        if ( ! is_array($data) || array_is_list($data) ) {
            return self::fail('That is not a JSON Catalog.');
        }
        if ( ! isset($data['version']) || $data['version'] !== self::FEED_VERSION ) {
            return self::fail('That catalog is not JSON Feed 1.1.');
        }
        if ( ! isset($data['title']) || ! is_string($data['title']) || trim($data['title']) === '' ) {
            return self::fail('That catalog has no title.');
        }
        if ( ! isset($data['items']) || ! is_array($data['items']) || ! array_is_list($data['items']) ) {
            return self::fail('That catalog has no item list.');
        }

        $items = array();
        foreach ( $data['items'] as $item ) {
            $parsed = self::parseItem($item);
            if ( $parsed !== null ) {
                $items[] = $parsed;
            }
        }
        if ( $data['items'] !== array() && $items === array() ) {
            return self::fail('That catalog has no items that can be chosen.');
        }

        $out = array(
            'ok' => true,
            'title' => $data['title'],
            'items' => $items,
        );
        if ( isset($data['description']) && is_string($data['description']) && $data['description'] !== '' ) {
            $out['description'] = $data['description'];
        }
        if ( isset($data['home_page_url']) && is_string($data['home_page_url'])
            && self::absoluteHttpUrl($data['home_page_url']) ) {
            $out['home_page_url'] = trim($data['home_page_url']);
        }
        return $out;
    }

    /**
     * One catalog URL per line. Blank lines are skipped. Duplicates are dropped.
     *
     * @param string $text
     * @return array{ok:bool, error?:string, urls?:array<int, string>}
     */
    public static function urlsFromText($text) {
        if ( ! is_string($text) ) {
            return self::fail('Enter catalog URLs, one per line.');
        }
        $urls = array();
        $seen = array();
        $line_no = 0;
        foreach ( preg_split("/\r\n|\n|\r/", $text) as $line ) {
            $line_no++;
            if ( ! is_string($line) ) {
                continue;
            }
            $line = trim($line);
            if ( $line === '' ) {
                continue;
            }
            $error = self::urlError($line);
            if ( $error !== null ) {
                return self::fail('Line '.$line_no.': '.$error);
            }
            if ( isset($seen[$line]) ) {
                continue;
            }
            if ( count($urls) >= 50 ) {
                return self::fail('A course can have at most 50 catalogs.');
            }
            $seen[$line] = true;
            $urls[] = $line;
        }
        return array('ok' => true, 'urls' => $urls);
    }

    /**
     * Catalog URLs already stored on a course document.
     *
     * @param mixed $value
     * @return array<int, string>
     */
    public static function urlsFromDocument($value) {
        $urls = array();
        foreach ( self::entriesFromDocument($value) as $entry ) {
            $urls[] = $entry['url'];
        }
        return $urls;
    }

    /**
     * Named catalogs stored on a course document.
     * A plain URL string is kept, and its name is that URL.
     *
     * @param mixed $value
     * @return array<int, array{name:string, url:string}>
     */
    public static function entriesFromDocument($value) {
        if ( ! is_array($value) || ! array_is_list($value) ) {
            return array();
        }
        $entries = array();
        $seen = array();
        foreach ( $value as $item ) {
            $entry = self::entryFromStored($item);
            if ( $entry === null || isset($seen[$entry['url']]) ) {
                continue;
            }
            $seen[$entry['url']] = true;
            $entries[] = $entry;
            if ( count($entries) >= 50 ) {
                break;
            }
        }
        return $entries;
    }

    /**
     * Catalogs stored on a lessons document, including a JSON-decoded object.
     *
     * @param mixed $lessons
     * @return array<int, array{name:string, url:string}>
     */
    public static function entriesFromLessons($lessons) {
        if ( is_object($lessons) && isset($lessons->catalogs) ) {
            return self::entriesFromValue($lessons->catalogs);
        }
        if ( is_array($lessons) && array_key_exists('catalogs', $lessons) ) {
            return self::entriesFromValue($lessons['catalogs']);
        }
        return array();
    }

    /**
     * Normalize a stored catalog list. Objects are the shape json_decode leaves
     * on a Lessons document.
     *
     * @param mixed $value
     * @return array<int, array{name:string, url:string}>
     */
    public static function entriesFromValue($value) {
        if ( is_object($value) ) {
            $value = get_object_vars($value);
        }
        if ( ! is_array($value) ) {
            return array();
        }
        $list = array();
        foreach ( $value as $item ) {
            if ( is_object($item) ) {
                $list[] = get_object_vars($item);
            } else {
                $list[] = $item;
            }
        }
        return self::entriesFromDocument($list);
    }

    /**
     * Destination catalogs stay. Imported URLs that are new are appended, in order.
     * A URL already on the destination keeps its existing name and position.
     *
     * @param mixed $existing
     * @param mixed $incoming
     * @return array<int, array{name:string, url:string}>
     */
    public static function mergeEntries($existing, $incoming) {
        $base = self::entriesFromValue($existing);
        $seen = array();
        foreach ( $base as $entry ) {
            $seen[$entry['url']] = true;
        }
        foreach ( self::entriesFromValue($incoming) as $entry ) {
            if ( isset($seen[$entry['url']]) ) {
                continue;
            }
            if ( count($base) >= 50 ) {
                break;
            }
            $seen[$entry['url']] = true;
            $base[] = $entry;
        }
        return $base;
    }

    /**
     * Add, edit, delete, or reorder the course catalog list.
     *
     * @param mixed $stored
     * @param array<string, mixed> $post
     * @return array<int, array{name:string, url:string}>
     */
    public static function apply($stored, array $post) {
        $entries = self::entriesFromDocument($stored);
        $action = isset($post['catalog_action']) && is_string($post['catalog_action']) ? $post['catalog_action'] : '';
        if ( $action === 'delete' ) {
            $index = self::postedIndex($post, $entries);
            array_splice($entries, $index, 1);
            return $entries;
        }
        if ( $action === 'move' ) {
            $index = self::postedIndex($post, $entries);
            $dir = (isset($post['move_dir']) && $post['move_dir'] === 'up') ? -1 : 1;
            $swap = $index + $dir;
            if ( ! isset($entries[$swap]) ) {
                throw new \InvalidArgumentException('That catalog is not in the list.');
            }
            $row = $entries[$index];
            $entries[$index] = $entries[$swap];
            $entries[$swap] = $row;
            return $entries;
        }
        if ( $action !== 'save' ) {
            throw new \InvalidArgumentException('Could not save catalogs.');
        }
        $row = self::entryFromPost($post);
        $index = null;
        if ( isset($post['catalog_index']) && is_string($post['catalog_index']) && $post['catalog_index'] !== '' ) {
            $index = self::postedIndex($post, $entries);
        }
        foreach ( $entries as $i => $entry ) {
            if ( $entry['url'] === $row['url'] && $i !== $index ) {
                throw new \InvalidArgumentException('That catalog URL is already in the list.');
            }
        }
        if ( $index === null ) {
            if ( count($entries) >= 50 ) {
                throw new \InvalidArgumentException('A course can have at most 50 catalogs.');
            }
            $entries[] = $row;
        } else {
            $entries[$index] = $row;
        }
        return $entries;
    }

    /**
     * Lesson saves do not edit the course catalog list. Settings does.
     *
     * @param array<string, mixed> $lessons
     * @param mixed $stored
     * @return array<string, mixed>
     */
    public static function keepStoredCatalogs(array $lessons, $stored) {
        $entries = self::entriesFromDocument($stored);
        if ( $entries ) {
            $lessons['catalogs'] = $entries;
        } else {
            unset($lessons['catalogs']);
        }
        return $lessons;
    }

    /**
     * @param mixed $item
     * @return array{name:string, url:string}|null
     */
    private static function entryFromStored($item) {
        $name = '';
        $url = '';
        if ( is_string($item) ) {
            $url = trim($item);
            $name = $url;
        } else if ( is_array($item) ) {
            $url = isset($item['url']) && is_string($item['url']) ? trim($item['url']) : '';
            $name = isset($item['name']) && is_string($item['name']) ? trim($item['name']) : '';
            if ( $name === '' ) {
                $name = $url;
            }
        } else {
            return null;
        }
        if ( $url === '' || self::urlError($url) !== null ) {
            return null;
        }
        if ( strlen($name) > 200 ) {
            $name = self::clipUtf8($name, 200);
        }
        return array('name' => $name, 'url' => $url);
    }

    /**
     * @param array<string, mixed> $post
     * @return array{name:string, url:string}
     */
    private static function entryFromPost(array $post) {
        $name = isset($post['name']) && is_string($post['name']) ? trim($post['name']) : '';
        $url = isset($post['url']) && is_string($post['url']) ? trim($post['url']) : '';
        if ( $name === '' ) {
            throw new \InvalidArgumentException('Enter a name.');
        }
        if ( strlen($name) > 200 ) {
            throw new \InvalidArgumentException('That name is too long.');
        }
        $error = self::urlError($url);
        if ( $error !== null ) {
            throw new \InvalidArgumentException($error);
        }
        return array('name' => $name, 'url' => $url);
    }

    /**
     * @param array<string, mixed> $post
     * @param array<int, mixed> $entries
     */
    private static function postedIndex(array $post, array $entries) {
        $raw = isset($post['catalog_index']) && is_string($post['catalog_index']) ? $post['catalog_index'] : '';
        if ( $raw === '' || ! ctype_digit($raw) ) {
            throw new \InvalidArgumentException('That catalog is not in the list.');
        }
        $index = (int) $raw;
        if ( ! isset($entries[$index]) ) {
            throw new \InvalidArgumentException('That catalog is not in the list.');
        }
        return $index;
    }

    /**
     * Whether a string is an absolute http(s) catalog URL.
     * This does not resolve the host. Fetch still refuses blocked addresses.
     *
     * @param string $url
     * @return string|null
     */
    public static function urlError($url) {
        if ( ! is_string($url) ) {
            return 'That catalog URL must be http or https.';
        }
        $url = trim($url);
        if ( $url === '' ) {
            return 'Enter a catalog URL.';
        }
        if ( ! self::absoluteHttpUrl($url) ) {
            return 'That catalog URL must be http or https.';
        }
        return null;
    }

    /**
     * @param mixed $item
     * @return array{id:string, url:string, title:string, content_text:string}|null
     */
    private static function parseItem($item) {
        if ( ! is_array($item) || array_is_list($item) ) {
            return null;
        }
        foreach ( array('id', 'url', 'title', 'content_text') as $key ) {
            if ( ! isset($item[$key]) || ! is_string($item[$key]) ) {
                return null;
            }
        }
        $url = trim($item['url']);
        if ( $item['id'] === '' || ! self::absoluteHttpUrl($url) ) {
            return null;
        }
        return array(
            'id' => $item['id'],
            'url' => $url,
            'title' => $item['title'],
            'content_text' => $item['content_text'],
        );
    }

    /**
     * @param string $url
     * @return string|null An error message, or null when the URL may be fetched.
     */
    /**
     * One resolution for the address check and the connection.
     *
     * @param string $url
     * @return array{error:?string, ips:array<int, string>}
     */
    private static function approvedForFetch($url) {
        $none = array('ips' => array());
        if ( $url === '' ) {
            return $none + array('error' => 'Enter a catalog URL.');
        }
        if ( ! self::absoluteHttpUrl($url) ) {
            return $none + array('error' => 'That catalog URL must be http or https.');
        }
        $parts = parse_url($url);
        $host = is_array($parts) && isset($parts['host']) ? self::hostName($parts['host']) : '';
        if ( $host === '' ) {
            return $none + array('error' => 'That catalog URL must be http or https.');
        }
        $ips = self::hostAddresses($host);
        if ( $ips === array() ) {
            return $none + array('error' => 'Could not find that catalog host.');
        }
        foreach ( $ips as $ip ) {
            if ( self::ipIsBlocked($ip) ) {
                return $none + array('error' => 'That catalog address is not allowed.');
            }
        }
        return array('error' => null, 'ips' => $ips);
    }

    /**
     * Absolute http or https URL with a host and no userinfo.
     *
     * @param string $url
     */
    private static function absoluteHttpUrl($url) {
        if ( ! is_string($url) ) {
            return false;
        }
        $url = trim($url);
        if ( $url === '' || strlen($url) > 2048 ) {
            return false;
        }
        if ( preg_match('/[\x00-\x20]/', $url) ) {
            return false;
        }
        $parts = parse_url($url);
        if ( ! is_array($parts) ) {
            return false;
        }
        $scheme = isset($parts['scheme']) ? strtolower($parts['scheme']) : '';
        if ( $scheme !== 'http' && $scheme !== 'https' ) {
            return false;
        }
        if ( isset($parts['user']) || isset($parts['pass']) ) {
            return false;
        }
        $host = isset($parts['host']) ? self::hostName($parts['host']) : '';
        return $host !== '';
    }

    /**
     * @param string $host
     */
    private static function hostName($host) {
        $host = strtolower(trim($host));
        if ( str_starts_with($host, '[') && str_ends_with($host, ']') ) {
            $host = substr($host, 1, -1);
        }
        return $host;
    }

    /**
     * @param string $host
     * @return array<int, string>
     */
    private static function hostAddresses($host) {
        if ( filter_var($host, FILTER_VALIDATE_IP) ) {
            return array($host);
        }
        if ( preg_match('/^\d+$/', $host) ) {
            $n = (int) $host;
            if ( $n >= 0 && $n <= 4294967295 ) {
                return array(long2ip($n));
            }
            return array();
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
     * Block link-local and other reserved addresses. Loopback and private
     * ranges stay allowed so a catalog on this machine can be loaded.
     *
     * @param string $ip
     */
    private static function ipIsBlocked($ip) {
        if ( filter_var($ip, FILTER_VALIDATE_IP) === false ) {
            return true;
        }
        if ( self::ipIsLoopback($ip) ) {
            return false;
        }
        $mapped = self::mappedV4($ip);
        if ( $mapped !== null ) {
            return self::ipIsBlocked($mapped);
        }
        if ( filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_RES_RANGE) === false ) {
            return true;
        }
        return false;
    }

    /**
     * @param string $ip
     */
    private static function ipIsLoopback($ip) {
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
     * @param string $url
     * @return array{ok:bool, error?:string, body?:string}
     */
    private static function httpGet($url) {
        if ( ! function_exists('curl_init') ) {
            return array('ok' => false, 'error' => 'Could not load that catalog.');
        }
        $current = $url;
        for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
            $approved = self::approvedForFetch($current);
            if ( $approved['error'] !== null ) {
                return array('ok' => false, 'error' => $approved['error']);
            }
            $resp = self::curlOnce($current, $approved['ips']);
            if ( empty($resp['ok']) ) {
                return array(
                    'ok' => false,
                    'error' => isset($resp['error']) ? $resp['error'] : 'Could not load that catalog.',
                );
            }
            $code = isset($resp['status']) ? (int) $resp['status'] : 0;
            if ( $code >= 300 && $code < 400 ) {
                $location = isset($resp['location']) ? trim($resp['location']) : '';
                if ( $location === '' ) {
                    return array('ok' => false, 'error' => 'That catalog redirected without a destination.');
                }
                if ( $hop === self::MAX_REDIRECTS ) {
                    return array('ok' => false, 'error' => 'That catalog redirected too many times.');
                }
                $current = self::resolveRedirect($current, $location);
                continue;
            }
            if ( $code !== 200 ) {
                $shown = $code > 0 ? $code : 'no response';
                return array('ok' => false, 'error' => 'That catalog returned HTTP '.$shown.'.');
            }
            $body = isset($resp['body']) && is_string($resp['body']) ? $resp['body'] : '';
            return array('ok' => true, 'body' => $body);
        }
        return array('ok' => false, 'error' => 'That catalog redirected too many times.');
    }

    /**
     * @param string $url
     * @param array<int, string> $ips Addresses already accepted by approvedForFetch.
     * @return array{ok:bool, error?:string, status?:int, location?:string, body?:string}
     */
    private static function curlOnce($url, array $ips) {
        $parts = parse_url($url);
        $host = is_array($parts) && isset($parts['host']) ? self::hostName($parts['host']) : '';
        $scheme = is_array($parts) && isset($parts['scheme']) ? strtolower($parts['scheme']) : 'http';
        $port = is_array($parts) && isset($parts['port']) ? (int) $parts['port'] : ($scheme === 'https' ? 443 : 80);
        $pinned = self::resolvePins($host, $port, $ips);
        if ( $pinned === null ) {
            return array('ok' => false, 'error' => 'That catalog address is not allowed.');
        }
        if ( $pinned === array() ) {
            return array('ok' => false, 'error' => 'Could not find that catalog host.');
        }

        $ch = curl_init();
        if ( $ch === false ) {
            return array('ok' => false, 'error' => 'Could not load that catalog.');
        }
        $tooBig = false;
        $received = '';
        $status = 0;
        $location = '';
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, false);
        curl_setopt($ch, CURLOPT_HEADER, false);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false);
        if ( defined('CURLOPT_PROTOCOLS') && defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS') ) {
            curl_setopt($ch, CURLOPT_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }
        if ( defined('CURLOPT_REDIR_PROTOCOLS') && defined('CURLPROTO_HTTP') && defined('CURLPROTO_HTTPS') ) {
            curl_setopt($ch, CURLOPT_REDIR_PROTOCOLS, CURLPROTO_HTTP | CURLPROTO_HTTPS);
        }
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, self::TIMEOUT_SECONDS);
        curl_setopt($ch, CURLOPT_USERAGENT, Net::getUserAgent());
        curl_setopt($ch, CURLOPT_HTTPHEADER, array(
            'Accept: application/feed+json, application/json;q=0.9, */*;q=0.1',
        ));
        if ( Net::$VERIFY_PEER ) {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 2);
        } else {
            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
            curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        }
        curl_setopt($ch, CURLOPT_RESOLVE, $pinned);
        curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($ch, $header) use (&$status, &$location) {
            if ( preg_match('#^HTTP/\S+\s+(\d+)#', $header, $match) ) {
                $status = (int) $match[1];
                $location = '';
            } else if ( stripos($header, 'Location:') === 0 ) {
                $location = trim(substr($header, 9));
            }
            return strlen($header);
        });
        curl_setopt($ch, CURLOPT_WRITEFUNCTION, function ($ch, $data) use (&$received, &$tooBig) {
            $received .= $data;
            if ( strlen($received) > self::MAX_BYTES ) {
                $tooBig = true;
                return 0;
            }
            return strlen($data);
        });

        $ok = curl_exec($ch);
        $errno = curl_errno($ch);
        if ( $status === 0 ) {
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        }
        if ( $tooBig ) {
            return array('ok' => false, 'error' => 'That catalog is too large.');
        }
        if ( $ok === false ) {
            if ( $errno === CURLE_OPERATION_TIMEDOUT ) {
                return array('ok' => false, 'error' => 'That catalog took too long to respond.');
            }
            return array('ok' => false, 'error' => 'Could not load that catalog.');
        }
        return array(
            'ok' => true,
            'status' => $status,
            'location' => $location,
            'body' => $received,
        );
    }

    /**
     * @param string $base
     * @param string $location
     */
    private static function resolveRedirect($base, $location) {
        $location = trim($location);
        if ( $location === '' ) {
            return $location;
        }
        if ( preg_match('#^[a-z][a-z0-9+.-]*:#i', $location) ) {
            return $location;
        }
        $parts = parse_url($base);
        if ( ! is_array($parts) || empty($parts['scheme']) || empty($parts['host']) ) {
            return $location;
        }
        $origin = $parts['scheme'].'://'.$parts['host'];
        if ( isset($parts['port']) ) {
            $origin .= ':'.$parts['port'];
        }
        if ( str_starts_with($location, '//') ) {
            return $parts['scheme'].':'.$location;
        }
        if ( str_starts_with($location, '/') ) {
            return $origin.$location;
        }
        $path = isset($parts['path']) && is_string($parts['path']) && $parts['path'] !== '' ? $parts['path'] : '/';
        if ( str_starts_with($location, '?') ) {
            return $origin.$path.$location;
        }
        if ( str_starts_with($location, '#') ) {
            $query = isset($parts['query']) && is_string($parts['query']) ? '?'.$parts['query'] : '';
            return $origin.$path.$query.$location;
        }
        $dir = preg_replace('#/[^/]*$#', '/', $path);
        if ( ! is_string($dir) || $dir === '' ) {
            $dir = '/';
        }
        return $origin.$dir.$location;
    }

    /**
     * Pin every approved address so cURL does not resolve the host again.
     * Null means one of the addresses is blocked.
     *
     * @param string $host
     * @param int $port
     * @param array<int, string> $ips
     * @return array<int, string>|null
     */
    private static function resolvePins($host, $port, array $ips) {
        if ( $host === '' || $ips === array() ) {
            return array();
        }
        $pinned = array();
        foreach ( $ips as $ip ) {
            if ( ! is_string($ip) || self::ipIsBlocked($ip) ) {
                return null;
            }
            if ( filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) ) {
                $pinned[] = $host.':'.$port.':['.$ip.']';
            } else if ( filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) ) {
                $pinned[] = $host.':'.$port.':'.$ip;
            } else {
                return null;
            }
        }
        return $pinned;
    }

    /**
     * Cut at the last complete UTF-8 character that fits in $max bytes.
     *
     * @param string $text
     * @param int $max
     */
    private static function clipUtf8($text, $max) {
        if ( strlen($text) <= $max ) {
            return $text;
        }
        $text = substr($text, 0, $max);
        $i = strlen($text) - 1;
        while ( $i >= 0 && (ord($text[$i]) & 0xC0) === 0x80 ) {
            $i--;
        }
        if ( $i < 0 ) {
            return '';
        }
        $lead = ord($text[$i]);
        $need = 1;
        if ( ($lead & 0xE0) === 0xC0 ) {
            $need = 2;
        } else if ( ($lead & 0xF0) === 0xE0 ) {
            $need = 3;
        } else if ( ($lead & 0xF8) === 0xF0 ) {
            $need = 4;
        }
        if ( strlen($text) - $i < $need ) {
            $text = substr($text, 0, $i);
        }
        return $text;
    }

    /**
     * @param string $error
     * @return array{ok:bool, error:string}
     */
    private static function fail($error) {
        return array('ok' => false, 'error' => $error);
    }

}
