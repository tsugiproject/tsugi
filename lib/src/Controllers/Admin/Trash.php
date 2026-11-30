<?php

namespace Tsugi\Controllers\Admin;

use Symfony\Component\HttpFoundation\RedirectResponse;
use Tsugi\Controllers\Admin;
use Tsugi\Controllers\Tool;
use Tsugi\Core\LTIX;
use Tsugi\Lumos\Application;
use Tsugi\Services\Courses\CourseDelete;
use Tsugi\Services\Files\FileRepository;
use Tsugi\Util\U;

/**
 * Soft-deleted courses. Restore puts the course back. Purge removes it.
 */
class Trash extends Admin {

    public static function routes(Application $app) {
        self::map($app, self::class, 'index', self::paths('trash', true));
        self::map($app, self::class, 'purge', self::paths('trash/purge'));
    }

    public function index() {
        if ( $r = $this->gate('trash.view') ) return $r;
        if ( isset($_POST['restore']) ) {
            return $this->restorePost();
        }
        $this->view('trash/index.php', array('rows' => $this->courses()));
    }

    public function purge() {
        if ( $r = $this->gate('trash.purge') ) return $r;
        $context_id = (int) U::get($_REQUEST, 'context_id', 0);
        $course = $this->course($context_id);
        if ( ! is_array($course) ) {
            U::flashError('That course is not in the trash.');
            return new RedirectResponse($this->listUrl());
        }
        if ( isset($_POST['purge']) ) {
            return $this->purgePost($course);
        }
        $this->view('trash/purge.php', array(
            'course' => $course,
            'site_home' => $this->isSiteHome($course),
        ));
    }

    /**
     * @return RedirectResponse
     */
    private function restorePost() {
        if ( ! Tool::checkCsrf() ) {
            return new RedirectResponse($this->listUrl());
        }
        $context_id = (int) U::get($_POST, 'context_id', 0);
        try {
            CourseDelete::restore($context_id);
            U::flashSuccess('Course restored.');
        } catch ( \Throwable $e ) {
            error_log('Course restore failed for context '.$context_id.': '.$e->getMessage());
            U::flashError($e->getMessage());
        }
        return new RedirectResponse($this->listUrl());
    }

    /**
     * @param array<string, mixed> $course
     * @return RedirectResponse
     */
    private function purgePost(array $course) {
        $context_id = (int) $course['context_id'];
        if ( ! Tool::checkCsrf() ) {
            return new RedirectResponse($this->purgeUrl($context_id));
        }
        if ( $this->isSiteHome($course) ) {
            U::flashError('The site home course cannot be permanently deleted.');
            return new RedirectResponse($this->listUrl());
        }
        $typed = trim((string) U::get($_POST, 'confirm', ''));
        if ( $typed !== (string) $context_id ) {
            U::flashError('Type the course id to permanently delete it.');
            return new RedirectResponse($this->purgeUrl($context_id));
        }
        try {
            CourseDelete::purge($context_id);
            U::flashSuccess('Course permanently deleted.');
        } catch ( \Throwable $e ) {
            error_log('Course purge failed for context '.$context_id.': '.$e->getMessage());
            U::flashError('Could not permanently delete this course.');
            return new RedirectResponse($this->purgeUrl($context_id));
        }
        return new RedirectResponse($this->listUrl());
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function courses() {
        global $CFG, $PDOX;
        LTIX::getConnection();
        $rows = $PDOX->allRowsDie($this->sql()." ORDER BY C.deleted_at DESC, C.context_id DESC", array());
        return is_array($rows) ? $rows : array();
    }

    /**
     * @param int $context_id
     * @return array<string, mixed>|null
     */
    private function course($context_id) {
        global $PDOX;
        if ( $context_id < 1 ) {
            return null;
        }
        LTIX::getConnection();
        $row = $PDOX->rowDie($this->sql()." AND C.context_id = :CID", array(':CID' => $context_id));
        return is_array($row) ? $row : null;
    }

    /**
     * @return string
     */
    private function sql() {
        global $CFG, $PDOX;
        $p = $CFG->dbprefix;
        $files = '0';
        $folders = '0';
        if ( $PDOX->metadata("{$p}blob_file") !== false ) {
            $owned = "(B.context_id = C.context_id
                OR B.link_id IN (SELECT link_id FROM {$p}lti_link WHERE context_id = C.context_id))";
            $folder = "COALESCE((B.contenttype = '".FileRepository::FOLDER_CONTENTTYPE."'
                OR (JSON_VALID(B.json)
                    AND JSON_UNQUOTE(JSON_EXTRACT(B.json, '$.kind')) = '".FileRepository::KIND_FOLDER."')), 0)";
            $files = "(SELECT COUNT(*) FROM {$p}blob_file AS B
                WHERE {$owned}
                  AND NOT {$folder})";
            $folders = "(SELECT COUNT(*) FROM {$p}blob_file AS B
                WHERE {$owned}
                  AND {$folder})";
        }
        return "SELECT C.context_id, C.title, C.key_id, C.context_key, C.deleted_at, C.created_at,
            (SELECT COUNT(*) FROM {$p}lti_membership AS M WHERE M.context_id = C.context_id) AS members,
            {$files} AS files,
            {$folders} AS folders
            FROM {$p}lti_context AS C
            WHERE C.deleted = 1";
    }

    /**
     * @param array<string, mixed> $course
     * @return bool
     */
    private function isSiteHome(array $course) {
        $key = isset($course['context_key']) ? $course['context_key'] : '';
        return CourseDelete::isSiteHomeKey($key);
    }

    /**
     * @return string
     */
    private function listUrl() {
        global $CFG;
        return U::addSession($CFG->wwwroot.'/admin/trash/');
    }

    /**
     * @param int $context_id
     * @return string
     */
    private function purgeUrl($context_id) {
        global $CFG;
        return U::addSession($CFG->wwwroot.'/admin/trash/purge?context_id='.(int) $context_id);
    }
}
