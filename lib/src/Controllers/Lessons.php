<?php

namespace Tsugi\Controllers;

use Tsugi\Util\U;
use Tsugi\Core\Guid;
use Tsugi\Core\LTIX;
use Tsugi\Core\Manifest;
use Tsugi\Grades\GradeUtil;
use Tsugi\Lumos\Application;
use Tsugi\Services\Quiz1\Quiz1Repository;
use Tsugi\Services\Outbound\Lti11TestLaunch;
use Tsugi\Services\Outbound\LtiContentService;
use Tsugi\Services\Outbound\LtiLessonPlacement;
use Tsugi\Services\Lessons\LessonsService;
use Tsugi\Services\Lessons\LessonsNormalize;
use Tsugi\Services\Lessons\JsonCatalog;
use Tsugi\Services\Lessons\LessonDue;
use Tsugi\Services\Lessons\LessonPublish;
use Tsugi\Services\Files\FileRepository;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

use Tsugi\Core\ReqScope;

class Lessons extends Tool {

    const ROUTE = '/lessons';

    const REDIRECT = 'tsugi_controllers_lessons';

    public static function routes(Application $app, $prefix=self::ROUTE) {
        $app->router->get($prefix, 'Lessons@get');
        $app->router->get($prefix.'/', 'Lessons@get');
        $app->router->get('/'.self::REDIRECT, 'Lessons@get');
        // Author route must precede {anchor} so "_author" is not captured as anchor
        $app->router->get($prefix.'/_author/export', 'Lessons@authorExport');
        $app->router->get($prefix.'/_author/export-v2', 'Lessons@authorExportV2');
        $app->router->post($prefix.'/_author/import', 'Lessons@authorImport');
        $app->router->get($prefix.'/_author', 'Lessons@author');
        $app->router->post($prefix.'/_author', 'Lessons@authorPost');
        $app->router->get($prefix.'/{anchor}', 'Lessons@get');
        // Catch /lessons/foo/bar or deeper - redirect to /lessons (avoids 404)
        $app->router->get($prefix.'/{anchor}/{path:.*}', 'Lessons@redirectToIndex');
        $app->router->get($prefix.'_launch/{anchor}', function(Request $request, $anchor = null) use ($app) {
            return Lessons::launch($app, $anchor);
        });
    }

    /**
     * Drop the old on/off switch. Install links follow the Classroom connection.
     */
    public static function applyClassroomViewQuery() {
        unset($_SESSION['gclass'], $_SESSION['nostyle']);
    }

    /**
     * A connected Classroom teacher sees install links.
     */
    public static function classroomInstallView() {
        self::applyClassroomViewQuery();
        return isset($_SESSION['gc_count']) && (int) $_SESSION['gc_count'] > 0;
    }

    /**
     * A connected Classroom teacher on a lessons page that shows install links.
     * A learner in this course is never this, even if they teach classes of their own.
     * Manifest courses keep the icons off until this session asks for them.
     * File-based lessons stay off unless lessons_global_classroom is on.
     */
    protected static function isGoogleClassroomInstructor() {
        if ( ! self::classroomInstallView() || ! self::viewerIsCourseInstructor() ) {
            return false;
        }
        if ( self::lessonsUseManifest() ) {
            return self::classroomInstallLinksOpen();
        }
        return self::showFileClassroomLinks();
    }

    /**
     * Manifest course, connected Classroom teacher. The show/hide link is for them.
     */
    private static function canToggleClassroomInstallLinks() {
        if ( ! self::lessonsUseManifest() ) {
            return false;
        }
        if ( ! self::classroomInstallView() || ! self::viewerIsCourseInstructor() ) {
            return false;
        }
        return true;
    }

    /**
     * Session-only. Missing means the install icons stay hidden.
     */
    private static function classroomInstallLinksOpen() {
        return isset($_SESSION['gc_install_links']) && (int) $_SESSION['gc_install_links'] === 1;
    }

    /**
     * Instructor or administrator of the course on screen.
     */
    public static function viewerIsCourseInstructor() {
        $contextId = (int) ReqScope::currentContextId();
        if ( $contextId < 1 ) {
            $contextId = (int) ReqScope::currentContextIdLegacy();
        }
        $userId = (int) ReqScope::loggedInUserIdLegacy();
        if ( $contextId < 1 || $userId < 1 ) {
            return false;
        }
        if ( isset($_SESSION['admin']) && $_SESSION['admin'] == 'yes' ) {
            return true;
        }
        $member = \Tsugi\Core\Membership::ensureInSession($contextId, $userId);
        return $member && $member->isInstructor();
    }

    /**
     * The lessons on screen belong to a manifest course.
     */
    private static $manifestLessons = null;

    private static $manifestContext = null;

    private static function lessonsUseManifest() {
        $contextId = (int) ReqScope::currentContextId();
        if ( $contextId < 1 ) {
            $contextId = (int) ReqScope::currentContextIdLegacy();
        }
        if ( self::$manifestContext === $contextId && self::$manifestLessons !== null ) {
            return self::$manifestLessons;
        }
        self::$manifestContext = $contextId;
        self::$manifestLessons = $contextId > 0 && \Tsugi\Core\Manifest::idForContext($contextId) > 0;
        return self::$manifestLessons;
    }

    /**
     * File-based lessons show install icons only when the extension is on.
     */
    private static function showFileClassroomLinks() {
        global $CFG;
        return (bool) $CFG->getExtension('lessons_global_classroom', false);
    }

    public function get(Request $request, $anchor=null)
    {
        global $OUTPUT;

        $l = $this->loadViewLessons($anchor);
        if ( ! $l ) {
            die_with_error_log('Cannot find lessons.json ($CFG->lessons) or an active course manifest');
        }

        Tool::applyGradeRefreshAfterLaunchReturn();

        self::applyClassroomViewQuery();

        // static:: so Content keeps launches and module links on /content.
        // Author links below stay on self::ROUTE (/lessons).
        $viewRoute = static::ROUTE;
        $l->toolHome = $this->toolHome($viewRoute);

        // Unknown anchor: back to this view's index (avoids rendering every
        // module at /lessons/bob, which breaks relative URLs).
        if ( $anchor !== null && $anchor !== '' && $l->getModuleByAnchor($anchor) === null ) {
            $url = U::addSession($this->toolHome($viewRoute));
            return new RedirectResponse($url);
        }

        if ( isset($_GET['classroom_links']) ) {
            if ( self::canToggleClassroomInstallLinks() ) {
                if ( (string) $_GET['classroom_links'] === 'show' ) {
                    $_SESSION['gc_install_links'] = 1;
                } else {
                    unset($_SESSION['gc_install_links']);
                }
            }
            return new RedirectResponse(U::addSession(U::get_rest_path()));
        }

        $entry = $this->viewEntryRedirect($l, $anchor);
        if ( $entry instanceof Response ) {
            return $entry;
        }

        $OUTPUT->header();
        $OUTPUT->bodyStart();
        $menu = false;
        $OUTPUT->topNav();
        $OUTPUT->flashMessages();
        if ( $this->isInstructor() && ! ReqScope::isAnonymousLessonView() ) {
            $corner = '';
            if ( $this->canAuthorLessons() ) {
                $author_url = $this->authorLinkUrl($anchor);
                $corner = '<a href="'.htmlspecialchars($author_url).'" class="btn btn-default btn-sm"><i class="fa fa-pencil" aria-hidden="true"></i> '.__('Author').'</a>';
            } else if ( $this->canExportLessonsV2() && $this->authorFromView() === null ) {
                $export_v2_url = U::addSession($this->toolHome(self::ROUTE) . '/_author/export-v2');
                $corner = '<a href="'.htmlspecialchars($export_v2_url).'" class="btn btn-default btn-sm"><i class="fa fa-download" aria-hidden="true"></i> '.__('Export lessons.json v2').'</a>';
            }
            if ( $this->authorFromView() === 'outline' ) {
                Outline::setCornerHtml($corner);
            } else if ( $corner !== '' ) {
                echo('<span style="position: fixed; right: 10px; top: 56px; z-index: 999; background-color: white; padding: 4px 8px; border-radius: 4px; box-shadow: 0 1px 3px rgba(0,0,0,0.2);">');
                echo($corner);
                echo('</span>');
            }
        }
        self::header($l);
        $this->openLessonsView();
        static::render($l);
        $this->closeLessonsView();
        $OUTPUT->footerStart();
        static::footer($l);
        $OUTPUT->footerEnd();
    }

    /**
     * Lessons and Content load the requested module. Outline loads the whole document.
     *
     * @param mixed $anchor
     * @return LessonsService|false
     */
    protected function loadViewLessons($anchor) {
        return Manifest::currentLessons($anchor);
    }

    /**
     * Redirect multi-segment invalid paths (e.g. /lessons/bob/bob) to /lessons
     */
    public function redirectToIndex(Request $request, $anchor=null, $path=null)
    {
        return new RedirectResponse($this->toolHome(static::ROUTE));
    }

    /**
     * Lessons shows every module on the index. Content opens the first module.
     *
     * @param \Tsugi\Services\Lessons\LessonsService $lessons
     * @param mixed $anchor
     * @return Response|null
     */
    protected function viewEntryRedirect($lessons, $anchor) {
        return null;
    }

    protected function openLessonsView() {
        echo('<div class="container">');
    }

    protected function closeLessonsView() {
        echo('</div>');
    }

    /**
     * Authoring is only for a database-backed Lessons JSON v2 course.
     * File-backed $CFG->lessons and classic manifests are view-only.
     */
    private function canAuthorLessons() {
        return Manifest::canAuthorCurrent();
    }

    /**
     * Instructors can download a normalized v2 export of the current document
     * (classic file or manifest) without opening the author UI.
     */
    private function canExportLessonsV2() {
        return Manifest::currentDocument() !== false;
    }

    /**
     * Author stays on /lessons/_author. Opened from Content or Outline, the
     * link carries the module so Back returns to that view.
     *
     * @param mixed $anchor
     */
    private function authorLinkUrl($anchor) {
        $url = $this->toolHome(self::ROUTE) . '/_author';
        $from = $this->authorFromView();
        if ( $from === null ) {
            return U::addSession($url);
        }
        $url = U::add_url_parm($url, 'from', $from);
        if ( self::isLessonAnchor($anchor) ) {
            $url = U::add_url_parm($url, 'module', (string) $anchor);
        }
        return U::addSession($url);
    }

    /**
     * @return string|null content, outline, or null when this is Lessons
     */
    private function authorFromView() {
        if ( static::ROUTE === Content::ROUTE ) {
            return 'content';
        }
        if ( static::ROUTE === Outline::ROUTE ) {
            return 'outline';
        }
        return null;
    }

    /**
     * Where the author page's back button goes.
     *
     * @return array{from: string, module: string, label: string, url: string}
     */
    private function authorReturnSpec() {
        $from = (isset($_GET['from']) && is_string($_GET['from'])) ? $_GET['from'] : '';
        $module = (isset($_GET['module']) && is_string($_GET['module'])) ? $_GET['module'] : '';
        if ( $from === 'content' ) {
            $route = Content::ROUTE;
            $label = __('Back to Content');
        } else if ( $from === 'outline' ) {
            $route = Outline::ROUTE;
            $label = __('Back to Outline');
        } else {
            return array(
                'from' => '',
                'module' => '',
                'label' => __('Back to Lessons'),
                'url' => $this->toolHome(self::ROUTE),
            );
        }
        $lessonsHome = $this->toolHome(self::ROUTE);
        $url = $lessonsHome;
        $at = strrpos($lessonsHome, self::ROUTE);
        if ( $at !== false ) {
            $url = substr($lessonsHome, 0, $at) . $route;
        }
        $kept = '';
        if ( self::isLessonAnchor($module) ) {
            $kept = $module;
            $url .= '/'.rawurlencode($module);
        }
        return array(
            'from' => $from,
            'module' => $kept,
            'label' => $label,
            'url' => $url,
        );
    }

    /**
     * Keep from=content on author URLs reached from that view.
     *
     * @param string $url
     */
    private function withAuthorReturn($url) {
        $spec = $this->authorReturnSpec();
        if ( $spec['from'] === '' ) {
            return $url;
        }
        $url = U::add_url_parm($url, 'from', $spec['from']);
        if ( $spec['module'] !== '' ) {
            $url = U::add_url_parm($url, 'module', $spec['module']);
        }
        return $url;
    }

