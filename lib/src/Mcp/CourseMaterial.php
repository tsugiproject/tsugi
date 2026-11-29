<?php

namespace Tsugi\Mcp;

use Tsugi\Blob\BlobUtil;
use Tsugi\Controllers\Calendar;
use Tsugi\Controllers\Lessons;
use Tsugi\Controllers\Outline;
use Tsugi\Controllers\Tool;
use Tsugi\Core\LTIX;
use Tsugi\Core\Manifest;
use Tsugi\Core\ReqScope;
use Tsugi\Services\CourseNav\CourseNav;
use Tsugi\Services\Files\FileRepository;
use Tsugi\Services\Lessons\LessonsService;
use Tsugi\Services\Pages\PageRepository;
use Tsugi\Util\CCFileBase;

/**
 * Student-visible pages and files for one course.
 *
 * Pages are the published ones. Files are the ones a course member can open:
 * Student, Public, and anything that is not in Private. Private is instructor
 * only, even with a link, so it is left out. This class only reads.
 */
class CourseMaterial {

    /** Text included with a file. Larger text files are marked truncated. */
    private const MAX_TEXT_BYTES = 262144;

    /** Do not load a blob bigger than this while looking for text. */
    private const MAX_READ_BYTES = 1048576;

    /**
     * @return list<array{
     *   page_id: int,
     *   title: string,
     *   logical_key: string,
     *   href: string|null,
     *   url: string|null,
     *   is_main: bool,
     *   body: string
     * }>
     */
    public static function pages(int $contextId) {
        if ( $contextId < 1 ) {
            return array();
        }
        LTIX::getConnection();
        $pages = array();
        foreach ( PageRepository::listPublished($contextId) as $row ) {
            if ( ! is_array($row) ) {
                continue;
            }
            $pageId = (int) ($row['page_id'] ?? 0);
            if ( $pageId < 1 ) {
                continue;
            }
            $title = is_string($row['title'] ?? null) ? $row['title'] : '';
            $key = is_string($row['logical_key'] ?? null) ? $row['logical_key'] : '';
            $body = is_string($row['body'] ?? null) ? $row['body'] : '';
            $href = PageRepository::hrefForLogicalKey($key);
            $pages[] = array(
                'page_id' => $pageId,
                'title' => $title,
                'logical_key' => $key,
                'href' => $href,
                'url' => self::courseUrl($contextId, $href),
                'is_main' => (int) ($row['is_main'] ?? 0) === 1,
                'body' => self::readableHtml($body, $contextId),
            );
        }
        return $pages;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public static function files(int $contextId) {
        if ( $contextId < 1 ) {
            return array();
        }
        LTIX::getConnection();
        $linkId = FileRepository::existingLinkId($contextId);
        if ( $linkId < 1 ) {
            return array();
        }
        $files = array();
        foreach ( FileRepository::allItems($linkId, $contextId) as $row ) {
            if ( ! is_array($row) ) {
                continue;
            }
            $meta = FileRepository::decodeMeta($row);
            if ( $meta['kind'] !== FileRepository::KIND_FILE ) {
                continue;
            }
            if ( FileRepository::isPrivatePath($meta['folder']) ) {
                continue;
            }
            $path = FileRepository::pathFromFileRow($row);
            if ( ! is_string($path) || $path === '' ) {
                continue;
            }
            $name = isset($row['file_name']) && is_string($row['file_name']) ? $row['file_name'] : $path;
            $storedType = isset($row['contenttype']) && is_string($row['contenttype']) ? $row['contenttype'] : '';
            $type = BlobUtil::downloadContentType($name, $storedType);
            $length = isset($row['bytelen']) ? (int) $row['bytelen'] : 0;
            $href = FileRepository::hrefForPath($path);
            $item = array(
                'path' => $path,
                'name' => $name,
                'href' => $href,
                'url' => self::courseUrl($contextId, $href),
                'content_type' => $type,
                'byte_length' => $length,
            );
            $sha = isset($row['file_sha256']) ? $row['file_sha256'] : '';
            $text = self::fileText($sha, $contextId, $name, $storedType, $length);
            if ( $text === null ) {
                $item['binary'] = true;
            } else if ( $text === false ) {
                $item['unreadable'] = true;
            } else {
                if ( $text['content'] !== '' || ! $text['truncated'] ) {
                    $item['content'] = $text['content'];
                }
                if ( $text['truncated'] ) {
                    $item['truncated'] = true;
                }
                if ( $length < 1 ) {
                    $item['byte_length'] = $text['bytes'];
                }
            }
            $files[] = $item;
        }
        usort($files, function ($a, $b) {
            return strcasecmp((string) $a['path'], (string) $b['path']);
        });
        return $files;
    }

    /**
     * The student outline for one course.
     *
     * html is the outline tree, every visible module and the links the page
     * builds. The site header and footer are not part of it. Hidden modules
     * stay out. Login-only modules stay in, because this user is logged in.
     * Unpublished links stay out. This does not start a session.
     *
     * @return array{url: string|null, html: string}
     */
    public static function outline(int $contextId, int $userId) {
        return array(
            'url' => self::courseUrl($contextId, '/outline'),
            'html' => self::outlineHtml($contextId, $userId),
        );
    }

    /**
     * The calendar due-date list for one course. This is View all, not the month grid.
     *
     * Late, Up next, Upcoming, and Completed follow this user's scores.
     * Each link opens the module in the course's default reading view.
     *
     * @return array{url: string|null, html: string}
     */
    public static function dueDates(int $contextId, int $userId) {
        return array(
            'url' => self::courseUrl($contextId, '/calendar?view=list'),
            'html' => self::dueDatesHtml($contextId, $userId),
        );
    }

    /**
     * Logged-in browser URL for a course path such as /pages/week-one.
     *
     * The student must already be logged in. This does not add a session id.
     *
     * @param mixed $href
     * @return string|null
     */
    private static function courseUrl(int $contextId, $href) {
        global $CFG;
        if ( $contextId < 1 || ! is_string($href) || $href === '' || $href[0] !== '/' ) {
            return null;
        }
        $root = (isset($CFG->wwwroot) && is_string($CFG->wwwroot)) ? rtrim($CFG->wwwroot, '/') : '';
        if ( $root === '' ) {
            return null;
        }
        return $root . '/courses/' . $contextId . $href;
    }

    /**
     * Course-relative links, so a page and a file can be read together.
     */
    private static function readableHtml(string $html, int $contextId) {
        $html = FileRepository::rewriteDownloadHrefsToPaths($html, $contextId);
        foreach ( CCFileBase::TOKEN_ALIASES as $token ) {
            $html = str_replace($token . '/', '/', $html);
            $html = str_replace($token, '/', $html);
        }
        return $html;
    }

    /**
     * Text contents, null when the file is binary, false when it cannot be read.
     *
     * @param mixed $sha
     * @return array{content: string, truncated: bool, bytes: int}|false|null
     */
    private static function fileText($sha, int $contextId, string $name, string $storedType, int $length) {
        if ( self::knownBinary($name, $storedType) ) {
            return null;
        }
        if ( $length > self::MAX_READ_BYTES ) {
            return self::textPrefix($sha, $contextId, $name, $storedType, $length);
        }
        if ( ! FileRepository::isSha256($sha) ) {
            return false;
        }
        try {
            $payload = FileRepository::readExportPayload($sha, $contextId);
        } catch ( \Throwable ) {
            return false;
        }
        if ( ! is_array($payload) || ! is_string($payload['bytes'] ?? null) ) {
            return false;
        }
        $bytes = $payload['bytes'];
        if ( self::knownBinary($name, $storedType) || ! self::isText($bytes) ) {
            return null;
        }
        $truncated = strlen($bytes) > self::MAX_TEXT_BYTES;
        $content = $truncated ? self::clip($bytes) : $bytes;
        return array(
            'content' => $content,
            'truncated' => $truncated,
            'bytes' => strlen($bytes),
        );
    }

    /**
     * First 256KB of a text file that is too large to load whole.
     *
     * @param mixed $sha
     * @return array{content: string, truncated: bool, bytes: int}|false|null
     */
    private static function textPrefix($sha, int $contextId, string $name, string $storedType, int $length) {
        if ( ! FileRepository::isSha256($sha) ) {
            return false;
        }
        try {
            // Three extra bytes so a character split by the 256KB cut can be finished
            // and then trimmed back to a character boundary.
            $prefix = FileRepository::readBytePrefix($sha, $contextId, self::MAX_TEXT_BYTES + 3);
        } catch ( \Throwable ) {
            return false;
        }
        if ( ! is_string($prefix) ) {
            return false;
        }
        if ( self::knownBinary($name, $storedType) ) {
            return null;
        }
        $prefix = self::acceptedPrefix($prefix, self::MAX_TEXT_BYTES);
        if ( $prefix === null ) {
            return null;
        }
        return array(
            'content' => $prefix,
            'truncated' => true,
            'bytes' => $length,
        );
    }

    private static function knownBinary(string $name, string $contentType) {
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $binaryExt = array(
            'pdf', 'png', 'jpg', 'jpeg', 'gif', 'webp', 'bmp', 'ico',
            'zip', 'gz', 'tgz', 'tar', '7z', 'rar',
            'doc', 'docx', 'ppt', 'pptx', 'xls', 'xlsx', 'odt', 'odp', 'ods',
            'mp3', 'mp4', 'mov', 'wav', 'avi', 'webm',
            'woff', 'woff2', 'ttf', 'eot', 'bin', 'exe',
        );
        if ( in_array($ext, $binaryExt, true) ) {
            return true;
        }
        $type = strtolower(trim($contentType));
        $semi = strpos($type, ';');
        if ( $semi !== false ) {
            $type = trim(substr($type, 0, $semi));
        }
        if ( $type === '' || $type === 'application/octet-stream' ) {
            return false;
        }
        if ( strpos($type, 'text/') === 0 ) {
            return false;
        }
        if ( in_array($type, array(
            'application/json',
            'application/xml',
            'application/javascript',
            'text/javascript',
            'image/svg+xml',
            'application/xhtml+xml',
        ), true) ) {
            return false;
        }
        if ( strpos($type, 'image/') === 0 || strpos($type, 'audio/') === 0 || strpos($type, 'video/') === 0 ) {
            return true;
        }
        if ( strpos($type, 'pdf') !== false || strpos($type, 'zip') !== false || strpos($type, 'officedocument') !== false ) {
            return true;
        }
        return false;
    }

    private static function isText(string $bytes) {
        if ( $bytes === '' ) {
            return true;
        }
        if ( strpos($bytes, "\0") !== false ) {
            return false;
        }
        return mb_check_encoding($bytes, 'UTF-8');
    }

    private static function clip(string $bytes) {
        return self::utf8Prefix($bytes, self::MAX_TEXT_BYTES);
    }

    /**
     * A text prefix of at most $max bytes, or null when those bytes are not text.
     *
     * The check runs before the cut. mb_strcut() walks backward over a run of
     * continuation bytes, so clipping first can turn a bad prefix into ASCII
     * that then looks like text.
     *
     * @return string|null
     */
    private static function acceptedPrefix(string $bytes, int $max) {
        if ( $max < 1 ) {
            return null;
        }
        if ( strlen($bytes) > $max ) {
            $bytes = self::dropIncompleteUtf8Tail($bytes);
        }
        if ( strlen($bytes) <= $max ) {
            return self::isText($bytes) ? $bytes : null;
        }
        $head = substr($bytes, 0, $max);
        if ( self::isText($head) ) {
            return $head;
        }
        $trimmed = self::dropIncompleteUtf8Tail($head);
        if ( ! self::isText($trimmed) ) {
            return null;
        }
        $leadAt = strlen($trimmed);
        $need = self::utf8CharLengthAt($bytes, $leadAt);
        if ( $need < 2 || ! self::isText($trimmed.substr($bytes, $leadAt, $need)) ) {
            return null;
        }
        return $trimmed;
    }

    /**
     * Byte length of the UTF-8 character starting at $offset, or 0.
     */
    private static function utf8CharLengthAt(string $bytes, int $offset) {
        $len = strlen($bytes);
        if ( $offset < 0 || $offset >= $len ) {
            return 0;
        }
        $lead = ord($bytes[$offset]);
        $need = 0;
        if ( ($lead & 0xE0) === 0xC0 ) {
            $need = 2;
        } else if ( ($lead & 0xF0) === 0xE0 ) {
            $need = 3;
        } else if ( ($lead & 0xF8) === 0xF0 ) {
            $need = 4;
        }
        if ( $need < 2 || ($offset + $need) > $len ) {
            return 0;
        }
        for ( $j = 1; $j < $need; $j++ ) {
            if ( (ord($bytes[$offset + $j]) & 0xC0) !== 0x80 ) {
                return 0;
            }
        }
        return $need;
    }

    /**
     * At most $max bytes, ending on a UTF-8 character boundary.
     *
     * Used after the bytes are already known to be valid text.
     */
    private static function utf8Prefix(string $bytes, int $max) {
        if ( $max < 1 ) {
            return '';
        }
        if ( strlen($bytes) > $max ) {
            $bytes = self::dropIncompleteUtf8Tail($bytes);
        }
        if ( function_exists('mb_strcut') ) {
            return mb_strcut($bytes, 0, $max, 'UTF-8');
        }
        return substr($bytes, 0, $max);
    }

    /**
     * Drop a UTF-8 character that was cut off at the end of $bytes.
     */
    private static function dropIncompleteUtf8Tail(string $bytes) {
        $len = strlen($bytes);
        if ( $len === 0 ) {
            return $bytes;
        }
        $i = $len - 1;
        $cont = 0;
        while ( $i >= 0 && $cont < 3 && (ord($bytes[$i]) & 0xC0) === 0x80 ) {
            $cont++;
            $i--;
        }
        if ( $i < 0 ) {
            return $bytes;
        }
        $lead = ord($bytes[$i]);
        $need = 0;
        if ( ($lead & 0xE0) === 0xC0 ) {
            $need = 2;
        } else if ( ($lead & 0xF0) === 0xE0 ) {
            $need = 3;
        } else if ( ($lead & 0xF8) === 0xF0 ) {
            $need = 4;
        } else {
            return $bytes;
        }
        if ( ($cont + 1) < $need ) {
            return substr($bytes, 0, $i);
        }
        return $bytes;
    }

    /**
     * Render the outline while this request looks like /courses/{id}/outline.
     *
     * The lesson loader keeps login-only modules only when the legacy user id
     * is set. That id is set for the load and cleared before render, so the
     * instructor check never loads a membership into the session.
     */
    private static function outlineHtml(int $contextId, int $userId) {
        if ( $contextId < 1 ) {
            return '';
        }
        $savedUri = $_SERVER['REQUEST_URI'] ?? null;
        $_SERVER['REQUEST_URI'] = self::courseRequestPath($contextId, '/outline');
        ReqScope::beginAnonymousLessonView($contextId);
        Lessons::setModuleLinkBase(self::moduleLinkBase($contextId));
        try {
            if ( $userId > 0 ) {
                ReqScope::provision($userId, $contextId);
            }
            $lessons = self::loadOutlineLessons($userId);
            if ( ! $lessons instanceof LessonsService ) {
                return '<p>This course has no outline.</p>';
            }
            $lessons->toolHome = Tool::determineToolHome(Outline::ROUTE);
            Outline::setCornerHtml('');
            $html = Outline::render($lessons, true);
            return is_string($html) ? $html : '';
        } finally {
            Lessons::setModuleLinkBase('');
            ReqScope::endAnonymousLessonView();
            if ( is_string($savedUri) ) {
                $_SERVER['REQUEST_URI'] = $savedUri;
            } else {
                unset($_SERVER['REQUEST_URI']);
            }
        }
    }

    /**
     * @return LessonsService|false
     */
    private static function loadOutlineLessons(int $userId) {
        global $USER;
        $savedUser = $USER ?? null;
        $hadUser = isset($USER);
        if ( $userId > 0 ) {
            $standIn = new \stdClass();
            $standIn->id = $userId;
            $USER = $standIn;
            ReqScope::resetIdentity();
        }
        try {
            return Manifest::currentLessons(null);
        } finally {
            if ( $userId > 0 ) {
                if ( $hadUser ) {
                    $USER = $savedUser;
                } else {
                    $USER = null;
                }
                ReqScope::resetIdentity();
            }
        }
    }

    /**
     * The View all due list, rendered for this user without a session.
     */
    private static function dueDatesHtml(int $contextId, int $userId) {
        if ( $contextId < 1 ) {
            return '';
        }
        $savedUri = $_SERVER['REQUEST_URI'] ?? null;
        $_SERVER['REQUEST_URI'] = self::courseRequestPath($contextId, '/calendar');
        ReqScope::beginAnonymousLessonView($contextId);
        Calendar::setModuleLinkBase(self::moduleLinkBase($contextId));
        try {
            if ( $userId > 0 ) {
                ReqScope::provision($userId, $contextId);
            }
            $lessons = self::loadOutlineLessons($userId);
            $calendar = new Calendar();
            $html = $calendar->listHtmlFor($lessons, false);
            return is_string($html) ? $html : '';
        } finally {
            Calendar::setModuleLinkBase('');
            ReqScope::endAnonymousLessonView();
            if ( is_string($savedUri) ) {
                $_SERVER['REQUEST_URI'] = $savedUri;
            } else {
                unset($_SERVER['REQUEST_URI']);
            }
        }
    }

    /**
     * Absolute URL for this course's default reading view. Module rows append /{anchor}.
     */
    private static function moduleLinkBase(int $contextId) {
        global $CFG;
        $root = (isset($CFG->wwwroot) && is_string($CFG->wwwroot)) ? rtrim($CFG->wwwroot, '/') : '';
        if ( $root === '' || $contextId < 1 ) {
            return '';
        }
        return $root.'/courses/'.$contextId.'/'.CourseNav::defaultContentView($contextId);
    }

    /**
     * Same install prefix as this /mcp request, pointed at a course path.
     */
    private static function courseRequestPath(int $contextId, string $tail) {
        $uri = isset($_SERVER['REQUEST_URI']) && is_string($_SERVER['REQUEST_URI'])
            ? $_SERVER['REQUEST_URI'] : '';
        $query = strpos($uri, '?');
        if ( $query !== false ) {
            $uri = substr($uri, 0, $query);
        }
        $prefix = $uri;
        if ( preg_match('#^(.*?)/mcp/?$#', $uri, $match) ) {
            $prefix = $match[1];
        } else {
            global $CFG;
            $root = (isset($CFG->wwwroot) && is_string($CFG->wwwroot)) ? $CFG->wwwroot : '';
            $parts = parse_url($root);
            $prefix = (is_array($parts) && isset($parts['path'])) ? rtrim((string) $parts['path'], '/') : '';
        }
        return $prefix.'/courses/'.$contextId.$tail;
    }
}