    /**
     * @param mixed $anchor
     */
    private static function isLessonAnchor($anchor) {
        return is_string($anchor) && (bool) preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $anchor);
    }

    /**
     * Lesson authoring interface — database-backed Lessons JSON v2 only.
     */
    public function author(Request $request)
    {
        global $CFG, $OUTPUT, $PDOX;

        if ( ! $this->canAuthorLessons() ) {
            return new Response('Lesson authoring is not enabled', 403);
        }
        $this->requireInstructor(U::addSession($this->toolHome(self::ROUTE)));

        $doc = Manifest::currentDocument();
        if ( ! $doc ) {
            return new Response('Cannot find lessons file or course manifest', 500);
        }

        LTIX::getConnection();
        $lessons_data = json_decode($doc['json'], true);
        if ( json_last_error() !== JSON_ERROR_NONE ) {
            return new Response('Error parsing JSON: ' . json_last_error_msg(), 500);
        }

        $lessons_title = htmlspecialchars($lessons_data['title'] ?? 'Untitled');
        $lessons_file_escaped = htmlspecialchars($doc['label']);
        $course_catalogs = JsonCatalog::entriesFromDocument($lessons_data['catalogs'] ?? null);
        unset($lessons_data['catalogs']);
        // HEX_TAG keeps a title such as </script> inside the string. The author
        // page prints this JSON directly into a script element.
        $lessons_json = json_encode($lessons_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG);
        $export_url = U::addSession($this->toolHome(self::ROUTE) . '/_author/export');
        $export_v2_url = U::addSession($this->toolHome(self::ROUTE) . '/_author/export-v2');
        $import_url = U::addSession($this->withAuthorReturn($this->toolHome(self::ROUTE) . '/_author/import'));

        $return = $this->authorReturnSpec();
        $files_json_url = U::addSession($this->controllerUrl(Files::ROUTE) . '/json');
        $files_home_url = U::addSession($this->controllerUrl(Files::ROUTE));
        $pages_home = $this->controllerUrl(Pages::ROUTE);
        $pages_json_url = U::addSession($pages_home . '/json');
        $pages_home_url = U::addSession($pages_home);
        $pages_add_url = U::addSession($pages_home . '/add');
        $lessons_json_url = U::addSession($pages_home . '/lessons-json');
        $pages_base = $pages_home;
        $app_home = (isset($CFG->apphome) && is_string($CFG->apphome)) ? rtrim($CFG->apphome, '/') : '';
        $lessons_url = U::addSession($return['url']);
        $quiz1_home_url = U::addSession($this->controllerUrl(Quiz1::ROUTE));
        $quiz1_list = array();
        try {
            $context_id = ReqScope::currentContextId();
            if ( $context_id ) {
                foreach ( Quiz1Repository::listForContext($context_id) as $quiz ) {
                    $quiz1_list[] = array(
                        'id' => (int) $quiz->id,
                        'title' => $quiz->title,
                        'question_count' => (int) $quiz->question_count,
                        'published' => (int) $quiz->published === 1,
                        'link_id' => ! empty($quiz->link_id) ? (int) $quiz->link_id : null,
                        'due' => ! empty($quiz->link_id) ? (string) $quiz->due : null,
                    );
                }
            }
        } catch ( \Exception $e ) {
            $quiz1_list = array();
        }
        $lti_tools = array();
        $lti_tools_url = '';
        try {
            $context_id = ReqScope::currentContextId();
            if ( $context_id ) {
                $lti_tools_url = U::addSession($this->controllerUrl(Settings::ROUTE).'/tools');
                $lti_tools = Lti11TestLaunch::lessonChoices($context_id);
            }
        } catch ( \Exception $e ) {
            $lti_tools = array();
            $lti_tools_url = '';
        }
        $course_resource_link_ids = self::courseResourceLinkIds(ReqScope::currentContextId());
        $course_link_published = self::courseLinkPublished(ReqScope::currentContextId());
        $course_link_due = self::courseLinkDue(ReqScope::currentContextId());
        $course_can_publish = Manifest::resolvedId() > 0;
        $lti_content_rows = LtiContentService::editorRows(
            ReqScope::currentContextId(),
            self::contentIdsInDocument(is_array($lessons_data) ? $lessons_data : array())
        );
        $OUTPUT->header();
        $OUTPUT->bodyStart();
        $OUTPUT->topNav();
        $OUTPUT->flashMessages();
        echo('<span style="position: fixed; right: 10px; top: 56px; z-index: 999; background-color: white; padding: 4px 8px; border-radius: 4px; box-shadow: 0 1px 3px rgba(0,0,0,0.2);">');
        echo('<a href="'.htmlspecialchars($lessons_url).'" class="btn btn-default btn-sm"><i class="fa fa-arrow-left" aria-hidden="true"></i> '.htmlspecialchars($return['label']).'</a>');
        echo('</span>');

        require_once __DIR__ . '/../UI/CKEditor.php';
        $template = __DIR__ . '/templates/Lessons/author_interface.inc.php';
        include $template;

        $OUTPUT->footerStart();
        $OUTPUT->footerEnd();
        return '';
    }

    /**
     * Resource link ids already stored on links in this course.
     *
     * A lesson item that reuses one of these shares that link's grades.
     * The author page uses the list to keep a new or edited id unique.
     * The item's own id is still allowed when that item is saved again.
     *
     * @param int $contextId
     * @return array<int, string>
     */
    private static function courseResourceLinkIds($contextId) {
        global $CFG, $PDOX;
        $contextId = (int) $contextId;
        if ( $contextId < 1 ) {
            return array();
        }
        LTIX::getConnection();
        $rows = $PDOX->allRowsDie(
            "SELECT link_key FROM {$CFG->dbprefix}lti_link WHERE context_id = :context_id",
            array(':context_id' => $contextId)
        );
        $ids = array();
        if ( ! is_array($rows) ) {
            return $ids;
        }
        foreach ( $rows as $row ) {
            if ( ! is_array($row) || ! isset($row['link_key']) || ! is_string($row['link_key']) ) {
                continue;
            }
            $key = trim($row['link_key']);
            if ( $key !== '' ) {
                $ids[] = $key;
            }
        }
        return $ids;
    }

    /**
     * link_key => whether that link is published. Used by the lesson editor.
     *
     * @param int $contextId
     * @return array<string, bool>
     */
    private static function courseLinkPublished($contextId) {
        global $CFG, $PDOX;
        $contextId = (int) $contextId;
        if ( $contextId < 1 ) {
            return array();
        }
        LTIX::getConnection();
        $rows = $PDOX->allRowsDie(
            "SELECT link_key, published FROM {$CFG->dbprefix}lti_link WHERE context_id = :context_id",
            array(':context_id' => $contextId)
        );
        $flags = array();
        if ( ! is_array($rows) ) {
            return $flags;
        }
        foreach ( $rows as $row ) {
            if ( ! is_array($row) || ! isset($row['link_key']) || ! is_string($row['link_key']) ) {
                continue;
            }
            $key = trim($row['link_key']);
            if ( $key !== '' ) {
                $flags[$key] = ((int) $row['published']) === 1;
            }
        }
        return $flags;
    }

    /**
     * link_key => YYYY-MM-DD, or empty when that link has no due date.
     * A missing key means there is no link row.
     *
     * @param int $contextId
     * @return array<string, string>
     */
    private static function courseLinkDue($contextId) {
        global $CFG, $PDOX;
        $contextId = (int) $contextId;
        if ( $contextId < 1 ) {
            return array();
        }
        LTIX::getConnection();
        $rows = $PDOX->allRowsDie(
            "SELECT link_key, end_datetime FROM {$CFG->dbprefix}lti_link
             WHERE context_id = :context_id AND (deleted IS NULL OR deleted = 0)",
            array(':context_id' => $contextId)
        );
        $dates = array();
        if ( ! is_array($rows) ) {
            return $dates;
        }
        foreach ( $rows as $row ) {
            if ( ! is_array($row) || ! isset($row['link_key']) || ! is_string($row['link_key']) ) {
                continue;
            }
            $key = trim($row['link_key']);
            if ( $key !== '' ) {
                $dates[$key] = GradeUtil::dueDateInputValue($row['end_datetime'] ?? null);
            }
        }
        return $dates;
    }

    /**
     * Write publish onto the quiz or lesson-tool link, then drop it from the document.
     *
     * The column is the copy lessons and the quiz editor share. A provisioned
     * lesson tool (one with a deployment) gets a link on this save. An imported
     * tool with only a launch URL does not, until a deployment is chosen.
     *
     * @param array<string, mixed> $lessons_data
     * @param int $context_id
     * @return array<string, mixed>
     */
    private function applyPublication(array $lessons_data, $context_id) {
        if ( ! isset($lessons_data['modules']) || ! is_array($lessons_data['modules']) ) {
            return $lessons_data;
        }
        foreach ( $lessons_data['modules'] as $mi => $mod ) {
            if ( ! is_array($mod) || ! isset($mod['items']) || ! is_array($mod['items']) ) {
                continue;
            }
            $this->ensureQuizLinksInItems($mod['items'], $context_id);
            foreach ( $mod['items'] as $ii => $item ) {
                if ( ! is_array($item) ) {
                    continue;
                }
                $type = isset($item['type']) ? (string) $item['type'] : '';
                if ( array_key_exists('published', $item) ) {
                    unset($lessons_data['modules'][$mi]['items'][$ii]['published']);
                }
                if ( $type !== 'lti' ) {
                    continue;
                }
                if ( isset($item['content_id']) && (int) $item['content_id'] > 0 ) {
                    continue;
                }
                $deploymentId = isset($item['tool_deployment_id']) ? (int) $item['tool_deployment_id'] : 0;
                if ( $deploymentId < 1 ) {
                    continue;
                }
                $resource_link_id = isset($item['resource_link_id']) ? trim((string) $item['resource_link_id']) : '';
                if ( $resource_link_id === '' ) {
                    continue;
                }
                $title = isset($item['title']) ? (string) $item['title'] : '';
                $this->ensureLtiLink($context_id, $resource_link_id, $title);
            }
        }
        return $lessons_data;
    }

    /**
     * A quiz placed in a lesson gets a resource link id that is not its primary key.
     * A quiz that already has a link, including quiz1:42 from an older course, keeps that id.
     *
     * @param array<int, mixed> $items
     * @param int $context_id
     */
    private function ensureQuizLinksInItems(array $items, $context_id) {
        foreach ( $items as $item ) {
            if ( ! is_array($item) ) {
                continue;
            }
            if ( isset($item['items']) && is_array($item['items']) ) {
                $this->ensureQuizLinksInItems($item['items'], $context_id);
            }
            if ( (isset($item['type']) ? (string) $item['type'] : '') !== 'quiz' ) {
                continue;
            }
            $quizId = isset($item['quiz_id']) ? (int) $item['quiz_id'] : 0;
            if ( $quizId > 0 ) {
                Quiz1Repository::ensureLink($quizId, $context_id);
            }
        }
    }

    /**
     * Resource link ids already stored in the saved lesson document.
     *
     * @return array<string, bool>
     */
    private function savedLtiResourceLinkIds() {
        $doc = Manifest::currentDocument();
        $ids = array();
        if ( ! is_array($doc) || ! isset($doc['json']) || ! is_string($doc['json']) ) {
            return $ids;
        }
        $data = json_decode($doc['json'], true);
        if ( ! is_array($data) || ! isset($data['modules']) || ! is_array($data['modules']) ) {
            return $ids;
        }
        foreach ( $data['modules'] as $mod ) {
            if ( ! is_array($mod) || ! isset($mod['items']) || ! is_array($mod['items']) ) {
                continue;
            }
            foreach ( $mod['items'] as $item ) {
                if ( ! is_array($item) || ! isset($item['type']) || (string) $item['type'] !== 'lti' ) {
                    continue;
                }
                $id = isset($item['resource_link_id']) ? trim((string) $item['resource_link_id']) : '';
                if ( $id !== '' ) {
                    $ids[$id] = true;
                }
            }
        }
        return $ids;
    }

    /**
     * Deployment on one saved legacy lesson tool, or 0 when it is not provisioned.
     *
     * @param string $resourceLinkId
     * @return int
     */
    private function savedLtiDeploymentId($resourceLinkId) {
        $doc = Manifest::currentDocument();
        if ( ! is_array($doc) || ! isset($doc['json']) || ! is_string($doc['json']) ) {
            return 0;
        }
        $data = json_decode($doc['json'], true);
        if ( ! is_array($data) || ! isset($data['modules']) || ! is_array($data['modules']) ) {
            return 0;
        }
        foreach ( $data['modules'] as $mod ) {
            if ( ! is_array($mod) || ! isset($mod['items']) || ! is_array($mod['items']) ) {
                continue;
            }
            foreach ( $mod['items'] as $item ) {
                if ( ! is_array($item) || ! isset($item['type']) || (string) $item['type'] !== 'lti' ) {
                    continue;
                }
                $id = isset($item['resource_link_id']) ? trim((string) $item['resource_link_id']) : '';
                if ( $id !== $resourceLinkId ) {
                    continue;
                }
                return isset($item['tool_deployment_id']) ? (int) $item['tool_deployment_id'] : 0;
            }
        }
        return 0;
    }

    /**
     * Quiz ids already stored in the saved lesson document.
     *
     * @return array<int, bool>
     */
    private function savedQuizIds() {
        $doc = Manifest::currentDocument();
        $ids = array();
        if ( ! is_array($doc) || ! isset($doc['json']) || ! is_string($doc['json']) ) {
            return $ids;
        }
        $data = json_decode($doc['json'], true);
        if ( ! is_array($data) || ! isset($data['modules']) || ! is_array($data['modules']) ) {
            return $ids;
        }
        foreach ( $data['modules'] as $mod ) {
            if ( ! is_array($mod) || ! isset($mod['items']) || ! is_array($mod['items']) ) {
                continue;
            }
            $this->collectSavedQuizIds($mod['items'], $ids);
        }
        return $ids;
    }

    /**
     * @param array<int, mixed> $items
     * @param array<int, bool> $ids
     */
    private function collectSavedQuizIds(array $items, array &$ids) {
        foreach ( $items as $item ) {
            if ( ! is_array($item) ) {
                continue;
            }
            if ( isset($item['items']) && is_array($item['items']) ) {
                $this->collectSavedQuizIds($item['items'], $ids);
            }
            if ( ! isset($item['type']) || (string) $item['type'] !== 'quiz' ) {
                continue;
            }
            $id = isset($item['quiz_id']) ? (int) $item['quiz_id'] : 0;
            if ( $id > 0 ) {
                $ids[$id] = true;
            }
        }
    }

    /**
     * Make sure a provisioned lesson tool has a link. A new row starts unpublished.
     * An existing link keeps its published flag. The title is updated.
     *
     * @param int $contextId
     * @param string $resourceLinkId
     * @param string $title
     */
    private function ensureLtiLink($contextId, $resourceLinkId, $title) {
        global $CFG, $PDOX;
        LTIX::getConnection();
        $sha = U::lti_sha256($resourceLinkId);
        $title = trim($title) !== '' ? trim($title) : $resourceLinkId;
        $row = $PDOX->rowDie(
            "SELECT link_id FROM {$CFG->dbprefix}lti_link
             WHERE context_id = :context_id AND link_sha256 = :link_sha256",
            array(
                ':context_id' => (int) $contextId,
                ':link_sha256' => $sha,
            )
        );
        if ( is_array($row) && isset($row['link_id']) ) {
            $PDOX->queryDie(
                "UPDATE {$CFG->dbprefix}lti_link
                 SET title = :title, deleted = 0, updated_at = NOW()
                 WHERE link_id = :link_id AND context_id = :context_id",
                array(
                    ':title' => $title,
                    ':link_id' => (int) $row['link_id'],
                    ':context_id' => (int) $contextId,
                )
            );
            return;
        }
        $PDOX->queryDie(
            "INSERT INTO {$CFG->dbprefix}lti_link
                (guid, link_key, link_sha256, title, context_id, published, created_at, updated_at)
             VALUES
                (UNHEX(:guid), :link_key, :link_sha256, :title, :context_id, 0, NOW(), NOW())",
            array(
                ':guid' => Guid::uuid7(),
                ':link_key' => $resourceLinkId,
                ':link_sha256' => $sha,
                ':title' => $title,
                ':context_id' => (int) $contextId,
            )
        );
        LessonDue::copyOntoLink((int) $contextId, (int) $PDOX->lastInsertId());
    }

    /**
     * Set published on a lesson tool link that is already in the saved document.
     *
     * @param int $contextId
     * @param string $resourceLinkId
     * @param bool $published
     */
    private function setLtiPublished($contextId, $resourceLinkId, $published) {
        LessonPublish::setLink((int) $contextId, $resourceLinkId, $published);
    }

    /**
     * Handle AJAX save from lesson author - returns JSON
     */
    public function authorPost(Request $request)
    {
        if ( ! $this->canAuthorLessons() ) {
            return new Response(json_encode(['success' => false, 'error' => 'Not allowed']), 403, ['Content-Type' => 'application/json']);
        }
        $this->requireInstructor(U::addSession($this->toolHome(self::ROUTE)));
        $csrf = self::requireCsrfJson();
        if ( $csrf ) {
            return $csrf;
        }

        $action = U::get($_POST, 'action');
        if ( $action === 'publish-lti' ) {
            return $this->authorPublishLti();
        }
        if ( $action === 'place-lti' ) {
            return $this->authorPlaceLti();
        }
        if ( $action === 'deep-link-lti' ) {
            return $this->authorDeepLinkLti();
        }
        if ( $action === 'place-deep-link' ) {
            return $this->authorPlaceDeepLink();
        }
        if ( $action === 'patch-lti' ) {
            return $this->authorPatchLti();
        }
        if ( $action === 'publish-quiz' ) {
            return $this->authorPublishQuiz();
        }
        if ( $action === 'set-due' ) {
            return $this->authorSetDue();
        }
        if ( $action === 'catalog' ) {
            return $this->authorCatalog();
        }
        if ( $action !== 'save' ) {
            return new Response(json_encode(['success' => false, 'error' => 'Unknown action']), 400, ['Content-Type' => 'application/json']);
        }

        $data = U::get($_POST, 'data');
        if ( ! $data ) {
            return new Response(json_encode(['success' => false, 'error' => 'No data provided']), 400, ['Content-Type' => 'application/json']);
        }

        $lessons_data = json_decode($data, true);
        if ( json_last_error() !== JSON_ERROR_NONE || ! is_array($lessons_data) ) {
            return new Response(json_encode(['success' => false, 'error' => 'Invalid JSON: ' . json_last_error_msg()]), 400, ['Content-Type' => 'application/json']);
        }

        $err = $this->persistLessonsArray($lessons_data, 'Author save');
        if ( $err !== null ) {
            return new Response(json_encode(['success' => false, 'error' => $err]), 400, ['Content-Type' => 'application/json']);
        }

        return new Response(json_encode(['success' => true, 'message' => 'Manifest saved']), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Load a JSON Catalog the author pasted and return its items.
     *
     * The catalog URL is not stored. The author page writes the chosen
     * item url into the video link, which plainVideoUrl already renders.
     */
    private function authorCatalog() {
        $url = trim((string) U::get($_POST, 'url', ''));
        $result = JsonCatalog::fetch($url);
        if ( empty($result['ok']) ) {
            $error = isset($result['error']) && is_string($result['error'])
                ? $result['error']
                : 'Could not load that catalog.';
            return new Response(json_encode(['success' => false, 'error' => $error]), 400, ['Content-Type' => 'application/json']);
        }
        $payload = array(
            'success' => true,
            'title' => $result['title'],
            'items' => $result['items'],
        );
        if ( isset($result['description']) ) {
            $payload['description'] = $result['description'];
        }
        if ( isset($result['home_page_url']) ) {
            $payload['home_page_url'] = $result['home_page_url'];
        }
        return new Response(json_encode($payload), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Content ids stored on lesson items.
     *
     * @param array<string, mixed> $lessons_data
     * @return array<int, int>
     */
    private static function contentIdsInDocument(array $lessons_data) {
        $ids = array();
        if ( ! isset($lessons_data['modules']) || ! is_array($lessons_data['modules']) ) {
            return $ids;
        }
        foreach ( $lessons_data['modules'] as $mod ) {
            if ( ! is_array($mod) || ! isset($mod['items']) || ! is_array($mod['items']) ) {
                continue;
            }
            foreach ( $mod['items'] as $item ) {
                if ( ! is_array($item) || ! isset($item['content_id']) ) {
                    continue;
                }
                $id = (int) $item['content_id'];
                if ( $id > 0 ) {
                    $ids[$id] = $id;
                }
            }
        }
        return array_values($ids);
    }

    /**
     * Copy each content item's outline title onto its lti_content row.
     *
     * @param array<string, mixed> $lessons_data
     * @param int $contextId
     * @return string|null
     */
    private function syncContentTitles(array $lessons_data, $contextId) {
        if ( ! isset($lessons_data['modules']) || ! is_array($lessons_data['modules']) ) {
            return null;
        }
        foreach ( $lessons_data['modules'] as $mod ) {
            if ( ! is_array($mod) || ! isset($mod['items']) || ! is_array($mod['items']) ) {
                continue;
            }
            foreach ( $mod['items'] as $item ) {
                if ( ! is_array($item) || ! isset($item['content_id']) ) {
                    continue;
                }
                $contentId = (int) $item['content_id'];
                if ( $contentId < 1 ) {
                    continue;
                }
                if ( LtiContentService::find((int) $contextId, $contentId) === null ) {
                    return 'That launch was not found in this course.';
                }
                $title = isset($item['title']) ? (string) $item['title'] : '';
                try {
                    LtiContentService::copyTitle((int) $contextId, $contentId, $title);
                } catch ( \InvalidArgumentException $ex ) {
                    return $ex->getMessage();
                }
            }
        }
        return null;
    }

    /**
     * Create a content row for the deployment the author just picked.
     */
    private function authorPlaceLti() {
        $deploymentId = (int) U::get($_POST, 'tool_deployment_id', 0);
        $messageId = (int) U::get($_POST, 'message_id', 0);
        $title = trim((string) U::get($_POST, 'title', ''));
        $resourceLinkId = trim((string) U::get($_POST, 'resource_link_id', ''));
        $context_id = ReqScope::currentContextId();
        if ( $deploymentId < 1 || $context_id < 1 ) {
            return new Response(json_encode(['success' => false, 'error' => 'Pick a deployment from this course.']), 400, ['Content-Type' => 'application/json']);
        }
        try {
            if ( $messageId > 0 ) {
                $launchUrl = LtiLessonPlacement::installTarget($context_id, $deploymentId, $messageId);
                $title = LtiLessonPlacement::installName($context_id, $deploymentId, $messageId);
                LtiContentService::refuseDroppedPost($launchUrl);
                $content = LtiContentService::placeAt($context_id, $deploymentId, $title, $launchUrl, $resourceLinkId);
            } else {
                $content = LtiContentService::place($context_id, $deploymentId, $title, $resourceLinkId);
            }
        } catch ( \InvalidArgumentException $ex ) {
            return new Response(json_encode(['success' => false, 'error' => $ex->getMessage()]), 400, ['Content-Type' => 'application/json']);
        }
        return new Response(json_encode(['success' => true, 'content' => $content]), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Start the deep link the author chose from the placement list.
     */
    private function authorDeepLinkLti() {
        global $CFG;
        $deploymentId = (int) U::get($_POST, 'tool_deployment_id', 0);
        $messageId = (int) U::get($_POST, 'message_id', 0);
        $context_id = ReqScope::currentContextId();
        $userId = ReqScope::loggedInUserId();
        if ( $deploymentId < 1 || $messageId < 1 || $context_id < 1 || $userId < 1 ) {
            return new Response(json_encode(['success' => false, 'error' => 'Pick a deployment from this course.']), 400, ['Content-Type' => 'application/json']);
        }
        $returnUrl = rtrim((string) $CFG->wwwroot, '/').$this->toolHome(self::ROUTE);
        try {
            $launch = LtiLessonPlacement::selectLaunch($context_id, $deploymentId, $messageId, $userId, $returnUrl);
        } catch ( \InvalidArgumentException $ex ) {
            return new Response(json_encode(['success' => false, 'error' => $ex->getMessage()]), 400, ['Content-Type' => 'application/json']);
        }
        $parameters = isset($launch['parameters']) && is_array($launch['parameters']) ? $launch['parameters'] : array();
        unset($parameters['ext_submit'], $parameters['lti_message_type']);
        return new Response(json_encode([
            'success' => true,
            'endpoint' => isset($launch['form_endpoint']) ? (string) $launch['form_endpoint'] : '',
            'parameters' => $parameters,
        ]), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Store the target link URI a deep link return just produced.
     */
    private function authorPlaceDeepLink() {
        $deploymentId = (int) U::get($_POST, 'tool_deployment_id', 0);
        $title = trim((string) U::get($_POST, 'title', ''));
        $jwt = trim((string) U::get($_POST, 'jwt', ''));
        $resourceLinkId = trim((string) U::get($_POST, 'resource_link_id', ''));
        $context_id = ReqScope::currentContextId();
        if ( $deploymentId < 1 || $context_id < 1 || $jwt === '' ) {
            return new Response(json_encode(['success' => false, 'error' => 'That deep link return is not for this course.']), 400, ['Content-Type' => 'application/json']);
        }
        $index = null;
        if ( isset($_POST['item']) && $_POST['item'] !== '' ) {
            $raw = $_POST['item'];
            if ( ! is_string($raw) || ! preg_match('/^\d+$/', $raw) ) {
                return new Response(json_encode(['success' => false, 'error' => 'That item is not in the deep link return.']), 400, ['Content-Type' => 'application/json']);
            }
            $index = (int) $raw;
        }
        try {
            $picked = LtiLessonPlacement::returnedTarget($context_id, $deploymentId, $jwt, $index);
            if ( $picked['items'] !== null ) {
                return new Response(json_encode(['success' => true, 'choose' => true, 'items' => $picked['items']]), 200, ['Content-Type' => 'application/json']);
            }
            if ( $picked['title'] !== '' ) {
                $title = $picked['title'];
            }
            LtiContentService::refuseDroppedPost($picked['url']);
            $custom = isset($picked['custom']) && is_array($picked['custom']) ? $picked['custom'] : array();
            $content = LtiContentService::placeAt($context_id, $deploymentId, $title, $picked['url'], $resourceLinkId, $custom);
        } catch ( \InvalidArgumentException $ex ) {
            return new Response(json_encode(['success' => false, 'error' => $ex->getMessage()]), 400, ['Content-Type' => 'application/json']);
        }
        return new Response(json_encode(['success' => true, 'content' => $content]), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Write target, launch URL, and send flags onto the content row.
     */
    private function authorPatchLti() {
        $contentId = (int) U::get($_POST, 'content_id', 0);
        $context_id = ReqScope::currentContextId();
        if ( $contentId < 1 || $context_id < 1 ) {
            return new Response(json_encode(['success' => false, 'error' => 'That launch was not found in this course.']), 400, ['Content-Type' => 'application/json']);
        }
        $fields = array();
        foreach ( array('launch_url', 'target', 'send_name', 'send_email', 'send_grade') as $key ) {
            if ( isset($_POST[$key]) ) {
                $fields[$key] = $_POST[$key];
            }
        }
        try {
            $content = LtiContentService::updateLaunch($context_id, $contentId, $fields);
        } catch ( \InvalidArgumentException $ex ) {
            return new Response(json_encode(['success' => false, 'error' => $ex->getMessage()]), 400, ['Content-Type' => 'application/json']);
        }
        return new Response(json_encode(['success' => true, 'content' => $content]), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Flip publish on one saved lesson tool. The link must already be in the saved document.
     */
    private function authorPublishLti() {
        $content_id = (int) U::get($_POST, 'content_id', 0);
        if ( $content_id > 0 ) {
            return $this->authorPublishContent($content_id);
        }
        $resource_link_id = trim((string) U::get($_POST, 'resource_link_id', ''));
        $want = $this->postedPublishedFlag();
        if ( $resource_link_id === '' || $want === null ) {
            return new Response(json_encode(['success' => false, 'error' => 'Missing publish data']), 400, ['Content-Type' => 'application/json']);
        }
        $saved = $this->savedLtiResourceLinkIds();
        if ( ! isset($saved[$resource_link_id]) ) {
            return new Response(json_encode(['success' => false, 'error' => 'Save the lesson before changing publish.']), 400, ['Content-Type' => 'application/json']);
        }
        if ( $this->savedLtiDeploymentId($resource_link_id) < 1 ) {
            return new Response(json_encode(['success' => false, 'error' => 'Provision this tool before changing publish.']), 400, ['Content-Type' => 'application/json']);
        }
        $context_id = ReqScope::currentContextId();
        if ( $context_id < 1 ) {
            return new Response(json_encode(['success' => false, 'error' => 'No course context']), 400, ['Content-Type' => 'application/json']);
        }
        $this->setLtiPublished($context_id, $resource_link_id, $want);
        return new Response(json_encode(['success' => true, 'published' => $want]), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Flip publish on one saved content launch.
     *
     * @param int $contentId
     */
    private function authorPublishContent($contentId) {
        $want = $this->postedPublishedFlag();
        if ( $want === null ) {
            return new Response(json_encode(['success' => false, 'error' => 'Missing publish data']), 400, ['Content-Type' => 'application/json']);
        }
        $doc = Manifest::currentDocument();
        $data = is_array($doc) && isset($doc['json']) ? json_decode($doc['json'], true) : null;
        $saved = is_array($data) ? self::contentIdsInDocument($data) : array();
        if ( ! in_array((int) $contentId, $saved, true) ) {
            return new Response(json_encode(['success' => false, 'error' => 'Save the lesson before changing publish.']), 400, ['Content-Type' => 'application/json']);
        }
        $context_id = ReqScope::currentContextId();
        if ( $context_id < 1 || ! LtiContentService::setPublished($context_id, (int) $contentId, $want) ) {
            return new Response(json_encode(['success' => false, 'error' => 'That launch was not found in this course.']), 400, ['Content-Type' => 'application/json']);
        }
        return new Response(json_encode(['success' => true, 'published' => $want]), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Flip publish on one quiz that is already in the saved lesson.
     */
    private function authorPublishQuiz() {
        $quiz_id = (int) U::get($_POST, 'quiz_id', 0);
        $want = $this->postedPublishedFlag();
        if ( $quiz_id < 1 || $want === null ) {
            return new Response(json_encode(['success' => false, 'error' => 'Missing publish data']), 400, ['Content-Type' => 'application/json']);
        }
        $saved = $this->savedQuizIds();
        if ( ! isset($saved[$quiz_id]) ) {
            return new Response(json_encode(['success' => false, 'error' => 'Save the lesson before changing publish.']), 400, ['Content-Type' => 'application/json']);
        }
        $context_id = ReqScope::currentContextId();
        if ( $context_id < 1 ) {
            return new Response(json_encode(['success' => false, 'error' => 'No course context']), 400, ['Content-Type' => 'application/json']);
        }
        if ( $want ) {
            if ( ! Quiz1Repository::publish($quiz_id, $context_id) ) {
                return new Response(json_encode(['success' => false, 'error' => 'Quiz not found in this course']), 400, ['Content-Type' => 'application/json']);
            }
        } else if ( ! Quiz1Repository::unpublish($quiz_id, $context_id) ) {
            return new Response(json_encode(['success' => false, 'error' => 'Quiz not found in this course']), 400, ['Content-Type' => 'application/json']);
        }
        return new Response(json_encode(['success' => true, 'published' => $want]), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Store a due date on the link this tool or quiz already has.
     */
    private function authorSetDue() {
        global $CFG, $PDOX;
        $raw = U::get($_POST, 'due');
        $raw = is_string($raw) ? $raw : '';
        $endSql = GradeUtil::parseDueDateEndOfDay($raw);
        if ( trim($raw) !== '' && $endSql === null ) {
            return new Response(json_encode(['success' => false, 'error' => 'Enter a due date as YYYY-MM-DD.']), 400, ['Content-Type' => 'application/json']);
        }
        $context_id = (int) ReqScope::currentContextId();
        if ( $context_id < 1 ) {
            return new Response(json_encode(['success' => false, 'error' => 'No course context']), 400, ['Content-Type' => 'application/json']);
        }
        if ( $this->postedDueTargetIsSaved() === false ) {
            return new Response(json_encode(['success' => false, 'error' => 'Save the lesson before changing the due date.']), 400, ['Content-Type' => 'application/json']);
        }
        LTIX::getConnection();
        $link_id = $this->dueLinkId($context_id);
        if ( $link_id < 1 ) {
            return new Response(json_encode(['success' => false, 'error' => 'This item has no link yet.']), 400, ['Content-Type' => 'application/json']);
        }
        $link = $PDOX->rowDie(
            "SELECT link_key, published FROM {$CFG->dbprefix}lti_link
             WHERE link_id = :LID AND context_id = :CID AND (deleted IS NULL OR deleted = 0)",
            array(':LID' => $link_id, ':CID' => $context_id)
        );
        if ( ! is_array($link) || (int) ($link['published'] ?? 0) !== 1 ) {
            return new Response(json_encode(['success' => false, 'error' => 'Save this due date on the lesson. It is copied to the link when you publish.']), 400, ['Content-Type' => 'application/json']);
        }
        $PDOX->queryDie(
            "UPDATE {$CFG->dbprefix}lti_link
             SET end_datetime = :E, updated_at = NOW()
             WHERE link_id = :LID AND context_id = :CID AND (deleted IS NULL OR deleted = 0)",
            array(
                ':E' => $endSql,
                ':LID' => $link_id,
                ':CID' => $context_id,
            )
        );
        GradeUtil::invalidateDueDatesCache($context_id);
        LessonDue::pullPublished($context_id, array((string) $link['link_key']));
        return new Response(json_encode([
            'success' => true,
            'due' => GradeUtil::dueDateInputValue($endSql),
        ]), 200, ['Content-Type' => 'application/json']);
    }

    /**
     * Whether the posted due-date target is in the saved lesson.
     *
     * Null when the post names no content, quiz, or resource link.
     *
     * @return bool|null
     */
    private function postedDueTargetIsSaved() {
        $content_id = (int) U::get($_POST, 'content_id', 0);
        if ( $content_id > 0 ) {
            $doc = Manifest::currentDocument();
            $data = is_array($doc) && isset($doc['json']) ? json_decode($doc['json'], true) : null;
            $saved = is_array($data) ? self::contentIdsInDocument($data) : array();
            return in_array($content_id, $saved, true);
        }
        $quiz_id = (int) U::get($_POST, 'quiz_id', 0);
        if ( $quiz_id > 0 ) {
            return isset($this->savedQuizIds()[$quiz_id]);
        }
        $rlid = trim((string) U::get($_POST, 'resource_link_id', ''));
        if ( $rlid === '' ) {
            return null;
        }
        return isset($this->savedLtiResourceLinkIds()[$rlid]);
    }

    /**
     * The link to update, or 0 when this post does not name one in this course.
     *
     * @param int $context_id
     */
    private function dueLinkId($context_id) {
        global $CFG, $PDOX;
        $content_id = (int) U::get($_POST, 'content_id', 0);
        if ( $content_id > 0 ) {
            $row = LtiContentService::find($context_id, $content_id);
            if ( $row === null || empty($row['link_id']) ) {
                return 0;
            }
            return (int) $row['link_id'];
        }
        $quiz_id = (int) U::get($_POST, 'quiz_id', 0);
        if ( $quiz_id > 0 ) {
            $row = $PDOX->rowDie(
                "SELECT link_id FROM {$CFG->dbprefix}quiz1_quiz
                 WHERE quiz_id = :QID AND context_id = :CID",
                array(':QID' => $quiz_id, ':CID' => $context_id)
            );
            if ( ! is_array($row) || empty($row['link_id']) ) {
                return 0;
            }
            return (int) $row['link_id'];
        }
        $rlid = trim((string) U::get($_POST, 'resource_link_id', ''));
        if ( $rlid === '' ) {
            return 0;
        }
        $row = $PDOX->rowDie(
            "SELECT link_id FROM {$CFG->dbprefix}lti_link
             WHERE context_id = :CID AND link_key = :LK AND (deleted IS NULL OR deleted = 0)",
            array(':CID' => $context_id, ':LK' => $rlid)
        );
        if ( ! is_array($row) || empty($row['link_id']) ) {
            return 0;
        }
        return (int) $row['link_id'];
    }

    /**
     * @return bool|null
     */
    private function postedPublishedFlag() {
        $published = U::get($_POST, 'published');
        if ( $published === '1' || $published === 1 || $published === true ) {
            return true;
        }
        if ( $published === '0' || $published === 0 || $published === false ) {
            return false;
        }
        return null;
    }

    /**
     * Download the last saved lessons.json (manifest row or $CFG->lessons file).
     */
    public function authorExport(Request $request)
    {
        if ( ! $this->canAuthorLessons() ) {
            return new Response('Lesson authoring is not enabled', 403);
        }
        $this->requireInstructor(U::addSession($this->toolHome(self::ROUTE)));

        $doc = Manifest::currentDocument();
        if ( ! $doc ) {
            return new Response('Cannot find lessons file or course manifest', 500);
        }

        $decoded = json_decode($doc['json'], true);
        $title = is_array($decoded) && isset($decoded['title']) ? $decoded['title'] : 'lessons';
        $version = isset($doc['version']) ? (int) $doc['version'] : 0;
        $filename = Manifest::exportFilename($title, $version);
        $filename = str_replace(array('\\', '"'), '', $filename);

        return new Response($doc['json'], 200, array(
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store',
        ));
    }

    /**
     * Download Lessons JSON v2 (normalized foundational types + subtypes).
     * Available to instructors for classic file-backed courses as well as v2 manifests.
     */
    public function authorExportV2(Request $request)
    {
        $this->requireInstructor(U::addSession($this->toolHome(self::ROUTE)));
        if ( ! $this->canExportLessonsV2() ) {
            return new Response('Cannot find lessons file or course manifest', 404);
        }

        $doc = Manifest::currentDocument();
        if ( ! $doc ) {
            return new Response('Cannot find lessons file or course manifest', 500);
        }

        $decoded = json_decode($doc['json'], true);
        if ( ! is_array($decoded) ) {
            return new Response('Invalid lessons JSON', 500);
        }

        $json = \Tsugi\Services\Lessons\LessonsNormalize::serializeV2($decoded);
        $title = isset($decoded['title']) ? $decoded['title'] : 'lessons';
        $version = isset($doc['version']) ? (int) $doc['version'] : 0;
        $filename = Manifest::exportFilename($title, $version);
        $filename = preg_replace('/\.json$/', '-v2.json', $filename);
        $filename = str_replace(array('\\', '"'), '', $filename);

        return new Response($json, 200, array(
            'Content-Type' => 'application/json; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'no-store',
        ));
    }

    /**
     * Upload a lessons.json file and save it as a new manifest version (or replace the file).
     */
    public function authorImport(Request $request)
    {
        $author_url = U::addSession($this->withAuthorReturn($this->toolHome(self::ROUTE) . '/_author'));
        if ( ! $this->canAuthorLessons() ) {
            return new Response('Lesson authoring is not enabled', 403);
        }
        $this->requireInstructor($author_url);
        $csrf = self::requireCsrf($author_url);
        if ( $csrf ) {
            return $csrf;
        }

        if ( empty($_FILES['file']) || ! is_array($_FILES['file']) ) {
            U::flashError(__('No file uploaded.'));
            return new RedirectResponse($author_url);
        }
        $file = $_FILES['file'];
        if ( ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK ) {
            U::flashError(__('Upload failed.'));
            return new RedirectResponse($author_url);
        }
        $size = isset($file['size']) ? (int) $file['size'] : 0;
        if ( $size < 1 || $size > 5 * 1024 * 1024 ) {
            U::flashError(__('File must be between 1 byte and 5 MB.'));
            return new RedirectResponse($author_url);
        }
        $tmp = isset($file['tmp_name']) ? $file['tmp_name'] : '';
        if ( $tmp === '' || ! is_uploaded_file($tmp) ) {
            U::flashError(__('Upload failed.'));
            return new RedirectResponse($author_url);
        }

        $raw = file_get_contents($tmp);
        $lessons_data = json_decode($raw, true);
        if ( json_last_error() !== JSON_ERROR_NONE || ! is_array($lessons_data) ) {
            U::flashError(__('Invalid JSON: ') . json_last_error_msg());
            return new RedirectResponse($author_url);
        }

        $err = $this->persistLessonsArray($lessons_data, 'Import');
        if ( $err !== null ) {
            U::flashError($err);
            return new RedirectResponse($author_url);
        }

        U::flashSuccess(__('Imported lessons.json.'));
        return new RedirectResponse($author_url);
    }

    /**
     * Validate and persist a decoded lessons document. Returns an error message or null.
     *
     * @param array<string, mixed> $lessons_data
     * @return string|null
     */
    private function persistLessonsArray($lessons_data, $comment) {
        if ( ! Manifest::currentIsV2() ) {
            return 'Lesson authoring only saves Lessons JSON v2 to the course manifest';
        }
        $context_id = ReqScope::currentContextId();
        if ( $context_id < 1 ) {
            return 'No course context';
        }

        $err = \Tsugi\Services\Lessons\LessonsNormalize::invalidQuizIdError($lessons_data);
        if ( $err !== null ) {
            return $err;
        }

        $lessons_data = \Tsugi\Services\Lessons\LessonsNormalize::normalizeDocument($lessons_data);
        $err = $this->syncContentTitles($lessons_data, $context_id);
        if ( $err !== null ) {
            return $err;
        }
        $lessons_data = $this->applyPublication($lessons_data, $context_id);
        $lessons_data = JsonCatalog::keepStoredCatalogs($lessons_data, self::storedCatalogs($context_id));
        $lessons_data['lessons_json_version'] = \Tsugi\Services\Lessons\LessonsNormalize::FORMAT_VERSION;

        $json = Manifest::encode($lessons_data);
        $err = Manifest::validateJson($json);
        if ( $err !== null ) {
            return $err;
        }

        $previous = LessonDue::loadDocument($context_id);
        try {
            Manifest::saveNewVersion($context_id, $lessons_data, ReqScope::loggedInUserId(), $comment);
        } catch ( \InvalidArgumentException $e ) {
            return $e->getMessage();
        } catch ( \Exception $e ) {
            return 'Failed to save manifest';
        }
        LessonDue::pushChanges($context_id, $previous, $lessons_data);
        return null;
    }

    /**
     * Catalog list on the course's active manifest.
     *
     * This is lti_context.manifest_id, not the manifest id in this session.
     * A lesson save copies that list onto the submitted document. The session
     * can still point at an older version after catalogs were saved elsewhere.
     *
     * @param int $context_id
     * @return mixed
     */
    private static function storedCatalogs($context_id) {
        global $PDOX;
        if ( ! isset($PDOX) || ! is_object($PDOX) ) {
            LTIX::getConnection();
        }
        $id = Manifest::idForContext((int) $context_id);
        if ( $id < 1 ) {
            return null;
        }
        $json = Manifest::loadJson($id);
        if ( ! is_string($json) || $json === '' ) {
            return null;
        }
        $decoded = json_decode($json, true);
        if ( ! is_array($decoded) || ! array_key_exists('catalogs', $decoded) ) {
            return null;
        }
        return $decoded['catalogs'];
    }

    public static function launch(Application $app, $anchor=null)
    {
        global $CFG;

        $toolHome = static::determineToolHome(static::ROUTE);
        $redirect_path = U::addSession(static::determineParentPath(static::ROUTE));
        if ( $redirect_path == '') $redirect_path = '/';

        self::exitPlusLeftCourse();
        $l = Manifest::currentLessons();
        if ( ! $l ) {
            $app->tsugiFlashError(__('Cannot find lessons.json ($CFG->lessons) or an active course manifest'));
            return new RedirectResponse($redirect_path);
        }

        if ( is_string($anchor) && preg_match('/^content-(\d+)$/', $anchor, $content_match) ) {
            return self::launchContent($app, $l, (int) $content_match[1], $toolHome, $redirect_path);
        }

        $lti = $l->getLtiByRlid($anchor);
        if ( ! $lti ) {
            $app->tsugiFlashError(__('Cannot find lti resource link id'));
            return new RedirectResponse($redirect_path);
        }
        if ( $l->resourceLinkPublished($anchor) === false && ! $l->lessonsViewerIsInstructor() ) {
            $app->tsugiFlashError(__('This tool is not published.'));
            return new RedirectResponse(U::addSession($toolHome));
        }

        $module = $l->getModuleByRlid($anchor);

        $return_url = $module
            ? $toolHome . '/' . $module->anchor
            : $toolHome;

        $fallback_title = ( $module && isset($module->title) ) ? $module->title : '';

        return Tool::sendLti11LaunchFromLessonsItem(
            $app,
            $lti,
            $return_url,
            $redirect_path,
            $fallback_title,
            Tool::SESSION_LESSONS_GRADE_REFRESH_AFTER_LAUNCH
        );
    }

    /**
     * Launch a lesson item that points at lti_content.
     *
     * @param Application $app
     * @param LessonsService $lessons
     * @param int $contentId
     * @param string $toolHome
     * @param string $redirect_path
     * @return RedirectResponse|string
     */
    private static function launchContent(Application $app, LessonsService $lessons, $contentId, $toolHome, $redirect_path) {
        $item = $lessons->getItemByContentId($contentId);
        if ( ! $item ) {
            $app->tsugiFlashError(__('Cannot find lti resource link id'));
            return new RedirectResponse($redirect_path);
        }
        $visible = LtiContentService::studentVisible(ReqScope::currentContextId(), (int) $contentId);
        if ( $visible !== true && ! $lessons->lessonsViewerIsInstructor() ) {
            $app->tsugiFlashError(__('This tool is not published.'));
            return new RedirectResponse(U::addSession($toolHome));
        }
        $module = $lessons->getModuleByContentId($contentId);
        $return_url = $module
            ? $toolHome . '/' . $module->anchor
            : $toolHome;
        $row = LtiContentService::find(ReqScope::currentContextId(), (int) $contentId);
        if ( $row === null ) {
            $app->tsugiFlashError(__('This tool is not provisioned.'));
            return new RedirectResponse($redirect_path);
        }
        return Tool::sendLti11LaunchFromContent(
            $app,
            $row,
            $return_url,
            $redirect_path,
            Tool::SESSION_LESSONS_GRADE_REFRESH_AFTER_LAUNCH
        );
    }

    /**
     * emit the header material
     */
    public static function header(\Tsugi\Services\Lessons\LessonsService $lessons, $buffer=false) {
        global $CFG;
        ob_start();
        // See if there are any carousels in the lessons
        $carousel = false;
        foreach($lessons->lessons->modules as $module) {
            if ( isset($module->carousel) ) $carousel = true;
        }
        if ( $carousel ) {
?>
<link rel="stylesheet" href="<?= $CFG->staticroot ?>/plugins/jquery.bxslider/jquery.bxslider.css" type="text/css"/>
<?php
        }
        if ( isset($lessons->lessons->headers) && is_array($lessons->lessons->headers) ) {
            foreach($lessons->lessons->headers as $header) {
                $header = LessonsService::expandLink($header);
                echo($header);
                echo("\n");
            }
        }
        $ob_output = ob_get_contents();
        ob_end_clean();
        if ( $buffer ) return $ob_output;
        echo($ob_output);
    }

    public static function footer(\Tsugi\Services\Lessons\LessonsService $lessons, $buffer=false)
    {
        global $CFG;
        ob_start();
        if ( $lessons->isSingle() ) {
// http://bxslider.com/examples/video
?>
<script>
// A click on the dimmed margin does not close a lesson overlay. A miss
// while a video is playing was dismissing it. The close button still works.
function tsugiOpenLinkModal(id) {
    var overlay = document.getElementById(id);
    if (!overlay) {
        return;
    }
    var iframe = overlay.querySelector('iframe.tsugi-link-modal-frame');
    if (iframe && iframe.getAttribute('data-src')) {
        iframe.src = iframe.getAttribute('data-src');
    }
    overlay.style.display = 'block';
}
function tsugiCloseLinkModal(id) {
    var overlay = document.getElementById(id);
    if (!overlay) {
        return;
    }
    $(overlay).find('iframe').each(function() {
        this.src = '';
    });
    overlay.style.display = 'none';
}
</script>
<script type="module" src="<?= htmlspecialchars(\Tsugi\Controllers\StaticFiles::url('Lessons', 'tsugi-kaltura-video.js'), ENT_QUOTES, 'UTF-8') ?>"></script>
<script src="<?= $CFG->staticroot ?>/plugins/jquery.bxslider/plugins/jquery.fitvids.js">
</script>
<script src="<?= $CFG->staticroot ?>/plugins/jquery.bxslider/jquery.bxslider.js">
</script>
<script>
$(document).ready(function() {
    $('.bxslider').bxSlider({
        video: true,
        useCSS: false,
        adaptiveHeight: false,
        slideWidth: "350px",
        infiniteLoop: false,
        maxSlides: 2
    });
});
</script>
<?php
        } else { // isSingle()
// https://github.com/LinZap/jquery.waterfall
?>
<script type="text/javascript" src="<?= $CFG->staticroot ?>/js/waterfall-light.js"></script>
<script>
$(function(){
    $('#box').waterfall({refresh: 0})
});
</script>
<?php
        }
        if ( isset($lessons->lessons->footers) && is_array($lessons->lessons->footers) ) {
            foreach($lessons->lessons->footers as $footer) {
                $footer = LessonsService::expandLink($footer);
                echo($footer);
                echo("\n");
            }
        }
        $ob_output = ob_get_contents();
        ob_end_clean();
        if ( $buffer ) return $ob_output;
        echo($ob_output);

    } // end footer

    /*
     ** render
     */
    public static function render(\Tsugi\Services\Lessons\LessonsService $lessons, $buffer=false) {
        if ( ! $lessons->isSingle() && $lessons->isEmpty() ) {
            $title = isset($lessons->lessons->title) ? (string) $lessons->lessons->title : '';
            $html = '<div typeof="Course">'."\n";
            if ( $title !== '' ) {
                $html .= '<h1>'.htmlspecialchars($title, ENT_QUOTES, 'UTF-8')."</h1>\n";
            }
            $html .= '<p>'.htmlspecialchars(__('There is no Lessons content.'), ENT_QUOTES, 'UTF-8')."</p>\n";
            $html .= '</div>'."\n";
            if ( $buffer ) {
                return $html;
            }
            echo($html);
            return;
        }
        if ( $lessons->isSingle() ) {
            return self::renderSingle($lessons, $buffer);
        } else {
            return self::renderAll($lessons, $buffer);
        }
    }

    /**
     * Progress or due rollup badge for module cards and single-module title (percent mode vs due mode).
     *
     * @param string[] $rlids
     * @param array<string,float> $allgrades
     * @param array<string,array<string,mixed>> $duedates
     * @param bool $show_rollup_due_date If false (all-modules cards), status-only due badge (no date). Rollup Upcoming: show percent if above zero; at 0% cards show nothing, single-module title still shows upcoming due badge with date.
     */
    protected static function echoModuleAggregateProgressBadge(\Tsugi\Services\Lessons\LessonsService $lessons, $possible_points, $actual_points, $rlids, $allgrades, $duedates, $show_rollup_due_date = true) {
        if ( $possible_points <= 0 ) {
            return;
        }
        $percent = (int) round(($actual_points / $possible_points) * 100);
        $hasDue = $lessons->moduleHasLtiDueDateInContext($rlids, $duedates);
        if ( ! $hasDue ) {
            if ( $percent == 0 ) {
                return;
            }
            if ( $percent == 100 ) {
                echo('<span class="tsugi-progress-badge tsugi-progress-badge-check" title="Complete: 100%">100%</span>');
            } else {
                echo('<span class="tsugi-progress-badge tsugi-progress-badge-percent" title="Progress: '.$percent.'%">'.$percent.'%</span>');
            }
            return;
        }
        $rollup = $lessons->moduleWorstDueRollup($rlids, $allgrades, $duedates);
        if ( $rollup === null ) {
            if ( $percent > 0 ) {
                echo('<span class="tsugi-progress-badge tsugi-progress-badge-percent" title="Progress: '.$percent.'%">'.$percent.'%</span>');
            }
            return;
        }
        if ( $rollup['modifier'] === 'tsugi-assignments-due-future' ) {
            if ( $percent > 0 ) {
                echo('<span class="tsugi-progress-badge tsugi-progress-badge-percent" title="Progress: '.$percent.'%">'.$percent.'%</span>');
                return;
            }
            if ( ! $show_rollup_due_date ) {
                return;
            }
            /* single-module title at 0%: fall through — show Upcoming + due date */
        }
        if ( $rollup['modifier'] === 'tsugi-assignments-due-recorded' && ! $show_rollup_due_date ) {
            if ( $percent > 0 ) {
                echo('<span class="tsugi-progress-badge tsugi-progress-badge-percent" title="Progress: '.$percent.'%">'.$percent.'%</span>');
            }
            return;
        }
        $stateText = self::assignmentsDueStateVisibleLabel($rollup['modifier']);
        $a11yExtras = '';
        if ( ! $show_rollup_due_date ) {
            $tip = __('Due').' '.$rollup['date_disp'];
            $label = $stateText.'. '.$tip;
            $a11yExtras = ' title="'.htmlspecialchars($tip, ENT_QUOTES, 'UTF-8').'" aria-label="'.
                htmlspecialchars($label, ENT_QUOTES, 'UTF-8').'"';
        }
        echo('<span class="tsugi-assignments-due tsugi-assignments-due-badge '.$rollup['modifier'].'"'.$a11yExtras.'>');
        if ( $stateText !== '' ) {
            echo('<span class="tsugi-assignments-due-state">'.htmlspecialchars($stateText).'</span>');
        }
        if ( $show_rollup_due_date ) {
            if ( $stateText !== '' ) {
                echo(' ');
            }
            echo('<span class="tsugi-assignments-due-detail"><span class="tsugi-assignments-due-lbl">'.__('Due').'</span> ');
            echo(htmlspecialchars($rollup['date_disp']).'</span>');
        }
        echo('</span>');
    }

    /**
     * Card icon color: percent mode uses blue/green; due mode uses rollup (100% stays green).
     *
     * @param array{modifier:string}|null $rollup from moduleWorstDueRollup when due mode and not 100%
     */
    private static function moduleCardIconColorStyle($percent, $hasDueMode, $rollup) {
        if ( ! $hasDueMode ) {
            if ( $percent == 100 ) {
                return 'color: #0c3d17;';
            }
            if ( $percent > 0 && $percent < 100 ) {
                return 'color: #084298;';
            }
            return '';
        }
        if ( $percent == 100 ) {
            return 'color: #0c3d17;';
        }
        if ( $rollup === null ) {
            if ( $percent > 0 && $percent < 100 ) {
                return 'color: #084298;';
            }
            return '';
        }
        switch ( $rollup['modifier'] ) {
            case 'tsugi-assignments-due-past':
                return 'color: #b02a37;';
            case 'tsugi-assignments-due-soon':
                return 'color: #5c4500;';
            case 'tsugi-assignments-due-future':
                return 'color: #495057;';
            case 'tsugi-assignments-due-completed':
                return 'color: #0c3d17;';
            case 'tsugi-assignments-due-neutral':
            default:
                return 'color: #6c757d;';
        }
    }

    /**
     * Single-module h1 matching the all-modules card header (image, index:title, progress or due rollup badge).
     */
    private static function echoModuleTitleBarMatchingCard(\Tsugi\Services\Lessons\LessonsService $lessons, $module, $allgrades, $duedates) {
        $modProgress = $lessons->moduleLtiProgressPoints($module, $allgrades, $duedates);
        $possible_points = $modProgress[0];
        $actual_points = $modProgress[1];
        $rlids = $modProgress[2];
        echo('<h1 property="oer:name" class="tsugi-lessons-module-title tsugi-lessons-module-title-cardmatch">');
        if ( isset($module->image) ) {
            echo('<img class="tsugi-all-modules-image-icon" aria-hidden="true" style="float: left; width: 2em; padding-right: 5px;" src="'.LessonsService::expandLink($module->image).'">');
        }
        $title_line = $lessons->position . ': ' . $module->title;
        echo(htmlentities($title_line));
        self::echoModuleAggregateProgressBadge($lessons, $possible_points, $actual_points, $rlids, $allgrades, $duedates);
        if ( isset($module->anchor) ) {
            self::echoClassroomModuleInstall((string) $module->anchor, (string) $module->title);
        }
        echo("</h1>\n");
        if ( isset($module->image) ) {
            echo('<div class="tsugi-lessons-module-title-clearfix" style="clear:both;"></div>'."\n");
        }
    }

    /**
     * Previous / All / Next. Content uses the same bar without All.
     *
     * @param \Tsugi\Services\Lessons\LessonsService $lessons
     * @param bool $showAll Card view includes All. Content leaves it off.
     */
    protected static function echoModulePager($lessons, $showAll = true) {
        if ( $lessons->getSetting('prev-next') == "right" ) {
            echo('<div typeof="oer:Lesson" style="float:right; padding-left: 5px; vertical-align: text-top;"><ul class="pager tsugi-lessons-pager">'."\n");
        } else if ( $lessons->getSetting('prev-next') == "left" ) {
            echo('<div typeof="oer:Lesson" style="float:left; padding-left: 5px; vertical-align: text-top;"><ul class="pager tsugi-lessons-pager">'."\n");
        } else {
            echo('<div typeof="oer:Lesson" style="padding-left: 5px; vertical-align: text-top;"><ul class="pager tsugi-lessons-pager">'."\n");
        }
        $all = U::get_rest_parent();
        list($prevAnchor, $nextAnchor) = static::pagerStepAnchors($lessons);
        if ( $prevAnchor === null || $prevAnchor === '' ) {
            echo('<li class="previous" style="visibility:hidden" aria-hidden="true">&larr; '.__('Previous').'</li>'."\n");
        } else {
            $prev = $all . '/' . urlencode($prevAnchor);
            echo('<li class="previous"><a href="'.$prev.'">&larr; '.__('Previous').'</a></li>'."\n");
        }
        if ( $showAll ) {
            echo('<li><a href="'.$all.'">'.__('All').' ('.$lessons->position.' / '.count($lessons->lessons->modules).')</a></li>');
        }
        if ( $nextAnchor === null || $nextAnchor === '' ) {
            echo('<li class="next" style="visibility:hidden" aria-hidden="true">&rarr; '.__('Next').'</li>'."\n");
        } else {
            $next = $all . '/' . urlencode($nextAnchor);
            echo('<li class="next"><a href="'.$next.'">&rarr; '.__('Next').'</a></li>'."\n");
        }
        echo("</ul></div>\n");
    }

    /**
     * Anchors on either side of the open module.
     *
     * Card view steps through every module. Content overrides this and
     * stays on the modules its sidebar shows.
     *
     * @param \Tsugi\Services\Lessons\LessonsService $lessons
     * @return array{0:?string,1:?string}
     */
    protected static function pagerStepAnchors($lessons) {
        $modules = (isset($lessons->lessons->modules) && is_array($lessons->lessons->modules))
            ? $lessons->lessons->modules : array();
        $pos = (int) $lessons->position;
        $prev = null;
        $next = null;
        if ( $pos > 1 && isset($modules[$pos - 2]) && isset($modules[$pos - 2]->anchor) ) {
            $prev = (string) $modules[$pos - 2]->anchor;
        }
        if ( $pos >= 1 && $pos < count($modules) && isset($modules[$pos]) && isset($modules[$pos]->anchor) ) {
            $next = (string) $modules[$pos]->anchor;
        }
        return array($prev, $next);
    }

    /**
     * Outline omits this bar. Content keeps Previous and Next.
     *
     * @param \Tsugi\Services\Lessons\LessonsService $lessons
     * @param object $module
     * @param array<string,float> $allgrades
     * @param array<string,array<string,mixed>> $duedates
     */
    protected static function echoSingleModuleChrome($lessons, $module, $allgrades, $duedates) {
        static::echoModulePager($lessons);
        self::echoModuleTitleBarMatchingCard($lessons, $module, $allgrades, $duedates);
    }

    /**
     * One step root per module. Outline omits the id so a long page can have several.
     */
    protected static function includeStepRoot() {
        return true;
    }

    protected static function stepRootUsesId() {
        return true;
    }

    /**
     * The anchor is the checkbox store shared by Lessons, Content, and Outline.
     *
     * @param \Tsugi\Services\Lessons\LessonsService $lessons
     */
    protected static function echoStepRootOpen($lessons) {
        $anchor = '';
        if ( isset($lessons->module->anchor) ) {
            $anchor = (string) $lessons->module->anchor;
        }
        $id = static::stepRootUsesId() ? ' id="tsugi-step-root"' : '';
        $key = htmlspecialchars($anchor, ENT_QUOTES, 'UTF-8');
        echo('<div'.$id.' data-tsugi-step-root data-tsugi-step-key="'.$key.'">'."\n");
    }

    /**
     * Google Classroom install dialog. Outline emits this once for the page.
     */
    protected static function echoSingleClassroomChrome() {
        if ( self::isGoogleClassroomInstructor() && isset($_SESSION['gc_count']) ) {
            echo('<script src="https://apis.google.com/js/platform.js" async defer></script>'."\n");
            self::echoClassroomInstallDialog();
        }
    }

    /*
     * render a lesson
     */
    public static function renderSingle(\Tsugi\Services\Lessons\LessonsService $lessons, $buffer=false) {
        global $CFG, $OUTPUT;
        ob_start();
        $gclass = self::isGoogleClassroomInstructor();
        $module = $lessons->module;
        
        // Ensure module is set
        if ( !$module ) {
            echo('<p>Error: Module not found.</p>');
            $ob_output = ob_get_contents();
            ob_end_clean();
            if ( $buffer ) return $ob_output;
            echo($ob_output);
            return;
        }
        

        // Load all the Grades so far for progress badges
        $allgrades = array();
        $rows = GradeUtil::loadGradesCurrentUser();
        foreach ( $rows as $row ) {
            $allgrades[$row['resource_link_id']] = $row['grade'];
        }
        $moduleDueDates = array();
        if ( ReqScope::currentContextId() !== 0 ) {
            $moduleDueDates = GradeUtil::loadDueDatesForDisplay(ReqScope::currentContextId());
        }
        $lessons->setModuleProgressContext($allgrades, $moduleDueDates);

            static::echoSingleClassroomChrome();
            static::echoSingleModuleChrome($lessons, $module, $allgrades, $moduleDueDates);

            // Check if module uses items array (new format)
            // Direct access to items property - json_decode creates stdClass objects, arrays stay as arrays
            $has_items = false;
            $items_array = null;
            if ( isset($module->items) ) {
                $items_array = $module->items;
                // json_decode keeps JSON arrays as PHP arrays, so this should work
                if ( is_array($items_array) && count($items_array) > 0 ) {
                    $has_items = true;
                }
            }
            $has_legacy = isset($module->videos) || isset($module->lti) || isset($module->discussions) || 
                         isset($module->references) || isset($module->slides) || isset($module->assignment) || 
                         isset($module->solution) || isset($module->carousel);
            
            // Check debug flag
            $debug_conversion = $CFG->getExtension('lessons_debug_conversion', false);
            $stepRoot = $lessons->stepsEnabled() && static::includeStepRoot();
            $openedStepRoot = false;
            
            if ( $has_items ) {
                // New format: render items array
                if ( $debug_conversion && $has_legacy ) {
                    echo('<div style="border: 2px solid blue; padding: 10px; margin: 10px 0;"><h3 style="color: blue;">NEW FORMAT (items array):</h3>');
                }
                // Render description if present (module image is shown in title bar with the card-style header)
                if ( isset($module->description) ) {
                    echo('<p property="oer:description" class="tsugi-lessons-module-description">'.$module->description."</p>\n");
                }
                if ( $stepRoot ) {
                    static::echoStepRootOpen($lessons);
                    $openedStepRoot = true;
                }
                
                // Render items in order. Headings (and text / non-list items) sit
                // outside the list. One <ul> runs until the next heading — subtype
                // does not start a new list.
                $in_list = false;
                $sectionOpen = false;
                foreach($items_array as $item) {
                    $item_obj = is_array($item) ? (object)$item : $item;
                    // Skip malformed items (e.g., objects that should be arrays)
                    if ( isset($item_obj->type) && $item_obj->type == 'ltis' && isset($item_obj->items) && !is_array($item_obj->items) ) {
                        continue;
                    }

                    $type = isset($item_obj->type) ? $item_obj->type : '';
                    $is_heading = LessonsNormalize::isHeading($item_obj);
                    $is_text = ($type == 'text');
                    $in_content_list = ( ! $is_heading && ! $is_text
                        && LessonsNormalize::sectionGroup($item_obj) );

                    if ( $is_heading ) {
                        if ( $in_list ) {
                            echo("</ul>\n");
                            $in_list = false;
                        }
                        if ( $sectionOpen ) {
                            static::closeHeadingSection();
                        }
                        static::openHeadingSection($item_obj);
                        $sectionOpen = true;
                        continue;
                    }

                    if ( ! $in_content_list ) {
                        if ( $in_list ) {
                            echo("</ul>\n");
                            $in_list = false;
                        }
                        self::renderItem($lessons, $item_obj, $module, $gclass);
                        continue;
                    }

                    if ( ! $in_list ) {
                        echo('<ul class="tsugi-lessons-content-list">'."\n");
                        $in_list = true;
                    }

                    self::renderItem($lessons, $item_obj, $module, $gclass);
                }

                if ( $in_list ) {
                    echo("</ul>\n");
                }
                if ( $sectionOpen ) {
                    static::closeHeadingSection();
                }
                if ( $openedStepRoot ) {
                    echo("</div>\n");
                }
                
                if ( $debug_conversion && $has_legacy ) {
                    echo('</div>');
                    echo('<div style="border: 2px solid red; padding: 10px; margin: 10px 0;"><h3 style="color: red;">LEGACY FORMAT (old arrays):</h3>');
                }
                
                // If debug is off or no legacy format, return early (only render items)
                if ( !$debug_conversion || !$has_legacy ) {
                    return self::finishSingle($lessons, $buffer);
                }
                // Otherwise continue to render legacy format below
            }

            // Legacy format: continue with existing rendering
            if ( isset($module->carousel) ) {
                $carousel = $module->carousel;
                $videotitle = __($lessons->getSetting('videos-title', 'Videos'));
                echo($gclass ? $videotitle . ': <ul>' : '<ul class="bxslider">'."\n");
                foreach($carousel as $video ) {
                    echo('<li>');
                    if ( self::renderLegacyAuthorVideo($video, $gclass) ) {
                        echo('</li>');
                        continue;
                    }
                    if ( $gclass ) {
                        $yurl = U::youtubeWatchUrl($video->youtube);
                        self::classroomLink($video->title, $yurl);
                    } else if ( !empty($CFG->youtube_use_labnol) ) {
                        $OUTPUT->embedYouTube($video->youtube, $video->title);
                    } else {
                        $yurl = U::youtubeWatchUrl($video->youtube);
                        echo('<a href="'.htmlspecialchars($yurl).'" target="_blank" rel="noopener noreferrer" typeof="oer:MediaObject">'.htmlentities($video->title).'</a>');
                    }
                    echo('</li>');
                }
                echo("</ul>\n");
            }

            if ( isset($module->description) ) {
                echo('<p property="oer:description" class="tsugi-lessons-module-description">'.$module->description."</p>\n");
            }

            $legacyStepRoot = false;
            if ( $stepRoot && ! $openedStepRoot ) {
                static::echoStepRootOpen($lessons);
                $legacyStepRoot = true;
            }
            echo("<ul>\n");

            if ( isset($module->videos) ) {
                $videos = $module->videos;
                $media_folder = $CFG->getExtension('media_folder', null);
                $media_base = $CFG->getExtension('media_base', null);
                echo('<li typeof="oer:SupportingMaterial" class="tsugi-lessons-module-videos">');
                $videotitle = __($lessons->getSetting('videos-title', 'Videos'));
                echo("<p>");
                echo($videotitle);
                echo("</p>");
                echo('<ul class="tsugi-lessons-module-videos-ul">'."\n");
                $lecno = 0;
                foreach($videos as $video ) {
                    $media_file = $video->media ?? null;
                    echo('<li typeof="oer:SupportingMaterial" class="tsugi-lessons-module-video">');
                    if ( self::renderLegacyAuthorVideo($video, $gclass) ) {
                        echo("</li>\n");
                        continue;
                    }
                    $kaltura_url = LessonsService::kalturaEmbedUrl($video);
                    if ( $kaltura_url ) {
                        if ( $gclass ) {
                            self::classroomLink($video->title, LessonsService::kalturaTabUrl($video));
                        } else {
                            self::renderKalturaOverlay(
                                $video->title,
                                $kaltura_url,
                                false,
                                LessonsService::kalturaTabUrl($video)
                            );
                        }
                    } else if ( is_string($media_file) && is_string($media_base) && is_string($media_folder) &&
                        file_exists($media_folder . '/' . $media_file) ) {
                        $media_path = $media_base . '/' . $media_file;
?>
<a href="<?= htmlspecialchars($media_path, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer" typeof="oer:MediaObject"><?= htmlentities($video->title) ?></a>
<?php
                    } else {
                        $yurl = U::youtubeWatchUrl($video->youtube);
                        if ( !empty($CFG->youtube_use_labnol) ) {
                        $lecno = $lecno + 1;
                        $navid = md5($lecno.$yurl);
                        // https://www.w3schools.com/howto/howto_js_fullscreen_overlay.asp
?>
<div id="<?= $navid ?>" class="w3schools-overlay" role="dialog" aria-modal="true" aria-label="Video: <?= htmlspecialchars($video->title, ENT_QUOTES, 'UTF-8') ?>">
  <div class="w3schools-overlay-content" style="background-color: black;">
  <button type="button" class="tsugi-overlay-close" aria-label="Close" onclick="document.getElementById('<?= $navid ?>').style.display='none'; if(typeof labnolStopPlayers==='function') labnolStopPlayers();">×</button>
  <div class="youtube-player" data-id="<?= $video->youtube ?>"></div>
  </div>
</div>
<a href="<?= htmlspecialchars($yurl, ENT_QUOTES, 'UTF-8') ?>" typeof="oer:MediaObject" class="tsugi-video-play-btn" target="_blank" rel="noopener noreferrer" onclick="document.getElementById('<?= $navid ?>').style.display = 'block'; return false;"><?= htmlentities($video->title) ?></a>
<?php
                        } else {
                        echo('<a href="'.htmlspecialchars($yurl).'" target="_blank" rel="noopener noreferrer" typeof="oer:MediaObject">'.htmlentities($video->title).'</a>');
                        }
                    }
                    echo("</li>\n");
                }
                echo("</ul></li>\n");
            }

            if ( isset($module->lectures) ) {
                $lectures = $module->lectures;
                echo('<li typeof="oer:SupportingMaterial" class="tsugi-lessons-module-lectures">');
                $lecturetitle = __($lessons->getSetting('lectures-title', 'Lectures'));
                echo("<p>");
                echo($lecturetitle);
                echo("</p>");
                echo('<ul class="tsugi-lessons-module-lectures-ul">'."\n");
                $lecno = 1;
                foreach($lectures as $lecture ) {
                    $lecno = $lecno + 1;
                    if ( isset($lecture->youtube) ) {
                        echo('<li typeof="oer:SupportingMaterial" class="tsugi-lessons-module-lecture tsugi-lessons-module-lecture-youtube">');
                        $yurl = U::youtubeWatchUrl($lecture->youtube);
                        if ( !empty($CFG->youtube_use_labnol) ) {
                        // https://www.w3schools.com/howto/howto_js_fullscreen_overlay.asp
                        $navid = md5($lecno.$yurl);
?>
<div id="<?= $navid ?>" class="w3schools-overlay" role="dialog" aria-modal="true" aria-label="Video: <?= htmlspecialchars($lecture->title, ENT_QUOTES, 'UTF-8') ?>">
  <div class="w3schools-overlay-content" style="background-color: black;">
  <button type="button" class="tsugi-overlay-close" aria-label="Close" onclick="document.getElementById('<?= $navid ?>').style.display='none'; if(typeof labnolStopPlayers==='function') labnolStopPlayers();">×</button>
  <div class="youtube-player" data-id="<?= $lecture->youtube ?>"></div>
  </div>
</div>
<a href="<?= htmlspecialchars($yurl, ENT_QUOTES, 'UTF-8') ?>" typeof="oer:MediaObject" class="tsugi-video-play-btn" target="_blank" rel="noopener noreferrer" onclick="document.getElementById('<?= $navid ?>').style.display = 'block'; return false;"><?= htmlentities($lecture->title) ?></a>
<?php
                        } else {
                        echo('<a href="'.htmlspecialchars($yurl).'" target="_blank" rel="noopener noreferrer" typeof="oer:MediaObject">'.htmlentities($lecture->title).'</a>');
                        }
                        echo('</li>');
                    } else if ( isset($lecture->audio) ) {
                        echo('<li typeof="oer:SupportingMaterial" class="tsugi-lessons-module-lecture tsugi-lessons-module-lecture-audio">');
                        // self::classroomLink($lecture->title, $lecture->audio);
                        $navid = md5($lecno.$lecture->audio);
                        $audio_url = htmlspecialchars(LessonsService::expandLink($lecture->audio), ENT_QUOTES, 'UTF-8');
?>
<div id="<?= $navid ?>" class="w3schools-overlay" role="dialog" aria-modal="true" aria-label="Audio: <?= htmlspecialchars($lecture->title, ENT_QUOTES, 'UTF-8') ?>">
  <div class="w3schools-overlay-content" style="background-color: black;">
  <button type="button" class="tsugi-overlay-close" aria-label="Close" onclick="document.getElementById('<?= $navid ?>').style.display='none';">×</button>
<h2><?= htmlentities($lecture->title) ?></h2>
  <audio controls preload='none' src="<?= $audio_url ?>"></audio>
  </div>
</div>
<a href="<?= $audio_url ?>" class="tsugi-video-play-btn" target="_blank" rel="noopener noreferrer" onclick="document.getElementById('<?= $navid ?>').style.display = 'block'; return false;"><?= htmlentities($lecture->title) ?></a>
<?php
                        echo('</li>');
                    } else if ( isset($lecture->video) ) {
                        echo('<li typeof="oer:SupportingMaterial" class="tsugi-lessons-module-lecture tsugi-lessons-module-lecture-video">');
                        $video_url = htmlspecialchars(LessonsService::expandLink($lecture->video), ENT_QUOTES, 'UTF-8');
                        $navid = md5($lecno.$lecture->video);
?>
<div id="<?= $navid ?>" class="w3schools-overlay" role="dialog" aria-modal="true" aria-label="Video: <?= htmlspecialchars($lecture->title, ENT_QUOTES, 'UTF-8') ?>">
  <div class="w3schools-overlay-content" style="background-color: black;">
  <button type="button" class="tsugi-overlay-close" aria-label="Close" onclick="document.getElementById('<?= $navid ?>').style.display='none';">×</button>
  <video controls style="width:95%;" preload="none" src="<?= $video_url ?>"></video>
  </div>
</div>
<a href="<?= $video_url ?>" typeof="oer:MediaObject" class="tsugi-video-play-btn" target="_blank" rel="noopener noreferrer" onclick="document.getElementById('<?= $navid ?>').style.display = 'block'; return false;"><?= htmlentities($lecture->title) ?></a>
<?php
                        echo('</li>');
                    }
                }
                echo("</ul></li>\n");
            }

            if ( isset($module->slides) ) {
                $singular = 'slide';
                $plural = $singular.'s';
                echo('<li typeof="oer:SupportingMaterial" class="tsugi-lessons-module-slides">');
                echo("<p>");
                $slidestitle = __($lessons->getSetting($plural.'title', ucfirst($plural)));
                echo(__($slidestitle));
                echo("</p>");
                echo('<ul class="tsugi-lessons-module-'.$plural.'-ul">'."\n");
                foreach($module->slides as $slide ) {
                    if ( is_string($slide) ) {
                        $slide_title = basename($slide);
                        $slide_href = $slide;
                    } else {
                        $slide_title = $slide->title ;
                        $slide_href = $slide->href ;
                    }
                    echo('<li typeof="oer:SupportingMaterial" class="tsugi-lessons-module-'.$singular.'">');
                    echo('<span class="tsugi-lessons-module-'.$singular.'-icon"></span>');
                    echo('<span class="tsugi-lessons-module-'.$singular.'-link">');
                    self::classroomLink($slide_title, $slide_href);
                    echo("</span>\n");
                    echo('</li>'."\n");
                }
                if ( count($module->slides) > 0 ) {
                    echo("</ul></li>\n");
                }
            }
            if ( isset($module->chapters) ) {
                echo('<li typeof="SupportingMaterial">'.__('Chapters').': '.$module->chapters.'</a></li>'."\n");
            }
            if ( isset($module->assignment) ) {
                if ( $gclass ) {
                    echo('<li typeof="oer:Assessment">');
                    self::classroomLink(__('Assignment Specification'), $module->assignment);
                    echo('</li>'."\n");
                } else {
                    echo('<li typeof="oer:Assessment"><a href="'.$module->assignment.'" target="_blank" rel="noopener noreferrer">'.__('Assignment Specification').'</a></li>'."\n");
                }
            }
            if ( isset($module->solution) ) {
                if ( $gclass ) {
                    echo('<li typeof="oer:Assessment" class="tsugi-lessons-module-solution">');
                    self::classroomLink(__('Assignment Solution'), $module->solution);
                    echo('</li>'."\n");
                } else {
                    echo('<li typeof="oer:Assessment" class="tsugi-lessons-module-solution"><a href="'.$module->solution.'" target="_blank" rel="noopener noreferrer">'.__('Assignment Solution').'</a></li>'."\n");
                }
            }

            // Reference like entries
            $lists = array("reference", "assignment");
            foreach($lists as $list) {
                $singular = $list;
                $plural = $list."s";
                if ( isset($module->{$plural}) ) {
                    echo('<li typeof="oer:SupportingMaterial" class="tsugi-lessons-module-'.$plural.'">');
                    $list_title = __($lessons->getSetting($plural.'-title', ucfirst($plural)));
                    echo("<p>");
                    echo(__($list_title));
                    echo("</p>");
                    echo('<ul class="tsugi-lessons-module-'.$plural.'-ul">'."\n");
                    foreach($module->{$plural} as $reference ) {
                        echo('<li typeof="oer:SupportingMaterial" class="tsugi-lessons-module-'.$singular.'">');
                        echo('<span class="tsugi-lessons-module-'.$singular.'-icon"></span>');
                        echo('<span class="tsugi-lessons-module-'.$singular.'-link">');
                        self::classroomLink($reference->title, $reference->href);
                        echo("</span>\n");
                        echo('</li>'."\n");
                    }
                    echo("</ul></li>\n");
                }
            }

            // DISCUSSIONs not logged in
            if ( isset($module->discussions) && self::showLaunchLoginRequired() ) {
                $discussions = $module->discussions;
                echo('<li typeof="oer:Discussing" class="tsugi-lessons-module-discussions">');
                echo(__('Discussions:'));
                echo('<ul class="tsugi-lessons-module-discussions-ul"> <!-- start of discussions -->'."\n");
                foreach($discussions as $discussion ) {
                    $resource_link_title = isset($discussion->title) ? $discussion->title : $module->title;
                    echo('<li typeof="oer:Discussing" class="tsugi-lessons-module-discussion">'.htmlentities($resource_link_title).' ('.__('Login Required').') <br/>'."\n");
                    echo("\n</li>\n");
                }
                echo("</li></ul><!-- end of discussions -->\n");
            }

            // DISCUSSIONs logged in
            if ( isset($module->discussions) && self::launchSessionReady() )
            {
                $discussions = $module->discussions;
                echo('<li typeof="oer:Discussing" class="tsugi-lessons-module-discussions">');
                echo(__('Discussions:'));
                echo('<ul class="tsugi-lessons-module-discussions-ul"> <!-- start of discussions -->'."\n");
                $count = 0;
                foreach($discussions as $discussion ) {
                    $resource_link_title = isset($discussion->title) ? $discussion->title : $module->title;

                    if ( $gclass ) {
                        $discussionId = $discussion->resource_link_id ?? '';
                        $discussionurl = self::discussionHref($lessons, $discussionId);
                        echo('<li typeof="oer:Discussing" class="tsugi-lessons-module-discussion">');
                        self::echoClassroomTitle($resource_link_title, $discussionurl, null, false);
                        if ( $lessons->resourceLinkPublished($discussionId) !== false ) {
                            self::echoClassroomInstall($discussionId);
                        }
                        echo("</li>\n");
                        continue;
                    }

                    $launch_path = self::discussionHref($lessons, $discussion->resource_link_id ?? '');
                    $title = isset($discussion->title) ? $discussion->title : "Discussion";
                    echo('<li typeof="oer:Discussing" class="tsugi-lessons-module-discussion"><a href="'.$launch_path.'">'.htmlentities($title).'</a></li>'."\n");
                    echo("\n</li>\n");
                }

                echo("</li></ul><!-- end of discussions -->\n");
            }

            // LTIs not logged in
            if ( isset($module->lti) && self::showLaunchLoginRequired() ) {
                $ltis = $module->lti;
                echo('<li typeof="oer:Assessment" class="tsugi-lessons-module-ltis">');
                echo(__('Tools:'));
                echo('<ul class="tsugi-lessons-module-ltis-ul"> <!-- start of ltis -->'."\n");
                foreach($ltis as $lti ) {
                    $resource_link_title = isset($lti->title) ? $lti->title : $module->title;
                    $legacy_rlid = isset($lti->resource_link_id) ? $lti->resource_link_id : '';
                    if ( ! self::viewerMaySeePublishedLink($lessons, $legacy_rlid) ) {
                        continue;
                    }
                    $ltiClass = self::ltiStepClass($lessons, $lti);
                    if ( self::echoModuleStandIn($ltiClass, $resource_link_title, $module, $legacy_rlid, $lti, $lessons) ) {
                        continue;
                    }
                    echo('<li typeof="oer:Assessment" class="'.$ltiClass.'">'.htmlentities($resource_link_title).' ('.__('Login Required').') <br/>'."\n");
                    echo("\n</li>\n");
                }
                echo("</li></ul><!-- end of ltis -->\n");
            }

            // LTIs logged in
            if ( isset($module->lti) && self::launchSessionReady() )
            {
                $ltis = $module->lti;
                echo('<li typeof="oer:Assessment" class="tsugi-lessons-module-ltis">');
                echo(__('Tools:'));
                echo('<ul class="tsugi-lessons-module-ltis-ul"> <!-- start of ltis -->'."\n");
                $count = 0;
                foreach($ltis as $lti ) {
                    $resource_link_title = isset($lti->title) ? $lti->title : $module->title;
                    $legacy_rlid = isset($lti->resource_link_id) ? $lti->resource_link_id : '';
                    if ( ! self::viewerMaySeePublishedLink($lessons, $legacy_rlid) ) {
                        continue;
                    }
                    if ( $lessons->resourceLinkPublished($legacy_rlid) === false ) {
                        $resource_link_title .= ' ('.__('unpublished').')';
                    }

                    if ( self::ltiItemIsUnregistered($lti) ) {
                        echo('<li typeof="oer:Assessment" class="'.self::ltiStepClass($lessons, $lti).' tsugi-lessons-lti-unregistered">');
                        echo(htmlentities($resource_link_title).' ('.__('not provisioned').')');
                        echo('</li>'."\n");
                        continue;
                    }

                    if ( $gclass ) {
                        $ltiurl = $lessons->lessonsLaunchPath($lti->resource_link_id);
                        $ltiClass = self::ltiStepClass($lessons, $lti);
                        echo('<li typeof="oer:Assessment" class="'.$ltiClass.'">');
                        self::echoClassroomTitle($resource_link_title, $ltiurl, null, false);
                        if ( $lessons->resourceLinkPublished($legacy_rlid) !== false ) {
                            self::echoClassroomInstall($lti->resource_link_id ?? '');
                        }
                        echo("</li>\n");
                        continue;
                    }

                    $launch_path = $lessons->lessonsLaunchPath($lti->resource_link_id);
                    $title = isset($lti->title) ? $lti->title : "Autograder";
                    if ( $lessons->resourceLinkPublished($legacy_rlid) === false ) {
                        $title .= ' ('.__('unpublished').')';
                    }
                    $target = isset($lti->target) ? $lti->target : false;

                    $ltiClass = self::ltiStepClass($lessons, $lti);
                    echo('<li typeof="oer:Assessment" class="'.$ltiClass.'"><a');
                    if ( $target == "_blank" ) echo(' target="_blank" rel="noopener noreferrer" onclick="alert(\'Link will open in a new browser tab...\');" ');
                    echo(' href="'.$launch_path.'">'.htmlentities($title).'</a>');
                    $rlid = isset($lti->resource_link_id) ? $lti->resource_link_id : '';
                    self::echoLtiLinkProgressIndicators($rlid, $lti, $allgrades, $moduleDueDates);
                    self::echoItemDue($lti, $rlid, $moduleDueDates);
                    echo('</li>'."\n");
                }

                echo("</li></ul><!-- end of ltis -->\n");
            }

        echo("</ul>\n");
        if ( $legacyStepRoot ) {
            echo("</div>\n");
        }
        
        // Close legacy format div if it was opened (debug mode only)
        if ( $debug_conversion && $has_items && $has_legacy ) {
            echo('</div>');
        }

        return self::finishSingle($lessons, $buffer);
    } // End of renderSingle

    /**
     * One module card. Lessons lays these out in the waterfall. Content stacks them.
     *
     * @param \Tsugi\Services\Lessons\LessonsService $lessons
     * @param object $module
     * @param int $count Visible position, starting at 1
     * @param array<string,float> $allgrades
     * @param array<string,array<string,mixed>> $duedates
     * @param string $href
     * @param bool $selected
     */
    protected static function echoModuleCard($lessons, $module, $count, $allgrades, $duedates, $href, $selected = false) {
        $modProgress = $lessons->moduleLtiProgressPoints($module, $allgrades, $duedates);
        $possible_points = $modProgress[0];
        $actual_points = $modProgress[1];
        $rlids = $modProgress[2];
        $percent = 0;
        if ( $possible_points > 0 ) {
            $percent = (int) round(($actual_points / $possible_points)*100);
        }
        $hasDueMode = $possible_points > 0 && $lessons->moduleHasLtiDueDateInContext($rlids, $duedates);
        $rollupForIcon = null;
        if ( $hasDueMode && $percent < 100 ) {
            $rollupForIcon = $lessons->moduleWorstDueRollup($rlids, $allgrades, $duedates);
            if ( $rollupForIcon !== null && $rollupForIcon['modifier'] === 'tsugi-assignments-due-future' ) {
                $rollupForIcon = null;
            }
        }

        $articleClass = $selected ? 'card tsugi-outline-selected' : 'card';
        echo('<article class="'.$articleClass.'"><div>'."\n");
        $link_label = $count.': '.$module->title;
        $aria = ' aria-label="'.htmlspecialchars($link_label, ENT_QUOTES, 'UTF-8').'"';
        if ( $selected ) {
            $aria .= ' aria-current="page"';
        }
        echo('<a class="tsugi-lessons-module-card-link" href="'.$href.'"'.$aria.'>'."\n");
        if ( isset($module->icon) ) {
            $icon_color = self::moduleCardIconColorStyle($percent, $hasDueMode, $rollupForIcon);
            echo('<i class="fa '.$module->icon.' fa-2x" aria-hidden="true" style="float: left; padding-right: 5px;'.$icon_color.'"></i>');
        }
        if ( isset($module->image) ) {
            echo('<img class="tsugi-all-modules-image-icon" aria-hidden="true" style="float: left; width: 2em; padding-right: 5px;" src="'.LessonsService::expandLink($module->image).'">');
        }
        echo($link_label);
        self::echoModuleAggregateProgressBadge($lessons, $possible_points, $actual_points, $rlids, $allgrades, $duedates, false);
        echo("</a>\n");
        if ( isset($module->description) ) {
            $desc = $module->description;
            if ( strlen($desc) > 1000 ) $desc = substr($desc, 0, 1000);
            echo('<a class="tsugi-lessons-module-card-link" href="'.$href.'">'."\n");
            echo('<br clear="all"><p class="tsugi-card-description">'.$desc."</p>\n");
            echo("</a>\n");
        }
        echo("</div></article>\n");
        echo("<!--\n");
        print_r($allgrades);
        print_r($rlids);
        echo("\n-->\n");
    }

    public static function renderAll(\Tsugi\Services\Lessons\LessonsService $lessons, $buffer=false)
    {
        ob_start();

         // Load all the Grades so far
         $allgrades = array();
         $rows = GradeUtil::loadGradesCurrentUser();
         foreach ( $rows as $row ) {
             $allgrades[$row['resource_link_id']] = $row['grade'];
         }

        $duedates = array();
        if ( ReqScope::currentContextId() !== 0 ) {
            $duedates = GradeUtil::loadDueDatesForDisplay(ReqScope::currentContextId());
        }

        $gclass = self::isGoogleClassroomInstructor();
        if ( $gclass ) {
            self::echoClassroomInstallDialog();
        }
        echo('<div typeof="Course">'."\n");
        echo('<h1>'.$lessons->lessons->title);
        if ( $gclass ) {
            self::echoClassroomCourseInstall((string) ($lessons->lessons->title ?? ''));
        }
        echo("</h1>\n");
        echo('<p property="description">'.$lessons->lessons->description."</p>\n");
        echo('<div id="box">'."\n");
        $count = 0;

        foreach($lessons->lessons->modules as $module) {
        if ( isset($module->hidden) && $module->hidden ) continue;
	    if ( isset($module->login) && $module->login && ! ReqScope::isLoggedIn() ) continue;

            $count++;
            $href = U::get_rest_path() . '/' . urlencode($module->anchor);
            self::echoModuleCard($lessons, $module, $count, $allgrades, $duedates, $href, false);
        }
        echo('</div> <!-- box -->'."\n");
        echo('</div> <!-- typeof="Course" -->'."\n");
        $ob_output = ob_get_contents();
        ob_end_clean();
        if ( $buffer ) return $ob_output;
        echo($ob_output);
    }

    /**
     * Show or hide install icons for the rest of this session.
     *
     * @param LessonsService $lessons
     * @return string
     */
    private static function classroomInstallLinksToggleMarkup($lessons) {
        if ( ! self::canToggleClassroomInstallLinks() || ! $lessons->isSingle() ) {
            return '';
        }
        $open = self::classroomInstallLinksOpen();
        $path = $lessons->lessonsHome();
        $anchor = isset($lessons->module->anchor) ? trim((string) $lessons->module->anchor) : '';
        if ( $anchor !== '' ) {
            $path = rtrim($path, '/').'/'.rawurlencode($anchor);
        }
        $href = U::addSession(U::add_url_parm($path, 'classroom_links', $open ? 'hide' : 'show'));
        $label = $open ? __('Hide classroom links') : __('Show classroom install links');
        $safeHref = htmlspecialchars($href, ENT_QUOTES, 'UTF-8');
        $safeLabel = htmlspecialchars($label, ENT_QUOTES, 'UTF-8');
        return '<p class="tsugi-classroom-links-toggle" style="margin:1.5em 0 0.5em;">'
            .'<a href="'.$safeHref.'" style="display:inline-flex;align-items:center;gap:6px;">'
            .'<img height="16" width="16" alt="" src="https://www.gstatic.com/classroom/logo_square_48.svg">'
            .$safeLabel
            .'</a></p>'."\n";
    }

    /**
     * Classroom install icon for a lesson resource link. Shown in the
     * install view after the teacher has connected.
     *
     * @param string $resource_link_id
     */
    private static function echoClassroomInstall($resource_link_id) {
        global $CFG;
        if ( ! self::isGoogleClassroomInstructor() ) {
            return;
        }
        if ( ! is_string($resource_link_id) || $resource_link_id === '' ) {
            return;
        }
        $contextId = (int) ReqScope::currentContextId();
        if ( $contextId < 1 ) {
            $contextId = (int) ReqScope::currentContextIdLegacy();
        }
        $href = $CFG->wwwroot.'/gclass/assign?'.http_build_query(array(
            'rlid' => $resource_link_id,
            'context' => $contextId,
        ));
        $safeHref = htmlspecialchars($href, ENT_QUOTES, 'UTF-8');
        echo('<a href="'.$safeHref.'"');
        echo(' title="Install in Classroom" target="iframe-frame"'."\n");
        echo('onclick="showModalIframeUrl(this.title, \'iframe-dialog\', \'iframe-frame\', this.href, _TSUGI.spinnerUrl, true); return false;">'."\n");
        echo('<img height="16" width="16" alt="" src="https://www.gstatic.com/classroom/logo_square_48.svg"></a>'."\n");
    }

    /**
     * Classroom material for this lesson page. It signs the course and
     * does not create a resource link.
     *
     * @param string $anchor
     * @param string $title
     */
    private static function echoClassroomInstallDialog() {
        global $OUTPUT;
        if ( ! self::isGoogleClassroomInstructor() ) {
            return;
        }
        $src = htmlspecialchars((string) $OUTPUT->getSpinnerUrl(), ENT_QUOTES, 'UTF-8');
        echo('<style>
.ui-dialog:has(#iframe-dialog) {
    width: 440px !important;
    border: none;
    border-radius: 8px;
    box-shadow: 0 8px 28px rgba(32,33,36,.28);
}
.ui-dialog:has(#iframe-dialog) .ui-dialog-titlebar {
    background: #fff;
    border: 0;
    color: #3c4043;
    font-family: Roboto, Arial, sans-serif;
    font-weight: 500;
    padding: 14px 16px 0;
}
.ui-dialog:has(#iframe-dialog) .ui-dialog-titlebar-close {
    background: transparent;
    border: 0;
}
.ui-dialog:has(#iframe-dialog) .ui-dialog-content {
    padding: 0;
    overflow: hidden;
}
#iframe-frame {
    display: block;
    width: 100%;
    height: 480px !important;
    border: 0;
}
</style>
<div id="iframe-dialog" title="Read Only Dialog" style="display: none;">
   <iframe name="iframe-frame" id="iframe-frame" title="Install in Classroom" src="'.$src.'"></iframe>
</div>'."\n");
    }

    /**
     * Classroom material for the whole course. Opening it joins the course.
     *
     * @param string $title
     */
    private static function echoClassroomCourseInstall($title) {
        global $CFG;
        if ( ! self::lessonsUseManifest() ) {
            return;
        }
        if ( ! self::isGoogleClassroomInstructor() ) {
            return;
        }
        $contextId = (int) ReqScope::currentContextId();
        if ( $contextId < 1 ) {
            $contextId = (int) ReqScope::currentContextIdLegacy();
        }
        if ( $contextId < 1 ) {
            return;
        }
        $href = $CFG->wwwroot.'/gclass/assign?'.http_build_query(array(
            'join' => 'course',
            'title' => $title,
            'context' => $contextId,
        ));
        $safeHref = htmlspecialchars($href, ENT_QUOTES, 'UTF-8');
        echo(' <a href="'.$safeHref.'"');
        echo(' title="Install this course in Classroom" target="iframe-frame"'."\n");
        echo('onclick="showModalIframeUrl(this.title, \'iframe-dialog\', \'iframe-frame\', this.href, _TSUGI.spinnerUrl, true); return false;">'."\n");
        echo('<img height="16" width="16" alt="" src="https://www.gstatic.com/classroom/logo_square_48.svg"></a>'."\n");
    }

    protected static function echoClassroomModuleInstall($anchor, $title) {
        global $CFG;
        if ( ! self::lessonsUseManifest() ) {
            return;
        }
        if ( ! self::isGoogleClassroomInstructor() ) {
            return;
        }
        $anchor = trim($anchor);
        if ( $anchor === '' ) {
            return;
        }
        $contextId = (int) ReqScope::currentContextId();
        if ( $contextId < 1 ) {
            $contextId = (int) ReqScope::currentContextIdLegacy();
        }
        $href = $CFG->wwwroot.'/gclass/assign?'.http_build_query(array(
            'module' => $anchor,
            'title' => $title,
            'context' => $contextId,
        ));
        $safeHref = htmlspecialchars($href, ENT_QUOTES, 'UTF-8');
        echo('<a href="'.$safeHref.'"');
        echo(' title="Install this lesson in Classroom" target="iframe-frame"'."\n");
        echo('onclick="showModalIframeUrl(this.title, \'iframe-dialog\', \'iframe-frame\', this.href, _TSUGI.spinnerUrl, true); return false;">'."\n");
        echo('<img height="16" width="16" alt="" src="https://www.gstatic.com/classroom/logo_square_48.svg"></a>'."\n");
    }

    /**
     * Share-to-Classroom button for a plain link. The button carries the URL.
     *
     * @param string $title
     * @param string $url Already expanded
     */
    private static function echoClassroomShare($title, $url) {
        if ( ! self::isGoogleClassroomInstructor() ) {
            return;
        }
        if ( ! is_string($url) || $url === '' ) {
            return;
        }
        $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        $safeTitle = htmlspecialchars((string) $title, ENT_QUOTES, 'UTF-8');
        echo('<span class="tsugi-classroom-share" style="display:inline-flex;align-items:center;">');
        echo('<div class="g-sharetoclassroom" data-size="16" data-url="'.$safeUrl.'" ');
        echo(' data-itemtype="material" data-title="'.$safeTitle.'"></div>');
        echo('</span>');
    }

    /**
     * One classroom-mode line: the title is the link. Plain links also get share.
     *
     * @param string $title
     * @param string $url
     * @param mixed $icon_key
     * @param bool $share
     */
    private static function echoClassroomTitle($title, $url, $icon_key = null, $share = true) {
        $url = LessonsService::expandLink((string) $url);
        $safe = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
        echo('<span class="tsugi-gclass-line" style="display:inline-flex;align-items:center;gap:6px;">');
        echo('<a href="'.$safe.'" target="_blank" rel="noopener noreferrer" class="tsugi-lessons-link" typeof="oer:SupportingMaterial" style="display:inline-flex;align-items:center;">');
        if ( $icon_key !== null && $icon_key !== false && $icon_key !== '' ) {
            self::renderItemIcon($icon_key, $url);
        }
        echo(htmlentities((string) $title).'</a>');
        if ( $share ) {
            self::echoClassroomShare($title, $url);
        }
        echo('</span>');
    }

    /**
     * Classroom-mode link. The visible text is the title.
     */
    public static function classroomUrl($title, $url) {
        self::classroomLink($title, $url);
    }

    /**
     * Classroom-mode link. The visible text is the title.
     *
     * @param mixed $icon_key
     */
    public static function classroomLink($title, $url, $icon_key = null) {
        self::echoClassroomTitle($title, $url, $icon_key, true);
    }

    /**
     * HTML for the result signature (optional separator + monospace code).
     */
    public static function resultLinkSignatureMarkup($resource_link_id, $link_id, $with_separator = true) {
        $rl_sig = LessonsService::resultLinkSignature($resource_link_id, $link_id);
        $sig_lbl = htmlspecialchars(__('Result signature').': '.$rl_sig, ENT_QUOTES, 'UTF-8');
        $sig = '<span class="tsugi-assignments-rl-sig" title="'.$sig_lbl.'" aria-label="'.$sig_lbl.'">'
            . htmlspecialchars($rl_sig)
            . '</span>';
        if ( $with_separator ) {
            return ' <span class="tsugi-assignments-rl-sig-sep" aria-hidden="true">|</span> ' . $sig;
        }
        return $sig;
    }

    /**
     * Grade percent badge for one graded LTI link (0–100%).
     *
     * @param array<string,float> $allgrades
     */
    public static function echoLtiGradePercentBadge($resource_link_id, $allgrades) {
        if ( $resource_link_id === '' || $resource_link_id === null ) {
            return;
        }
        if ( ! isset($allgrades[$resource_link_id]) || ! is_numeric($allgrades[$resource_link_id]) ) {
            return;
        }
        $grade = (float) $allgrades[$resource_link_id];
        $pct = (int) round($grade * 100);
        if ( $grade > 0.8 ) {
            echo('<span class="tsugi-progress-badge tsugi-progress-badge-check" title="'.htmlspecialchars(__('Complete').': 100%', ENT_QUOTES, 'UTF-8').'">100%</span>');
        } elseif ( $pct > 0 ) {
            $tip = __('Score').': '.$pct.'%';
            echo('<span class="tsugi-progress-badge tsugi-progress-badge-percent" title="'.htmlspecialchars($tip, ENT_QUOTES, 'UTF-8').'">'.$pct.'%</span>');
        }
    }

    /**
     * Due date, score percent, and not-started indicators for a graded LTI link.
     *
     * @param object|null $lti_item lessons.json LTI item
     * @param array<string,float> $allgrades
     * @param array<string,array<string,mixed>> $duedates
     */
    public static function echoLtiLinkProgressIndicators($resource_link_id, $lti_item, $allgrades, $duedates) {
        if ( ! LessonsService::ltiLaunchIsGraded($lti_item) ) {
            return;
        }
        if ( $resource_link_id === '' || $resource_link_id === null ) {
            return;
        }

        echo('<span class="tsugi-lti-link-meta">');

        $has_due_badge = false;
        $due_end = null;
        if ( isset($duedates[$resource_link_id]) && is_array($duedates[$resource_link_id]) ) {
            $due_end = U::get($duedates[$resource_link_id], 'end_datetime');
            if ( U::isNotEmpty($due_end) ) {
                $has_due_badge = true;
            }
        }

        if ( $has_due_badge ) {
            self::echoDueDateBadgeForResourceLink($resource_link_id, $allgrades, $duedates, true);
            $mod = LessonsService::assignmentsDueBadgeModifier($resource_link_id, $due_end, $allgrades);
            if ( $mod === 'tsugi-assignments-due-completed' ) {
                echo('</span>');
                return;
            }
        }

        if ( isset($allgrades[$resource_link_id]) && is_numeric($allgrades[$resource_link_id]) ) {
            self::echoLtiGradePercentBadge($resource_link_id, $allgrades);
        } elseif ( ! $has_due_badge ) {
            echo('<span class="tsugi-progress-badge tsugi-progress-badge-not-started" title="'.htmlspecialchars(__('Not started'), ENT_QUOTES, 'UTF-8').'">');
            echo(htmlspecialchars(__('Not started')));
            echo('</span>');
        }

        echo('</span>');
    }

    /**
     * Due badge markup for one resource link (assignments page or module LTI line).
     *
     * @param array<string,array<string,mixed>> $duedates
     * @param array<string,float> $allgrades
     * @param bool $grades_affect_completion When false (ungraded LTI), due badge ignores stored grade for completed styling
     */
    public static function echoDueDateBadgeForResourceLink($resource_link_id, $allgrades, $duedates, $grades_affect_completion = true) {
        if ( $resource_link_id === '' || $resource_link_id === null ) {
            return;
        }
        if ( ! isset($duedates[$resource_link_id]) || ! is_array($duedates[$resource_link_id]) ) {
            return;
        }
        $end = U::get($duedates[$resource_link_id], 'end_datetime');
        if ( ! U::isNotEmpty($end) ) {
            return;
        }
        $t = strtotime($end);
        $dateDisp = $t ? date('M j, Y', $t) : $end;
        $grades_for_mod = $allgrades;
        if ( ! $grades_affect_completion ) {
            unset($grades_for_mod[$resource_link_id]);
        }
        $mod = LessonsService::assignmentsDueBadgeModifier($resource_link_id, $end, $grades_for_mod);
        $stateText = self::assignmentsDueStateVisibleLabel($mod);
        echo('<span class="tsugi-assignments-due tsugi-assignments-due-badge '.$mod.'">');
        if ( $stateText !== '' ) {
            echo('<span class="tsugi-assignments-due-state">'.htmlspecialchars($stateText).'</span> ');
        }
        echo('<span class="tsugi-assignments-due-detail"><span class="tsugi-assignments-due-lbl">'.__('Due').'</span> ');
        echo(htmlspecialchars($dateDisp).'</span>');
        echo('</span>');
    }

    /**
     * Due day stored on the lesson item, when the link does not have one yet.
     *
     * @param object $item
     * @param mixed $resource_link_id
     * @param array<string,array<string,mixed>> $duedates
     */
    private static function echoItemDue($item, $resource_link_id, $duedates) {
        $key = trim((string) $resource_link_id);
        if ( $key !== '' && isset($duedates[$key]) && is_array($duedates[$key]) && U::isNotEmpty(U::get($duedates[$key], 'end_datetime')) ) {
            return;
        }
        $due = (is_object($item) && isset($item->due)) ? trim((string) $item->due) : '';
        if ( ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $due) ) {
            return;
        }
        $t = strtotime($due.' 12:00:00');
        $dateDisp = $t ? date('M j, Y', $t) : $due;
        echo('<span class="tsugi-assignments-due tsugi-assignments-due-badge tsugi-assignments-due-neutral">');
        echo('<span class="tsugi-assignments-due-detail"><span class="tsugi-assignments-due-lbl">'.__('Due').'</span> ');
        echo(htmlspecialchars($dateDisp).'</span></span>');
    }

    /**
     * Short visible label for due badge state (must not rely on color alone for accessibility).
     */
    public static function assignmentsDueStateVisibleLabel($mod) {
        switch ( $mod ) {
            case 'tsugi-assignments-due-completed':
                return __('Completed');
            case 'tsugi-assignments-due-past':
                return __('Late');
            case 'tsugi-assignments-due-recorded':
                return '';
            case 'tsugi-assignments-due-soon':
                return __('Up next');
            case 'tsugi-assignments-due-future':
                return __('Upcoming');
            default:
                return __('Due date');
        }
    }

    /**
     * CSS modifier for due-date badge on assignments list (completed / past / soon / future).
     */

    /**
     * Get icon class for an item type
     */
    private static function getItemTypeIcon($type, $url_for_icon = null) {
        $pdf_types = array('slide', 'slides', 'reference', 'assignment', 'solution',
            'web_link', 'file', 'html_page', 'pdf');
        if ( $url_for_icon !== null && LessonsService::urlLooksLikePdf($url_for_icon)
            && in_array($type, $pdf_types, true) ) {
            return 'fa-file-pdf-o';
        }
        $icons = array(
            'video' => 'fa-play-circle',
            'reference' => 'fa-external-link',
            'discussion' => 'fa-comments',
            'lti' => 'fa-puzzle-piece',
            'quiz' => 'fa-puzzle-piece',
            'quiz1' => 'fa-check-square-o',
            'autograder' => 'fa-puzzle-piece',
            'peer_grade' => 'fa-puzzle-piece',
            'assignment' => 'fa-file-text',
            'slide' => 'fa-file-powerpoint-o',
            'slides' => 'fa-file-powerpoint-o',
            'solution' => 'fa-unlock',
            'text' => 'fa-file-text-o',
            'header' => 'fa-header',
            'heading' => 'fa-header',
            'web_link' => 'fa-external-link',
            'html_page' => 'fa-file-text-o',
            'file' => 'fa-file-o',
            'pdf' => 'fa-file-pdf-o'
        );
        return isset($icons[$type]) ? $icons[$type] : 'fa-circle';
    }

    /**
     * Get background color for an item type icon
     */
    private static function getItemTypeColor($type, $url_for_icon = null) {
        $pdf_types = array('slide', 'slides', 'reference', 'assignment', 'solution',
            'web_link', 'file', 'html_page', 'pdf');
        if ( $url_for_icon !== null && LessonsService::urlLooksLikePdf($url_for_icon)
            && in_array($type, $pdf_types, true) ) {
            return '#b30b00';
        }
        $colors = array(
            'video' => '#dc3545',
            'reference' => '#17a2b8',
            'discussion' => '#ffc107',
            'lti' => '#28a745',
            'quiz' => '#28a745',
            'quiz1' => '#20c997',
            'autograder' => '#28a745',
            'peer_grade' => '#28a745',
            'assignment' => '#fd7e14',
            'slide' => '#6f42c1',
            'slides' => '#6f42c1',
            'solution' => '#6c757d',
            'text' => '#6c757d',
            'header' => 'transparent',
            'heading' => 'transparent',
            'web_link' => '#17a2b8',
            'html_page' => '#fd7e14',
            'file' => '#6c757d',
            'pdf' => '#b30b00'
        );
        return isset($colors[$type]) ? $colors[$type] : '#6c757d';
    }

    /**
     * Render an icon for an item type with styling
     *
     * @param string $type item type key
     * @param string|null $url_for_icon expanded href; used to pick PDF icon for link-like types
     */
    private static function renderItemIcon($type, $url_for_icon = null) {
        $css_type = $type;
        if ( is_string($type) && preg_match('/^fa-[a-z0-9-]+$/', $type) ) {
            $icon = $type;
            $color = '#6c757d';
            $css_type = 'custom';
        } else {
            $icon = self::getItemTypeIcon($type, $url_for_icon);
            $color = self::getItemTypeColor($type, $url_for_icon);
        }
        $iconColor = ($type === 'discussion') ? '#333' : 'white';
        $pdf_types = array('slide', 'slides', 'reference', 'assignment', 'solution',
            'web_link', 'file', 'html_page', 'pdf');
        $pdf_class = ($url_for_icon !== null && LessonsService::urlLooksLikePdf($url_for_icon)
            && in_array($type, $pdf_types, true))
            ? ' tsugi-lessons-pdf-icon' : '';
        $css_type = preg_replace('/[^a-z0-9_-]/i', '', $css_type);
        $icon_attr = htmlspecialchars($icon, ENT_QUOTES, 'UTF-8');
        echo('<span class="tsugi-item-type-icon tsugi-item-type-'.$css_type.$pdf_class.'" style="display: inline-flex; align-items: center; justify-content: center; width: 24px; height: 24px; border-radius: 3px; font-size: 14px; background-color: '.$color.'; margin-right: 8px; vertical-align: middle;">');
        echo('<i class="fa '.$icon_attr.'" aria-hidden="true" style="color: '.$iconColor.';"></i>');
        echo('</span>');
    }

    /**
     * Render a single item from the items array
     */
    public static function renderItem($lessons, $item, $module, $gclass=false) {
        global $CFG, $OUTPUT;
        
        if ( is_array($item) ) {
            $item = (object) $item;
        }
        if ( ! isset($item->type) ) {
            return; // Skip items without a type
        }
        $item = LessonsNormalize::normalizeItemObject($item);
        $type = $item->type;
        $kind = LessonsNormalize::presentationKind($item);
        
        switch($type) {
            case 'heading':
            case 'header':
                self::renderItemHeader($item);
                break;
            case 'text':
                self::renderItemText($item);
                break;
            case 'web_link':
            case 'file':
            case 'html_page':
                self::renderCanonicalResource($item, $module, $kind, $gclass);
                break;
            case 'lti':
                if ( $kind === 'discussion' ) {
                    self::renderItemDiscussion($lessons, $item, $module, $gclass);
                } else {
                    self::renderItemLti($lessons, $item, $module, $gclass);
                }
                break;
            case 'video':
                self::renderItemVideo($item, $gclass);
                break;
            case 'slide':
                self::renderItemSlide($item, $gclass);
                break;
            case 'reference':
                self::renderItemReference($item, $gclass);
                break;
            case 'discussion':
                self::renderItemDiscussion($lessons, $item, $module, $gclass);
                break;
            case 'quiz':
                self::renderItemQuiz1($lessons, $item, $module, $gclass);
                break;
            // Legacy plural types - convert to singular and re-render (backward compatibility)
            case 'videos':
            case 'references':
            case 'discussions':
            case 'ltis':
            case 'slides':
                // Convert plural to singular and render items
                $singular_type = rtrim($type, 's'); // Remove trailing 's'
                if (isset($item->items) && is_array($item->items)) {
                    foreach($item->items as $subitem) {
                        $subitem_obj = is_array($subitem) ? (object)$subitem : $subitem;
                        if (!isset($subitem_obj->type)) $subitem_obj->type = $singular_type;
                        self::renderItem($lessons, $subitem_obj, $module, $gclass);
                    }
                } else if ($type == 'slides' && (isset($item->href) || isset($item->url))) {
                    // Handle single slide object (legacy format)
                    $item->type = 'slide';
                    self::renderItem($lessons, $item, $module, $gclass);
                }
                break;
            case 'assignment':
                self::renderItemAssignment($item, $gclass);
                break;
            case 'solution':
                self::renderItemSolution($item, $gclass);
                break;
            case 'chapters':
                self::renderItemChapters($item);
                break;
            case 'carousel':
                self::renderItemCarousel($lessons, $item, $gclass);
                break;
            default:
                // Unknown type, skip
                break;
        }
    }

    /**
     * Dispatch a normalized web_link / html_page / file to the matching presentation.
     */
    private static function renderCanonicalResource($item, $module, $kind, $gclass=false) {
        if ( $kind === 'video' ) {
            self::renderItemVideo($item, $gclass);
            return;
        }
        if ( $kind === 'slide' ) {
            self::renderItemSlide($item, $gclass);
            return;
        }
        if ( $kind === 'reference' ) {
            self::renderItemReference($item, $gclass);
            return;
        }
        if ( $kind === 'assignment' ) {
            self::renderItemAssignment($item, $gclass);
            return;
        }
        if ( $kind === 'solution' ) {
            self::renderItemSolution($item, $gclass);
            return;
        }
        self::renderItemGenericLink($item, $kind, $gclass);
    }

    /**
     * Allow local paths and http(s) only. Encode for an href attribute.
     */
    private static function safeWebHref($href) {
        if ( ! is_string($href) ) {
            return '';
        }
        $href = trim($href);
        if ( $href === '' || str_starts_with($href, '//') ) {
            return '';
        }
        if ( preg_match('/^([a-z][a-z0-9+.-]*):/i', $href, $m) ) {
            $scheme = strtolower($m[1]);
            if ( $scheme !== 'http' && $scheme !== 'https' ) {
                return '';
            }
        }
        return htmlspecialchars($href, ENT_QUOTES, 'UTF-8');
    }

    /**
     * Generic fallback for foundational file / web_link / html_page items.
     */
    private static function renderItemGenericLink($item, $kind, $gclass=false) {
        $title = isset($item->title) ? $item->title : (isset($item->text) ? $item->text : (isset($item->filename) ? $item->filename : ''));
        $href = isset($item->href) ? $item->href : (isset($item->url) ? $item->url : '');
        $href = LessonsService::expandLink($href);
        $css = $kind !== '' ? $kind : 'web_link';
        $icon_key = LessonsNormalize::iconKey($item);

        echo('<li typeof="oer:SupportingMaterial" class="tsugi-lessons-module-'.$css.'">');
        echo('<span style="display:inline-flex;align-items:center;gap:6px;">');
        self::renderWebLinkOpenControl($item, $href, $title, $icon_key);
        if ( $gclass ) {
            self::echoClassroomShare($title, $href);
        }
        echo('</span>');
        echo("</li>\n");
    }

    /**
     * How a web link should open. Legacy items with no target stay new-tab.
     * Course pages carry the site navigation, so an html_page with no target
     * stays in this window. An uploaded course file always opens in a new tab.
     *
     * @param mixed $item
     * @return 'self'|'blank'|'modal'|'iframe'
     */
    public static function webLinkOpenMode($item) {
        $target = '';
        $type = '';
        $href = '';
        if ( is_object($item) ) {
            if ( isset($item->target) && is_string($item->target) ) {
                $target = $item->target;
            }
            if ( isset($item->type) && is_string($item->type) ) {
                $type = $item->type;
            }
            if ( isset($item->href) && is_string($item->href) ) {
                $href = $item->href;
            } else if ( isset($item->url) && is_string($item->url) ) {
                $href = $item->url;
            }
        } else if ( is_array($item) ) {
            if ( isset($item['target']) && is_string($item['target']) ) {
                $target = $item['target'];
            }
            if ( isset($item['type']) && is_string($item['type']) ) {
                $type = $item['type'];
            }
            if ( isset($item['href']) && is_string($item['href']) ) {
                $href = $item['href'];
            } else if ( isset($item['url']) && is_string($item['url']) ) {
                $href = $item['url'];
            }
        }
        if ( FileRepository::isUploadedFileHref($href) ) {
            return 'blank';
        }
        $t = strtolower($target);
        // Stored values are the cartridge names: _blank, modal, _self, embed.
        // window, iframe, and frame are the LTI names and render the same way.
        if ( $t === 'window' || $t === 'blank' || $t === '_blank' ) {
            return 'blank';
        }
        if ( $t === 'embed' || $t === 'inline' ) {
            return 'iframe';
        }
        if ( $t === 'frame' || $t === '_self' || $t === 'self' ) {
            return 'self';
        }
        if ( $t === 'modal' || $t === 'iframe' ) {
            return 'modal';
        }
        if ( $t === '' && $type === 'html_page' ) {
            return 'self';
        }
        if ( $t === '' ) {
            return 'blank';
        }
        return 'modal';
    }

    /**
     * Anchor target for a web link. Legacy items with no target stay new-tab.
     *
     * @param mixed $item
     * @return string
     */
    public static function webLinkTargetAttrs($item) {
        $mode = self::webLinkOpenMode($item);
        if ( $mode === 'self' || $mode === 'modal' || $mode === 'iframe' ) {
            return '';
        }
        return ' target="_blank" rel="noopener noreferrer"';
    }

    /**
     * Render a web link as same-page, new-tab, modal, or embedded inline.
     *
     * @param string $href Expanded URL (not yet HTML-encoded)
     */
    private static function renderWebLinkOpenControl($item, $href, $title, $icon_key, $css_class='tsugi-lessons-link') {
        if ( ReqScope::isAnonymousLessonView() && FileRepository::isUploadedFileHref($href) ) {
            echo('<span style="display: inline-flex; align-items: center;">');
            if ( $icon_key !== null && $icon_key !== false ) {
                self::renderItemIcon($icon_key);
            }
            echo(htmlentities($title).' ('.__('Login Required').')');
            echo('</span>');
            return;
        }
        $safe_href = self::safeWebHref($href);
        $mode = self::webLinkOpenMode($item);
        if ( $mode === 'modal' && $safe_href !== '' ) {
            self::renderWebLinkModal($item, $safe_href, $title, $icon_key, $css_class);
            return;
        }
        if ( $mode === 'iframe' && $safe_href !== '' ) {
            self::renderInlineEmbed($safe_href, $title, $icon_key);
            return;
        }
        echo('<a href="'.$safe_href.'"'.self::webLinkTargetAttrs($item).' class="'.$css_class.'" typeof="oer:SupportingMaterial" style="display: inline-flex; align-items: center;">');
        if ( $icon_key !== null && $icon_key !== false ) {
            self::renderItemIcon($icon_key, $href);
        }
        echo(htmlentities($title).'</a>');
    }

    /**
     * In-page iframe overlay for target=modal web links.
     *
     * The visible control is the real URL, so an agent can follow it without
     * opening the overlay. A click still opens the modal. Web links are
     * oer:MediaObject. A tool launch uses the same control and is not.
     *
     * @param string $safe_href Already HTML-encoded href
     * @param bool $as_video
     */
    private static function renderWebLinkModal($item, $safe_href, $title, $icon_key, $css_class, $as_video=true) {
        static $n = 0;
        $n++;
        $id = 'tsugi-link-modal-'.md5($n.'|'.$safe_href);
        $title_esc = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $open_lbl = htmlspecialchars(__('Open in a new window'), ENT_QUOTES, 'UTF-8');
        $typeof = $as_video ? ' typeof="oer:MediaObject"' : '';
?>
<div id="<?= $id ?>" class="w3schools-overlay tsugi-link-modal" role="dialog" aria-modal="true" aria-label="<?= $title_esc ?>">
  <div class="w3schools-overlay-content tsugi-link-modal-content">
    <div class="tsugi-link-modal-titlebar">
      <span class="tsugi-link-modal-title"><?= htmlentities($title) ?></span>
      <a class="tsugi-link-modal-open-new" href="<?= $safe_href ?>" target="_blank" rel="noopener noreferrer"><?= $open_lbl ?></a>
      <button type="button" class="tsugi-overlay-close tsugi-link-modal-close" aria-label="Close" onclick="tsugiCloseLinkModal('<?= $id ?>');">×</button>
    </div>
    <iframe class="tsugi-link-modal-frame lti_frameClose" title="<?= $title_esc ?>" data-src="<?= $safe_href ?>" src="about:blank" allow="fullscreen *" allowfullscreen></iframe>
  </div>
</div>
<a href="<?= $safe_href ?>"<?= $typeof ?> class="<?= htmlspecialchars($css_class, ENT_QUOTES, 'UTF-8') ?> tsugi-video-play-btn" target="_blank" rel="noopener noreferrer" style="display: inline-flex; align-items: center;" onclick="tsugiOpenLinkModal('<?= $id ?>'); return false;">
<?php
        if ( $icon_key !== null && $icon_key !== false ) {
            self::renderItemIcon($icon_key, $safe_href);
        }
        echo(htmlentities($title));
        echo("</a>");
    }

    /**
     * A heading sits outside the content list. Outline wraps it in an expando.
     *
     * @param object $item
     */
    protected static function openHeadingSection($item) {
        static::echoItemHeading($item);
    }

    protected static function closeHeadingSection() {
    }

    /**
     * @param object|array<string,mixed> $item
     */
    protected static function echoItemHeading($item) {
        if ( is_array($item) ) {
            $item = (object) $item;
        }
        $item = LessonsNormalize::normalizeItemObject($item);
        self::renderItemHeader($item);
    }

    /**
     * Render a header item
     */
    private static function renderItemHeader($item) {
        $text = isset($item->title) ? $item->title : (isset($item->text) ? $item->text : '');
        $class = isset($item->class) ? ' class="'.$item->class.'"' : '';
        echo("<h2{$class}>".htmlentities($text)."</h2>\n");
    }

    /**
     * Render a text item
     */
    private static function renderItemText($item) {
        $text = isset($item->text) ? $item->text : (isset($item->content) ? $item->content : '');
        $tag = isset($item->tag) ? $item->tag : 'p';
        $class = isset($item->class) ? ' class="'.$item->class.'"' : '';
        echo("<{$tag}{$class}>".$text."</{$tag}>\n");
    }

    /**
     * Emit the tsugi-kaltura-video web component (trigger + modal).
     */
    public static function renderKalturaOverlay($title, $embed_url, $with_icon=true, $tab_url=null) {
        if ( !is_string($tab_url) || $tab_url === '' ) {
            $tab_url = $embed_url;
        }
        $safe_title = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $safe_embed = htmlspecialchars($embed_url, ENT_QUOTES, 'UTF-8');
        $safe_tab = htmlspecialchars($tab_url, ENT_QUOTES, 'UTF-8');
        $open_lbl = htmlspecialchars(__('Open in a new window'), ENT_QUOTES, 'UTF-8');
        $show_icon = $with_icon ? ' show-icon' : '';
?>
<tsugi-kaltura-video
    typeof="oer:MediaObject"
    title="<?= $safe_title ?>"
    embed-url="<?= $safe_embed ?>"
    tab-url="<?= $safe_tab ?>"
    open-label="<?= $open_lbl ?>"<?= $show_icon ?>
></tsugi-kaltura-video>
<?php
    }

    /**
     * Render a single video item
     */
    private static function renderItemVideo($item, $gclass=false) {
        global $CFG, $OUTPUT;
        
        $media_folder = $CFG->getExtension('media_folder', null);
        $media_base = $CFG->getExtension('media_base', null);
        $media_file = isset($item->media) ? $item->media : null;
        $kaltura_url = LessonsService::kalturaEmbedUrl($item);
        $plain = LessonsService::plainVideoUrl($item);
        $plain = is_string($plain) && $plain !== '' ? LessonsService::expandLink($plain) : '';
        $safe_plain = $plain !== '' ? self::safeWebHref($plain) : '';
        
        echo('<li typeof="oer:SupportingMaterial" class="tsugi-lessons-module-video">');

        if ( $safe_plain !== '' ) {
            $videoTitle = isset($item->title) ? $item->title : '';
            if ( $gclass ) {
                self::classroomLink($videoTitle, $plain, LessonsNormalize::iconKey($item));
            } else {
                self::renderPlainVideoOpen($item, $safe_plain, $videoTitle);
            }
            echo("</li>\n");
            return;
        }

        if ( $gclass ) {
            $shareUrl = '';
            if ( $kaltura_url ) {
                $shareUrl = LessonsService::kalturaTabUrl($item);
            } else if ( is_string($media_file) && is_string($media_base) && is_string($media_folder) &&
                file_exists($media_folder . '/' . $media_file) ) {
                $shareUrl = $media_base . '/' . $media_file;
            } else if ( isset($item->youtube) && is_string($item->youtube) && $item->youtube !== '' ) {
                $shareUrl = U::youtubeWatchUrl($item->youtube);
            }
            $videoTitle = isset($item->title) ? $item->title : '';
            if ( $shareUrl !== '' ) {
                self::classroomLink($videoTitle, $shareUrl, LessonsNormalize::iconKey($item));
            } else {
                echo(htmlentities($videoTitle));
            }
            echo("</li>\n");
            return;
        }

        if ( $kaltura_url ) {
            self::renderKalturaOverlay(
                $item->title,
                $kaltura_url,
                true,
                LessonsService::kalturaTabUrl($item)
            );
        } else if ( is_string($media_file) && is_string($media_base) && is_string($media_folder) &&
            file_exists($media_folder . '/' . $media_file) ) {
            $media_path = $media_base . '/' . $media_file;
            echo('<a href="'.htmlspecialchars($media_path).'" target="_blank" rel="noopener noreferrer" typeof="oer:MediaObject" style="display: inline-flex; align-items: center;">');
            self::renderItemIcon(LessonsNormalize::iconKey($item));
            echo(htmlentities($item->title).'</a>');
        } else {
            $youtube = isset($item->youtube) ? $item->youtube : '';
            if ( $youtube ) {
                $yurl = U::youtubeWatchUrl($youtube);
                if ( !empty($CFG->youtube_use_labnol) ) {
                static $lecno = 0;
                $lecno = $lecno + 1;
                $navid = md5($lecno.$yurl);
?>
<div id="<?= $navid ?>" class="w3schools-overlay" role="dialog" aria-modal="true" aria-label="Video: <?= htmlspecialchars($item->title, ENT_QUOTES, 'UTF-8') ?>">
  <div class="w3schools-overlay-content" style="background-color: black;">
  <button type="button" class="tsugi-overlay-close" aria-label="Close" onclick="document.getElementById('<?= $navid ?>').style.display='none'; if(typeof labnolStopPlayers==='function') labnolStopPlayers();">×</button>
  <div class="youtube-player" data-id="<?= $youtube ?>"></div>
  </div>
</div>
<a href="<?= htmlspecialchars($yurl, ENT_QUOTES, 'UTF-8') ?>" typeof="oer:MediaObject" class="tsugi-video-play-btn" target="_blank" rel="noopener noreferrer" onclick="document.getElementById('<?= $navid ?>').style.display = 'block'; return false;"><?php self::renderItemIcon(LessonsNormalize::iconKey($item)); ?><?= htmlentities($item->title) ?></a>
<?php
                } else {
                echo('<a href="'.htmlspecialchars($yurl).'" target="_blank" rel="noopener noreferrer" typeof="oer:MediaObject" style="display: inline-flex; align-items: center;">');
                self::renderItemIcon(LessonsNormalize::iconKey($item));
                echo(htmlentities($item->title).'</a>');
                }
            } else {
                echo(htmlentities($item->title));
            }
        }
        echo("</li>\n");
    }

    /**
     * A file-based video with an author URL (href or url that is not the
     * YouTube watch address copied from a youtube id). Uses the same Open
     * choice as a manifest video: modal, new page, embed, or same page.
     * No target stays a new page.
     *
     * @param object $video
     * @param bool $gclass
     * @return bool true when this video was rendered
     */
    private static function renderLegacyAuthorVideo($video, $gclass) {
        $plain = LessonsService::plainVideoUrl($video);
        if ( ! is_string($plain) || $plain === '' ) {
            return false;
        }
        $plain = LessonsService::expandLink($plain);
        $safe = self::safeWebHref($plain);
        if ( $safe === '' ) {
            return false;
        }
        $title = isset($video->title) && is_string($video->title) ? $video->title : '';
        if ( $gclass ) {
            self::classroomLink($title, $plain);
            return true;
        }
        self::renderPlainVideoOpen($video, $safe, $title, false);
        return true;
    }

    /**
     * A plain video URL uses the same Open choice as other web links.
     * No target stays a new page, which is how these links already opened.
     *
     * @param object $item
     * @param string $safe_href Already HTML-encoded URL
     * @param string $title
     * @param bool $with_icon Legacy video lists have no per-item icon
     */
    private static function renderPlainVideoOpen($item, $safe_href, $title, $with_icon=true) {
        $icon = $with_icon ? LessonsNormalize::iconKey($item) : false;
        $mode = self::webLinkOpenMode($item);
        if ( $mode === 'modal' ) {
            self::renderWebLinkModal($item, $safe_href, $title, $icon, 'tsugi-lessons-link', true);
            return;
        }
        if ( $mode === 'iframe' ) {
            self::renderInlineEmbed($safe_href, $title, $icon);
            return;
        }
        echo('<a href="'.$safe_href.'"'.self::webLinkTargetAttrs($item).' class="tsugi-lessons-link" typeof="oer:MediaObject" style="display: inline-flex; align-items: center;">');
        if ( $icon !== null && $icon !== false ) {
            self::renderItemIcon($icon);
        }
        echo(htmlentities($title).'</a>');
    }

    /**
     * Render slides item (can be single slide or array)
     */
    private static function renderItemSlides($item, $gclass=false) {
        if (isset($item->href) || isset($item->url)) {
            // Single slide
            self::renderItemSlide($item, $gclass);
        } else if (isset($item->items) && is_array($item->items)) {
            // Multiple slides
            $singular = 'slide';
            $plural = 'slides';
            echo('<li typeof="oer:SupportingMaterial" class="tsugi-lessons-module-'.$plural.'">');
            echo("<p>");
            $slidestitle = isset($item->title) ? $item->title : __('Slides');
            echo(htmlentities($slidestitle));
            echo("</p>");
            echo('<ul class="tsugi-lessons-module-'.$plural.'-ul">'."\n");
            foreach($item->items as $slide) {
                $slide_obj = is_array($slide) ? (object)$slide : $slide;
                $slide_obj->type = 'slide';
                self::renderItemSlide($slide_obj, $gclass);
            }
            echo("</ul></li>\n");
        }
    }

    /**
     * Render a single slide item
     */
    private static function renderItemSlide($item, $gclass=false) {
        $slide_title = isset($item->title) ? $item->title : (isset($item->text) ? $item->text : basename(isset($item->href) ? $item->href : (isset($item->url) ? $item->url : '')));
        $slide_href = isset($item->href) ? $item->href : (isset($item->url) ? $item->url : '');
        // Process {apphome} and other macros in the URL
        $slide_href = LessonsService::expandLink($slide_href);
        
        echo('<li typeof="oer:SupportingMaterial" class="tsugi-lessons-module-slide">');
        echo('<span class="tsugi-lessons-module-slide-link" style="display:inline-flex;align-items:center;gap:6px;">');
        self::renderWebLinkOpenControl($item, $slide_href, $slide_title, LessonsNormalize::iconKey($item));
        if ( $gclass ) {
            self::echoClassroomShare($slide_title, $slide_href);
        }
        echo("\n</span>\n");
        echo('</li>'."\n");
    }

    /**
     * Render a reference item
     */
    private static function renderItemReference($item, $gclass=false) {
        $title = isset($item->title) ? $item->title : '';
        $href = isset($item->href) ? $item->href : (isset($item->url) ? $item->url : '');
        // Process {apphome} and other macros in the URL
        $href = LessonsService::expandLink($href);
        
        echo('<li typeof="oer:SupportingMaterial" class="tsugi-lessons-module-reference">');
        echo('<span class="tsugi-lessons-module-reference-link" style="display:inline-flex;align-items:center;gap:6px;">');
        self::renderWebLinkOpenControl($item, $href, $title, LessonsNormalize::iconKey($item));
        if ( $gclass ) {
            self::echoClassroomShare($title, $href);
        }
        echo("\n</span>\n");
        echo('</li>'."\n");
    }

    /**
     * True when lessons discussion links should LTI-launch tool/tdiscus.
     * Unset means the discussions controller. Dev turns this on to exercise both paths.
     */
    private static function discussionUsesLtiLaunch() {
        global $CFG;
        return (bool) $CFG->getExtension('discussion_lti_launch', false);
    }

    /**
     * Discussion in this course, under /courses/{id} when the lessons page is.
     *
     * @param mixed $resource_link_id
     * @return string
     */
    private static function discussionControllerPath($resource_link_id) {
        if ( ! is_string($resource_link_id) || $resource_link_id === '' ) {
            return '';
        }
        $home = Tool::determineToolHome(Discussions::ROUTE);
        if ( ! is_string($home) || $home === '' ) {
            return '';
        }
        return U::addSession($home.'/'.rawurlencode($resource_link_id));
    }

    /**
     * Href for a lessons discussion: controller URL, or the lessons LTI launch when the extension is on.
     *
     * @param \Tsugi\Services\Lessons\LessonsService $lessons
     * @param mixed $resource_link_id
     * @return string
     */
    private static function discussionHref($lessons, $resource_link_id) {
        if ( ! is_string($resource_link_id) || $resource_link_id === '' ) {
            return '';
        }
        if ( self::discussionUsesLtiLaunch() ) {
            return $lessons->lessonsLaunchPath($resource_link_id);
        }
        return self::discussionControllerPath($resource_link_id);
    }

    /**
     * A full launch session for this course. Anonymous lesson readers never have one.
     *
     * @return bool
     */
    private static function launchSessionReady() {
        if ( ReqScope::isAnonymousLessonView() ) {
            return false;
        }
        return (bool) (U::get($_SESSION,'secret') && U::get($_SESSION,'context_key')
            && U::get($_SESSION,'user_key') && U::get($_SESSION,'displayname') && U::get($_SESSION,'email'));
    }

    /** @var string Absolute outline URL, no trailing slash. Empty on the course pages. */
    private static $moduleLinkBase = '';

    /**
     * MCP sets this so a quiz or an LTI row links to its module instead of launching.
     *
     * @param string $base `$CFG->wwwroot/courses/{id}/outline`, or empty to clear
     */
    public static function setModuleLinkBase($base) {
        self::$moduleLinkBase = is_string($base) ? rtrim($base, '/') : '';
    }

    /**
     * Absolute outline URL for one module. Empty unless a base was set and the anchor is a path segment.
     *
     * @param object|null $module
     */
    protected static function moduleDeepLink($module) {
        if ( self::$moduleLinkBase === '' || ! is_object($module) ) {
            return '';
        }
        $anchor = isset($module->anchor) ? trim((string) $module->anchor) : '';
        if ( $anchor === '' || strlen($anchor) > 200 || strpbrk($anchor, "/\\?#") !== false || str_contains($anchor, '..') ) {
            return '';
        }
        return self::$moduleLinkBase.'/'.rawurlencode($anchor);
    }

    /**
     * One row whose href is the module, not a tool launch.
     *
     * @param object $module
     * @param object $item
     * @param \Tsugi\Services\Lessons\LessonsService $lessons
     * @return bool
     */
    private static function echoModuleStandIn($class, $title, $module, $resourceLinkId, $item, $lessons) {
        $href = self::moduleDeepLink($module);
        if ( $href === '' ) {
            return false;
        }
        echo('<li typeof="oer:Assessment" class="'.$class.'">');
        echo('<a href="'.htmlspecialchars($href, ENT_QUOTES, 'UTF-8').'" style="display: inline-flex; align-items: center;">');
        self::renderItemIcon(LessonsNormalize::iconKey($item));
        echo(htmlentities((string) $title).'</a>');
        self::echoLtiLinkProgressIndicators(
            $resourceLinkId,
            $item,
            $lessons->moduleProgressGrades(),
            $lessons->moduleProgressDueDates()
        );
        self::echoItemDue($item, $resourceLinkId, $lessons->moduleProgressDueDates());
        echo("</li>\n");
        return true;
    }

    /**
     * Show the title with Login Required instead of a launch link.
     *
     * A partial session (secret set, course keys missing) still hides the
     * item, matching the older lessons page.
     *
     * @return bool
     */
    private static function showLaunchLoginRequired() {
        if ( ReqScope::isAnonymousLessonView() ) {
            return true;
        }
        return ! isset($_SESSION['secret']);
    }

    /**
     * Lesson item that stays closed for an anonymous reader.
     *
     * @param object $item
     * @param string $class
     */
    private static function renderAnonymousClosedItem($item, $class) {
        $title = isset($item->title) && is_string($item->title) && $item->title !== ''
            ? $item->title
            : __('Page');
        echo('<li class="tsugi-lessons-module-'.$class.'">');
        echo('<span style="display: inline-flex; align-items: center;">');
        self::renderItemIcon(LessonsNormalize::iconKey($item));
        echo(htmlentities($title).' ('.__('Login Required').')');
        echo('</span></li>'."\n");
    }

    /**
     * Render a discussion item
     */
    private static function renderItemDiscussion($lessons, $item, $module, $gclass=false) {
        $resource_link_title = isset($item->title) ? $item->title : $module->title;
        $resource_link_id = isset($item->resource_link_id) ? $item->resource_link_id : '';
        
        // Not logged in, or an anonymous reader of this course
        if ( self::showLaunchLoginRequired() ) {
            echo('<li typeof="oer:Discussing" class="tsugi-lessons-module-discussion">');
            self::renderItemIcon(LessonsNormalize::iconKey($item));
            echo(htmlentities($resource_link_title).' ('.__('Login Required').') <br/>'."\n");
            echo("\n</li>\n");
            return;
        }
        
        // Logged in
        if ( self::launchSessionReady() )
        {
            if ( $gclass ) {
                $launch_path = self::discussionHref($lessons, $resource_link_id);
                echo('<li typeof="oer:Discussing" class="tsugi-lessons-module-discussion">');
                echo('<span style="display:inline-flex;align-items:center;gap:6px;">');
                if ( $launch_path !== '' ) {
                    self::echoClassroomTitle($resource_link_title, $launch_path, LessonsNormalize::iconKey($item), false);
                } else {
                    echo('<span style="display:inline-flex;align-items:center;">');
                    self::renderItemIcon(LessonsNormalize::iconKey($item));
                    echo(htmlentities($resource_link_title).'</span>');
                }
                if ( $lessons->resourceLinkPublished($resource_link_id) !== false ) {
                    self::echoClassroomInstall($resource_link_id);
                }
                echo("</span></li>\n");
                return;
            }

            $launch_path = self::discussionHref($lessons, $resource_link_id);
            if ( $launch_path === '' ) {
                echo('<li typeof="oer:Discussing" class="tsugi-lessons-module-discussion">');
                echo('<span style="display: inline-flex; align-items: center;">');
                self::renderItemIcon(LessonsNormalize::iconKey($item));
                echo(htmlentities($resource_link_title));
                echo('</span></li>'."\n");
                return;
            }
            echo('<li typeof="oer:Discussing" class="tsugi-lessons-module-discussion">');
            echo('<a href="'.htmlspecialchars($launch_path).'" style="display: inline-flex; align-items: center;">');
            self::renderItemIcon(LessonsNormalize::iconKey($item));
            echo(htmlentities($resource_link_title).'</a></li>'."\n");
        }
    }

    /**
     * A manifest-course LTI item with no deployment.
     *
     * A leftover registration_id does not provision the item. File-backed
     * lessons.json still launches with the session key.
     *
     * @param object $item
     * @return bool
     */
    private static function ltiItemIsUnregistered($item) {
        return self::lessonDeploymentId($item) < 1 && Manifest::resolvedId() > 0;
    }

    /**
     * @param object $item
     * @return int tool_deployment_id, or 0 when the item is not provisioned
     */
    private static function lessonDeploymentId($item) {
        return isset($item->tool_deployment_id) ? (int) $item->tool_deployment_id : 0;
    }

    /**
     * The lesson item points at a deployment that can take a resource link.
     *
     * @param int $toolDeploymentId
     * @return bool
     */
    private static function courseToolHasResourceLink($toolDeploymentId) {
        $contextId = ReqScope::currentContextId();
        if ( ! $contextId || $toolDeploymentId < 1 ) {
            return false;
        }
        try {
            return Lti11TestLaunch::hasResourceLink($contextId, $toolDeploymentId);
        } catch ( \Exception $ex ) {
            return false;
        }
    }

    /**
     * Title plus an iframe, so the lesson navigation stays on the page.
     *
     * @param string $safe_src Already HTML-encoded URL
     * @param string $title
     * @param mixed $icon_key
     * @param string $frame_id When set, tsugiscripts.js can resize this iframe from lti.frameResize
     */
    private static function renderInlineEmbed($safe_src, $title, $icon_key, $frame_id = '') {
        echo('<span style="display: inline-flex; align-items: center;">');
        if ( $icon_key !== null && $icon_key !== false ) {
            self::renderItemIcon($icon_key);
        }
        echo(htmlentities($title).'</span>');
        $title_esc = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
        $class = 'tsugi-inline-embed';
        $id_attr = '';
        if ( $frame_id !== '' ) {
            $class .= ' lti_frameResize';
            $id_attr = ' id="'.htmlspecialchars($frame_id, ENT_QUOTES, 'UTF-8').'"';
        }
        echo('<iframe class="'.$class.'"'.$id_attr.' src="'.$safe_src.'" title="'.$title_esc.'"></iframe>');
    }

    /**
     * How a registered lesson tool opens. No target stays embedded inline.
     *
     * @param object $item
     * @return 'self'|'blank'|'modal'|'iframe'
     */
    private static function ltiOpenMode($item) {
        $target = isset($item->target) ? strtolower(trim((string) $item->target)) : '';
        if ( $target === '_blank' || $target === 'blank' || $target === 'window' ) {
            return 'blank';
        }
        if ( $target === 'embed' || $target === 'inline' ) {
            return 'iframe';
        }
        if ( $target === '_self' || $target === 'self' || $target === 'frame' ) {
            return 'self';
        }
        if ( $target === 'modal' || $target === 'iframe' ) {
            return 'modal';
        }
        if ( $target === '' ) {
            return 'iframe';
        }
        return 'modal';
    }

    /**
     * Registered tool: same page, new page, modal, or an iframe under the lesson nav.
     *
     * @param object $item
     * @param string $launch_path
     * @param string $title
     */
    private static function renderRegisteredLtiOpen($item, $launch_path, $title) {
        $mode = self::ltiOpenMode($item);
        $icon_key = LessonsNormalize::iconKey($item);
        if ( $mode === 'modal' ) {
            $safe = self::safeWebHref($launch_path);
            if ( $safe !== '' ) {
                self::renderWebLinkModal($item, $safe, $title, $icon_key, 'tsugi-lessons-link', false);
                return;
            }
        }
        if ( $mode === 'iframe' ) {
            $src = htmlspecialchars($launch_path, ENT_QUOTES, 'UTF-8');
            $frame_id = Lti11TestLaunch::parentFrameId(isset($item->resource_link_id) ? $item->resource_link_id : '');
            self::renderInlineEmbed($src, $title, $icon_key, $frame_id);
            return;
        }
        echo('<a');
        if ( $mode === 'blank' ) {
            echo(' target="_blank" rel="noopener noreferrer" onclick="alert(\'Link will open in a new browser tab...\');" ');
        }
        echo(' href="'.htmlspecialchars($launch_path, ENT_QUOTES, 'UTF-8').'" style="display: inline-flex; align-items: center;">');
        self::renderItemIcon($icon_key);
        echo(htmlentities($title).'</a>');
    }

    /**
     * Students do not see an unpublished link. Instructors do.
     * No link row means an older item, which stays visible.
     *
     * @param LessonsService $lessons
     * @param mixed $resource_link_id
     * @return bool
     */
    private static function viewerMaySeePublishedLink($lessons, $resource_link_id) {
        if ( $lessons->resourceLinkPublished($resource_link_id) !== false ) {
            return true;
        }
        return $lessons->lessonsViewerIsInstructor();
    }

    /**
     * Render a lesson item that points at lti_content.
     *
     * @param LessonsService $lessons
     * @param object $item
     * @param object $module
     * @param int $contentId
     * @param bool $gclass
     * @return void
     */
    private static function renderContentLti($lessons, $item, $module, $contentId, $gclass=false) {
        $row = LtiContentService::find(ReqScope::currentContextId(), (int) $contentId);
        $title = isset($item->title) && is_string($item->title) && $item->title !== ''
            ? $item->title
            : (is_array($row) && isset($row['title']) ? (string) $row['title'] : $module->title);
        $instructor = $lessons->lessonsViewerIsInstructor();
        if ( $row === null ) {
            if ( ! $instructor ) {
                return;
            }
            echo('<li typeof="oer:Assessment" class="'.self::ltiStepClass($lessons, $item).' tsugi-lessons-lti-missing">');
            echo('<span style="display: inline-flex; align-items: center;">');
            self::renderItemIcon(LessonsNormalize::iconKey($item));
            echo(htmlentities($title).' ('.__('Tool not found').')');
            echo('</span></li>'."\n");
            return;
        }
        $visible = LtiContentService::studentVisible(ReqScope::currentContextId(), (int) $contentId);
        if ( $visible !== true && ! $instructor ) {
            return;
        }
        $unpublished_suffix = $visible === true ? '' : ' ('.__('unpublished').')';
        $deploymentId = (int) $row['tool_deployment_id'];
        if ( ! LtiContentService::inCourse(ReqScope::currentContextId(), $deploymentId) ) {
            if ( ! $instructor ) {
                return;
            }
            echo('<li typeof="oer:Assessment" class="'.self::ltiStepClass($lessons, $item).' tsugi-lessons-lti-missing">');
            echo('<span style="display: inline-flex; align-items: center;">');
            self::renderItemIcon(LessonsNormalize::iconKey($item));
            echo(htmlentities($title.$unpublished_suffix).' ('.__('Tool not found').')');
            echo('</span></li>'."\n");
            return;
        }
        $contentStep = clone $item;
        if ( (int) $row['send_grade'] !== 1 && empty($row['link_id']) ) {
            $contentStep->result = false;
        } else if ( property_exists($contentStep, 'result') ) {
            unset($contentStep->result);
        }
        $ltiClass = self::ltiStepClass($lessons, $contentStep);
        $resource_link_id = (string) $row['resource_link_id'];
        if ( self::echoModuleStandIn($ltiClass, $title.$unpublished_suffix, $module, $resource_link_id, $contentStep, $lessons) ) {
            return;
        }
        if ( self::showLaunchLoginRequired() ) {
            echo('<li typeof="oer:Assessment" class="'.$ltiClass.'">');
            echo('<span style="display: inline-flex; align-items: center;">');
            self::renderItemIcon(LessonsNormalize::iconKey($item));
            echo(htmlentities($title).' ('.__('Login Required').')');
            echo('</span></li>'."\n");
            return;
        }
        $launch_path = $lessons->lessonsLaunchPath('content-'.$contentId);
        $shown = $title.$unpublished_suffix;
        $view = clone $item;
        $view->resource_link_id = $resource_link_id;
        $view->tool_deployment_id = $deploymentId;
        if ( (int) $row['send_grade'] !== 1 && empty($row['link_id']) ) {
            $view->result = false;
        }
        $rowTarget = strtolower(trim((string) $row['target']));
        if ( $rowTarget === 'embed' || $rowTarget === 'inline' ) {
            $view->target = 'embed';
        } else if ( $rowTarget === 'iframe' || $rowTarget === 'modal' ) {
            $view->target = 'modal';
        } else if ( $rowTarget === 'frame' || $rowTarget === '_self' || $rowTarget === 'self' ) {
            $view->target = '_self';
        } else {
            $view->target = '_blank';
        }
        $rl_dom_id = LessonsService::domIdForResourceLink($resource_link_id);
        echo('<li typeof="oer:Assessment" class="'.$ltiClass.'" id="'.htmlspecialchars($rl_dom_id, ENT_QUOTES, 'UTF-8').'">');
        if ( $gclass ) {
            echo('<span style="display:inline-flex;align-items:center;gap:6px;">');
            self::echoClassroomTitle($shown, $launch_path, LessonsNormalize::iconKey($item), false);
            if ( $visible === true ) {
                self::echoClassroomInstall($resource_link_id);
            }
            echo('</span>'."\n");
        } else {
            self::renderRegisteredLtiOpen($view, $launch_path, $shown);
            self::echoLtiLinkProgressIndicators($resource_link_id, $view, $lessons->moduleProgressGrades(), $lessons->moduleProgressDueDates());
            self::echoItemDue($item, $resource_link_id, $lessons->moduleProgressDueDates());
        }
        echo('</li>'."\n");
    }

    /**
     * Content and Outline set toolHome to their own path. A quiz opened from
     * there returns to that view.
     *
     * @param object $lessons
     * @return string content, outline, or empty
     */
    private static function quizReturnView($lessons) {
        if ( ! is_object($lessons) || ! isset($lessons->toolHome) || ! is_string($lessons->toolHome) ) {
            return '';
        }
        $home = rtrim($lessons->toolHome, '/');
        if ( $home === '' ) {
            return '';
        }
        if ( substr($home, -strlen(Content::ROUTE)) === Content::ROUTE ) {
            return 'content';
        }
        if ( substr($home, -strlen(Outline::ROUTE)) === Outline::ROUTE ) {
            return 'outline';
        }
        return '';
    }

    /**
     * @param object $lessons
     */
    private static function quizOpenedFromContent($lessons) {
        return self::quizReturnView($lessons) === 'content';
    }

    /**
     * Render an LTI item
     */
    private static function renderItemLti($lessons, $item, $module, $gclass=false) {
        $content_id = isset($item->content_id) ? (int) $item->content_id : 0;
        if ( $content_id > 0 ) {
            self::renderContentLti($lessons, $item, $module, $content_id, $gclass);
            return;
        }
        $resource_link_title = isset($item->title) ? $item->title : $module->title;
        $resource_link_id = isset($item->resource_link_id) ? $item->resource_link_id : '';
        $target = isset($item->target) ? $item->target : false;
        $tool_deployment_id = self::lessonDeploymentId($item);
        if ( ! self::viewerMaySeePublishedLink($lessons, $resource_link_id) ) {
            return;
        }
        $unpublished_suffix = $lessons->resourceLinkPublished($resource_link_id) === false
            ? ' ('.__('unpublished').')'
            : '';
        if ( self::ltiItemIsUnregistered($item) ) {
            echo('<li typeof="oer:Assessment" class="'.self::ltiStepClass($lessons, $item).' tsugi-lessons-lti-unregistered">');
            echo('<span style="display: inline-flex; align-items: center;">');
            self::renderItemIcon(LessonsNormalize::iconKey($item));
            echo(htmlentities($resource_link_title.$unpublished_suffix).' ('.__('not provisioned').')');
            echo('</span></li>'."\n");
            return;
        }
        if ( $tool_deployment_id > 0 && ! self::courseToolHasResourceLink($tool_deployment_id) ) {
            if ( ! $lessons->lessonsViewerIsInstructor() ) {
                return;
            }
            echo('<li typeof="oer:Assessment" class="'.self::ltiStepClass($lessons, $item).' tsugi-lessons-lti-missing">');
            echo('<span style="display: inline-flex; align-items: center;">');
            self::renderItemIcon(LessonsNormalize::iconKey($item));
            echo(htmlentities($resource_link_title.$unpublished_suffix).' ('.__('Tool not found').')');
            echo('</span></li>'."\n");
            return;
        }
        
        $ltiClass = self::ltiStepClass($lessons, $item);
        if ( self::echoModuleStandIn($ltiClass, $resource_link_title.$unpublished_suffix, $module, $resource_link_id, $item, $lessons) ) {
            return;
        }
        // Not logged in, or an anonymous reader of this course
        if ( self::showLaunchLoginRequired() ) {
            echo('<li typeof="oer:Assessment" class="'.$ltiClass.'">');
            echo('<span style="display: inline-flex; align-items: center;">');
            self::renderItemIcon(LessonsNormalize::iconKey($item));
            echo(htmlentities($resource_link_title).' ('.__('Login Required').')');
            echo('</span><br/>'."\n");
            echo("\n</li>\n");
            return;
        }
        
        // Logged in
        if ( self::launchSessionReady() )
        {
            if ( $gclass ) {
                $ltiurl = $lessons->lessonsLaunchPath($resource_link_id);
                echo('<li typeof="oer:Assessment" class="'.$ltiClass.'">');
                echo('<span style="display:inline-flex;align-items:center;gap:6px;">');
                self::echoClassroomTitle($resource_link_title.$unpublished_suffix, $ltiurl, LessonsNormalize::iconKey($item), false);
                if ( $lessons->resourceLinkPublished($resource_link_id) !== false ) {
                    self::echoClassroomInstall($resource_link_id);
                }
                echo("</span></li>\n");
                return;
            }
            
            $launch_path = $lessons->lessonsLaunchPath($resource_link_id);
            $title = (isset($item->title) ? $item->title : "Autograder").$unpublished_suffix;
            
            $rl_dom_id = LessonsService::domIdForResourceLink($resource_link_id);
            echo('<li typeof="oer:Assessment" class="'.$ltiClass.'" id="'.htmlspecialchars($rl_dom_id, ENT_QUOTES, 'UTF-8').'">');
            if ( $tool_deployment_id > 0 ) {
                self::renderRegisteredLtiOpen($item, $launch_path, $title);
            } else {
                echo('<a');
                if ( $target == "_blank" ) echo(' target="_blank" rel="noopener noreferrer" onclick="alert(\'Link will open in a new browser tab...\');" ');
                echo(' href="'.$launch_path.'" style="display: inline-flex; align-items: center;">');
                self::renderItemIcon(LessonsNormalize::iconKey($item));
                echo(htmlentities($title).'</a>');
            }
            self::echoLtiLinkProgressIndicators($resource_link_id, $item, $lessons->moduleProgressGrades(), $lessons->moduleProgressDueDates());
            self::echoItemDue($item, $resource_link_id, $lessons->moduleProgressDueDates());
            echo('</li>'."\n");
        }
    }

    /**
     * Native Quiz1 lesson item. Missing quizzes are hidden from students and
     * shown as unsatisfied references to instructors (Sakai-style).
     * Unpublished quizzes are hidden from students. Instructors get a view link
     * so they can try the quiz before it is published. A published quiz is a
     * take link for students and instructors.
     */
    private static function renderItemQuiz1($lessons, $item, $module, $gclass=false) {
        $title = isset($item->title) && is_string($item->title) && $item->title !== ''
            ? $item->title
            : __('Quiz');
        $quiz_id = LessonsNormalize::quizIdOf($item);
        $exists = $lessons->quiz1ExistsInCourse($quiz_id);
        $instructor = $lessons->lessonsViewerIsInstructor();
        if ( ! $exists ) {
            if ( ! $instructor ) {
                return;
            }
            echo('<li typeof="oer:Assessment" class="tsugi-lessons-module-quiz1 tsugi-lessons-quiz-missing">');
            echo('<span style="display: inline-flex; align-items: center;">');
            self::renderItemIcon(LessonsNormalize::iconKey($item));
            echo(htmlentities($title).' ('.__('Quiz not found').')');
            echo('</span>');
            echo("</li>\n");
            return;
        }

        $published = $lessons->quiz1IsPublished($quiz_id);
        if ( ! $published && ! $instructor ) {
            return;
        }

        $href = self::moduleDeepLink($module);
        $logged_in = ReqScope::isLoggedIn() && ! ReqScope::isAnonymousLessonView();
        $open = $published || $instructor;
        if ( $href === '' && $open && $quiz_id > 0 && $logged_in && class_exists('\\Tsugi\\Controllers\\Quiz1') ) {
            $home = \Tsugi\Controllers\Tool::determineToolHome(\Tsugi\Controllers\Quiz1::ROUTE);
            if ( is_string($home) && $home !== '' ) {
                $link_id = $published ? (int) $lessons->quiz1LinkId($quiz_id) : 0;
                if ( ! ($published && $link_id < 1) ) {
                    $path = $published ? 'link/'.(string) $link_id : ((string) $quiz_id).'/view';
                    $href = U::addSession(\Tsugi\Controllers\Tool::joinToolHome($home, $path));
                    $anchor = (is_object($module) && isset($module->anchor)) ? (string) $module->anchor : '';
                    if ( preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]{0,80}$/', $anchor) ) {
                        $href .= (str_contains($href, '?') ? '&' : '?').'from='.rawurlencode($anchor);
                    }
                    $quizView = self::quizReturnView($lessons);
                    if ( $quizView === 'content' || $quizView === 'outline' ) {
                        $href .= (str_contains($href, '?') ? '&' : '?').'view='.$quizView;
                    }
                }
            }
        }

        $suffix = '';
        if ( ! $published ) {
            $suffix = ' ('.__('unpublished').')';
        } else if ( $href === '' && ! $logged_in ) {
            $suffix = ' ('.__('Login Required').')';
        }

        echo('<li typeof="oer:Assessment" class="tsugi-lessons-module-quiz1">');
        $quizLinkKey = Quiz1Repository::resourceLinkId($quiz_id, ReqScope::currentContextIdLegacy());
        if ( $gclass ) {
            echo('<span style="display:inline-flex;align-items:center;gap:6px;">');
        }
        if ( $href !== '' ) {
            echo('<a href="'.htmlspecialchars($href, ENT_QUOTES, 'UTF-8').'" style="display: inline-flex; align-items: center;">');
            self::renderItemIcon(LessonsNormalize::iconKey($item));
            echo(htmlentities($title).htmlentities($suffix).'</a>');
        } else {
            echo('<span style="display: inline-flex; align-items: center;">');
            self::renderItemIcon(LessonsNormalize::iconKey($item));
            echo(htmlentities($title).htmlentities($suffix));
            echo('</span>');
        }
        if ( $gclass ) {
            if ( $quizLinkKey !== '' && (int) $lessons->quiz1LinkId($quiz_id) > 0 ) {
                self::echoClassroomInstall($quizLinkKey);
            }
            echo('</span>');
        } else {
            echo('<span class="tsugi-lti-link-meta">');
            self::echoDueDateBadgeForResourceLink(
                $quizLinkKey,
                $lessons->moduleProgressGrades(),
                $lessons->moduleProgressDueDates(),
                true
            );
            self::echoItemDue($item, $quizLinkKey, $lessons->moduleProgressDueDates());
            echo('</span>');
        }
        echo("</li>\n");
    }

    /**
     * Render an assignment item
     */
    private static function renderItemAssignment($item, $gclass=false) {
        $title = isset($item->title) ? $item->title : (isset($item->text) ? $item->text : __('Assignment Specification'));
        $url = isset($item->href) ? $item->href : (isset($item->url) ? $item->url : '');
        // Process {apphome} and other macros in the URL
        $url = LessonsService::expandLink($url);
        
        echo('<li typeof="oer:Assessment" class="tsugi-lessons-module-assignment">');
        echo('<span style="display:inline-flex;align-items:center;gap:6px;">');
        self::renderWebLinkOpenControl($item, $url, $title, LessonsNormalize::iconKey($item));
        if ( $gclass ) {
            self::echoClassroomShare($title, $url);
        }
        echo('</span></li>'."\n");
    }

    /**
     * Render a solution item
     */
    private static function renderItemSolution($item, $gclass=false) {
        $url = isset($item->href) ? $item->href : (isset($item->url) ? $item->url : '');
        // Process {apphome} and other macros in the URL
        $url = LessonsService::expandLink($url);
        
        echo('<li typeof="oer:Assessment" class="tsugi-lessons-module-solution">');
        echo('<span style="display:inline-flex;align-items:center;gap:6px;">');
        self::renderWebLinkOpenControl($item, $url, __('Assignment Solution'), LessonsNormalize::iconKey($item));
        if ( $gclass ) {
            self::echoClassroomShare(__('Assignment Solution'), $url);
        }
        echo('</span></li>'."\n");
    }

    /**
     * Render chapters item
     */
    private static function renderItemChapters($item) {
        $chapters = isset($item->text) ? $item->text : (isset($item->chapters) ? $item->chapters : '');
        echo('<li typeof="SupportingMaterial">'.__('Chapters').': '.htmlentities($chapters).'</li>'."\n");
    }

    /**
     * Render carousel item
     */
    private static function renderItemCarousel($lessons, $item, $gclass=false) {
        global $CFG, $OUTPUT;
        
        if (!isset($item->items) || !is_array($item->items)) {
            return;
        }
        
        $videotitle = __($lessons->getSetting('videos-title', 'Videos'));
        echo($gclass ? $videotitle . ': <ul>' : '<ul class="bxslider">'."\n");
        foreach($item->items as $video) {
            echo('<li>');
            if ( $gclass ) {
                $yurl = U::youtubeWatchUrl($video->youtube);
                self::classroomLink($video->title, $yurl);
            } else if ( !empty($CFG->youtube_use_labnol) ) {
                $OUTPUT->embedYouTube($video->youtube, $video->title);
            } else {
                $yurl = U::youtubeWatchUrl($video->youtube);
                echo('<a href="'.htmlspecialchars($yurl).'" target="_blank" rel="noopener noreferrer" typeof="oer:MediaObject">'.htmlentities($video->title).'</a>');
            }
            echo('</li>');
        }
        echo("</ul>\n");
    }

    /**
     * End a single-module render. Step checkboxes are added here so both
     * the items list and the legacy lists pick them up in one place.
     *
     * @param LessonsService $lessons
     * @param bool $buffer
     * @return string|null
     */
    private static function finishSingle($lessons, $buffer) {
        $html = ob_get_clean();
        if ( $lessons->stepsEnabled() ) {
            $html = self::applyStepCheckboxes($html);
        }
        $html .= static::classroomToggleMarkup($lessons);
        if ( $buffer ) {
            return $html;
        }
        echo($html);
        return null;
    }

    /**
     * Show / hide classroom install links. Outline emits this once for the page.
     *
     * @param \Tsugi\Services\Lessons\LessonsService $lessons
     */
    protected static function classroomToggleMarkup($lessons) {
        return self::classroomInstallLinksToggleMarkup($lessons);
    }

    /**
     * Class for an LTI link. Every row gets a step box when steps are on,
     * including tools that are not provisioned, so the titles line up.
     *
     * @param LessonsService $lessons
     * @param object $item
     */
    private static function ltiStepClass($lessons, $item, $base = 'tsugi-lessons-module-lti') {
        if ( ! $lessons->stepsEnabled() ) {
            return $base;
        }
        return $base.' tsugi-step';
    }

    /**
     * Add a step checkbox to readings, media, quizzes, and LTI links.
     * The box sits after the type icon, between the icon and the title.
     *
     * @param string $html
     * @return string
     */
    public static function applyStepCheckboxes($html) {
        if ( ! is_string($html) || $html === '' ) {
            return $html;
        }
        // stopPropagation so a modal or link that wraps the icon does not
        // cancel the toggle. The box stays after the icon.
        $box = '<input type="checkbox" class="tsugi-step-box" aria-label="'
            .htmlspecialchars(__('Mark this done'), ENT_QUOTES, 'UTF-8')
            .'" autocomplete="off" onclick="event.stopPropagation()">';
        return self::rewriteStepLis($html, $box);
    }

    /**
     * @param string $html
     * @param string $box
     * @return string
     */
    private static function rewriteStepLis($html, $box) {
        $out = '';
        $offset = 0;
        $len = strlen($html);
        while ( $offset < $len && preg_match('/<li\b([^>]*)>/', $html, $m, PREG_OFFSET_CAPTURE, $offset) ) {
            $start = $m[0][1];
            $out .= substr($html, $offset, $start - $offset);
            $innerStart = $start + strlen($m[0][0]);
            $innerEnd = self::liInnerEnd($html, $innerStart);
            if ( $innerEnd === null || substr($html, $innerEnd, 5) !== '</li>' ) {
                return $html;
            }
            $attrs = $m[1][0];
            $inner = substr($html, $innerStart, $innerEnd - $innerStart);
            if ( self::liWantsStep($attrs) ) {
                $attrs = self::ensureStepClass($attrs);
                $inner = self::insertStepBox($inner, $box);
            } else {
                $inner = self::rewriteStepLis($inner, $box);
            }
            $out .= '<li'.$attrs.'>'.$inner.'</li>';
            $offset = $innerEnd + 5;
        }
        $out .= substr($html, $offset);
        return $out;
    }

    /**
     * @param string $html
     * @param int $innerStart
     * @return int|null Offset of the matching </li>
     */
    private static function liInnerEnd($html, $innerStart) {
        $depth = 1;
        $i = $innerStart;
        $len = strlen($html);
        while ( $i < $len && $depth > 0 ) {
            $nextOpen = stripos($html, '<li', $i);
            $nextClose = stripos($html, '</li>', $i);
            if ( $nextClose === false ) {
                return null;
            }
            if ( $nextOpen !== false && $nextOpen < $nextClose ) {
                $depth++;
                $i = $nextOpen + 3;
                continue;
            }
            $depth--;
            if ( $depth === 0 ) {
                return $nextClose;
            }
            $i = $nextClose + 5;
        }
        return null;
    }

    /**
     * @param string $attrs
     */
    private static function liWantsStep($attrs) {
        if ( ! preg_match('/\bclass="([^"]*)"/', $attrs, $cm) ) {
            return false;
        }
        $class = $cm[1];
        if ( preg_match('/(?:^|\s)tsugi-step(?:\s|$)/', $class) ) {
            return true;
        }
        return (bool) preg_match('/(?:^|\s)tsugi-lessons-module-(?:video|lecture|slide|reference|discussion|solution|assignment|web_link|file|html_page|quiz1|lti)(?:\s|$)/', $class);
    }

    /**
     * @param string $attrs
     * @return string
     */
    private static function ensureStepClass($attrs) {
        if ( ! preg_match('/\bclass="([^"]*)"/', $attrs, $cm) ) {
            return $attrs;
        }
        if ( preg_match('/(?:^|\s)tsugi-step(?:\s|$)/', $cm[1]) ) {
            return $attrs;
        }
        $class = trim($cm[1].' tsugi-step');
        return preg_replace('/\bclass="[^"]*"/', 'class="'.$class.'"', $attrs, 1);
    }

    /**
     * Place the checkbox after the type icon. Kaltura keeps its icon in the
     * component, so the box is slotted between that icon and the title.
     *
     * @param string $inner
     * @param string $box
     * @return string
     */
    private static function insertStepBox($inner, $box) {
        if ( preg_match('/<span\b[^>]*\bclass="[^"]*\btsugi-item-type-icon\b[^"]*"[^>]*>/', $inner, $im, PREG_OFFSET_CAPTURE) ) {
            $afterOpen = $im[0][1] + strlen($im[0][0]);
            $close = strpos($inner, '</span>', $afterOpen);
            if ( $close !== false ) {
                $at = $close + strlen('</span>');
                return substr($inner, 0, $at).$box.substr($inner, $at);
            }
        }
        $kalturaClose = strpos($inner, '</tsugi-kaltura-video>');
        if ( $kalturaClose !== false && strpos($inner, '<tsugi-kaltura-video') !== false ) {
            $slotted = str_replace('class="tsugi-step-box"', 'slot="step" class="tsugi-step-box"', $box);
            return substr($inner, 0, $kalturaClose).$slotted.substr($inner, $kalturaClose);
        }
        return $box.$inner;
    }

}
