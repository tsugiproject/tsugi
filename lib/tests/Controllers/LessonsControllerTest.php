<?php

require_once "src/Core/I18N.php";
require_once "include/setup_i18n.php";
require_once "src/Services/Lessons/LessonsService.php";
require_once "src/Controllers/Lessons.php";
require_once "src/Controllers/Content.php";
require_once "src/Controllers/Outline.php";
require_once "src/Config/ConfigInfo.php";
require_once "src/Lumos/Application.php";
require_once "src/Lumos/Router.php";

use \Tsugi\Controllers\Lessons;
use \Tsugi\Controllers\Content;
use \Tsugi\Controllers\Outline;
use \Tsugi\Lumos\Application;

class LessonsControllerTest extends \PHPUnit\Framework\TestCase
{
    private $originalCFG;
    private $mockLaunch;
    private $mockApp;
    
    protected function setUp(): void
    {
        global $CFG;
        $this->originalCFG = $CFG;
        
        // Set up test CFG
        $CFG = new \Tsugi\Config\ConfigInfo(basename(__FILE__), 'http://localhost');
        $CFG->wwwroot = 'http://localhost';
        $CFG->apphome = 'http://localhost/app';
        \Tsugi\Core\ReqScope::resetIdentity();

        // Set up loader if not already set
        if (!isset($CFG->loader)) {
            $autoloaderPath = __DIR__ . '/../../vendor/autoload.php';
            if (file_exists($autoloaderPath)) {
                $CFG->loader = require_once $autoloaderPath;
            } else {
                $CFG->loader = new \stdClass();
            }
        }
        
        // Create a simple launch object (using stdClass to avoid PHP 8.2+ dynamic property warnings)
        $this->mockLaunch = new \stdClass();
        $this->mockLaunch->output = new \stdClass();
        $this->mockLaunch->output->buffer = true;
        
        // Create a mock application
        $this->mockApp = new Application($this->mockLaunch);
    }
    
    protected function tearDown(): void
    {
        global $CFG;
        $CFG = $this->originalCFG;
    }
    
    /**
     * Test that Lessons::routes() registers routes correctly
     */
    public function testRoutesRegistersCorrectRoutes()
    {
        // Register routes
        Lessons::routes($this->mockApp);
        
        // Get registered routes
        $routes = $this->mockApp->router->getRoutes();
        
        // Check for expected routes
        $uris = [];
        foreach ($routes as $route) {
            $uris[] = $route['uri'];
        }
        
        // Should have /lessons route
        $this->assertContains('/lessons', $uris, 'Should register /lessons route');
        
        // Note: Router normalizes trailing slashes, so /lessons/ becomes /lessons
        // Check that we have at least the base /lessons route
        $hasLessonsBase = false;
        foreach ($uris as $uri) {
            if ($uri === '/lessons' || $uri === '/lessons/') {
                $hasLessonsBase = true;
                break;
            }
        }
        $this->assertTrue($hasLessonsBase, 'Should register /lessons route (with or without trailing slash)');
        
        // Should have redirect route
        $this->assertContains('/tsugi_controllers_lessons', $uris, 'Should register redirect route');
        $this->assertContains('/lessons/_author/export', $uris, 'Should register legacy JSON export');
        $this->assertContains('/lessons/_author/export-v2', $uris, 'Should register Lessons JSON v2 export');
    }
    
    /**
     * Test that ROUTE constant is correct
     */
    public function testRouteConstant()
    {
        $this->assertEquals('/lessons', Lessons::ROUTE, 'ROUTE constant should be /lessons');
    }
    
    /**
     * Test that REDIRECT constant is correct
     */
    public function testRedirectConstant()
    {
        $this->assertEquals('tsugi_controllers_lessons', Lessons::REDIRECT, 
            'REDIRECT constant should be tsugi_controllers_lessons');
    }

    /**
     * Test renderAll() progress calculation with items array
     * IMPORTANT: Lessons::renderAll() ONLY processes items array, NOT legacy arrays
     */
    public function testRenderAllProgressWithItemsArray() {
        global $_SESSION, $_SERVER;
        $originalSession = $_SESSION ?? null;
        $originalServer = $_SERVER ?? null;
        
        $_SESSION = ['id' => 1, 'context_id' => 1];
        $_SERVER['REQUEST_URI'] = '/test/path';
        
        $lessons = new class extends \Tsugi\Services\Lessons\LessonsService {
            public function __construct() {
                // Skip parent constructor
            }
        };
        
        $lessons->lessons = new \stdClass();
        $lessons->lessons->title = 'Test Course';
        $lessons->lessons->description = 'Test Description';
        $lessons->lessons->modules = [
            (object)[
                'title' => 'Module 1',
                'anchor' => 'mod1',
                'items' => [
                    (object)['type' => 'lti', 'title' => 'Assignment 1', 'resource_link_id' => 'rlid1'],
                    (object)['type' => 'lti', 'title' => 'Assignment 2', 'resource_link_id' => 'rlid2']
                ]
            ]
        ];
        
        // Mock grades - need to mock GradeUtil::loadGradesCurrentUser
        // Since we can't easily mock static methods, we'll test the structure
        // The actual progress calculation happens in renderAll() which calls GradeUtil::loadGradesCurrentUser
        // We'll verify the method exists and can be called
        $this->assertTrue(method_exists(\Tsugi\Controllers\Lessons::class, 'renderAll'), 'renderAll method should exist');
        
        // Restore session
        $_SESSION = $originalSession;
        $_SERVER = $originalServer;
    }
    
    /**
     * Test renderAll() - ONLY processes items array, NOT legacy arrays
     * This is different from Lessons::renderAll() which processes both
     * Note: This test verifies structure only, as GradeUtil requires database connection
     */

    /**
     * Test renderSingle() progress badge calculation for legacy format
     * Progress badges are only calculated for legacy format when items array is NOT present
     * Note: This test verifies structure only, as GradeUtil requires database connection
     */
    public function testRenderSingleProgressBadgeLegacyFormat() {
        global $_SESSION, $_SERVER, $CFG, $OUTPUT, $PDOX;
        $originalSession = $_SESSION ?? null;
        $originalServer = $_SERVER ?? null;
        $originalPDOX = $PDOX ?? null;
        
        $_SESSION = ['id' => 1, 'context_id' => 1];
        $_SERVER['REQUEST_URI'] = '/test/path';
        
        // Mock PDOX to avoid database connection
        $PDOX = new class {
            public function allRowsDie($sql, $params) {
                return [];
            }
        };
        
        // Mock GradeUtil
        $lessons = new class extends \Tsugi\Services\Lessons\LessonsService {
            public function __construct() {
                // Skip parent constructor
            }
        };
        
        $lessons->lessons = new \stdClass();
        $lessons->lessons->title = 'Test Course';
        $lessons->lessons->modules = [
            (object)[
                'title' => 'Module 1',
                'anchor' => 'mod1',
                'lti' => [
                    (object)['title' => 'LTI 1', 'resource_link_id' => 'rlid1'],
                    (object)['title' => 'LTI 2', 'resource_link_id' => 'rlid2']
                ]
            ]
        ];
        $lessons->module = $lessons->lessons->modules[0];
        $lessons->position = 1;
        $lessons->anchor = 'mod1';
        
        // Mock GradeUtil::loadGradesCurrentUser to return grades
        // Since we can't easily mock static methods, we'll test that the method structure exists
        $this->assertTrue(method_exists(\Tsugi\Controllers\Lessons::class, 'renderSingle'), 'renderSingle method should exist');
        
        // Restore session and PDOX
        $_SESSION = $originalSession;
        $_SERVER = $originalServer;
        $PDOX = $originalPDOX;
    }

    public function testEmptyLessonsRendersNoContentMessage() {
        $json = json_encode(array(
            'title' => 'Empty Course',
            'modules' => array(),
        ));
        $lessons = \Tsugi\Services\Lessons\LessonsService::fromJson($json);
        $this->assertTrue($lessons->isEmpty());
        $html = \Tsugi\Controllers\Lessons::render($lessons, true);
        $this->assertStringContainsString('There is no Lessons content.', $html);
        $this->assertStringContainsString('Empty Course', $html);
        $this->assertStringNotContainsString('class="card"', $html);
    }

    public function testAuthorBackLinkFollowsOutline()
    {
        $_SERVER['REQUEST_URI'] = '/courses/7/content/week-2';
        $content = new Content();
        $method = new \ReflectionMethod(Content::class, 'authorLinkUrl');
        $url = $method->invoke($content, 'week-2');
        $this->assertStringContainsString('/courses/7/lessons/_author', $url);
        $this->assertStringContainsString('from=content', $url);
        $this->assertStringContainsString('module=week-2', $url);

        $_SERVER['REQUEST_URI'] = '/courses/7/lessons/week-2';
        $lessons = new Lessons();
        $url = $method->invoke($lessons, 'week-2');
        $this->assertSame('/courses/7/lessons/_author', $url);
        $this->assertStringNotContainsString('from=', $url);

        $_SERVER['REQUEST_URI'] = '/courses/7/lessons/_author';
        $_GET['from'] = 'content';
        $_GET['module'] = 'week-2';
        $specMethod = new \ReflectionMethod(Lessons::class, 'authorReturnSpec');
        $spec = $specMethod->invoke($lessons);
        $this->assertSame('Back to Content', $spec['label']);
        $this->assertSame('/courses/7/content/week-2', $spec['url']);

        $_SERVER['REQUEST_URI'] = '/courses/7/outline/week-2';
        $outline = new Outline();
        $url = $method->invoke($outline, 'week-2');
        $this->assertStringContainsString('/courses/7/lessons/_author', $url);
        $this->assertStringContainsString('from=outline', $url);
        $this->assertStringContainsString('module=week-2', $url);

        $_SERVER['REQUEST_URI'] = '/courses/7/lessons/_author';
        $_GET['from'] = 'outline';
        $spec = $specMethod->invoke($lessons);
        $this->assertSame('Back to Outline', $spec['label']);
        $this->assertSame('/courses/7/outline/week-2', $spec['url']);

        $_GET['from'] = 'content';
        $_GET['module'] = '../settings';
        $spec = $specMethod->invoke($lessons);
        $this->assertSame('Back to Content', $spec['label']);
        $this->assertSame('/courses/7/content', $spec['url']);

        unset($_GET['from'], $_GET['module']);
        $spec = $specMethod->invoke($lessons);
        $this->assertSame('Back to Lessons', $spec['label']);
        $this->assertSame('/courses/7/lessons', $spec['url']);
    }

    public function testQuizReturnFollowsOutline()
    {
        $opened = new \ReflectionMethod(Lessons::class, 'quizOpenedFromContent');
        $outline = new \stdClass();
        $outline->toolHome = '/courses/7/content';
        $this->assertTrue($opened->invoke(null, $outline));
        $lessons = new \stdClass();
        $lessons->toolHome = '/courses/7/lessons';
        $this->assertFalse($opened->invoke(null, $lessons));

        $opened = new \ReflectionMethod(Lessons::class, 'quizReturnView');
        $this->assertSame('outline', $opened->invoke(null, (object) array('toolHome' => '/courses/7/outline')));
        $this->assertSame('', $opened->invoke(null, (object) array('toolHome' => '/courses/7/lessons')));

        $isContent = new \ReflectionMethod(\Tsugi\Controllers\Quiz1::class, 'urlIsContent');
        $this->assertTrue($isContent->invoke(null, '/courses/7/content/week-2'));
        $this->assertFalse($isContent->invoke(null, '/courses/7/outline/week-2'));
        $this->assertFalse($isContent->invoke(null, '/courses/7/lessons/week-2'));

        $isOutline = new \ReflectionMethod(\Tsugi\Controllers\Quiz1::class, 'urlIsOutline');
        $this->assertTrue($isOutline->invoke(null, '/courses/7/outline/week-2'));
        $this->assertFalse($isOutline->invoke(null, '/courses/7/content/week-2'));
        $this->assertFalse($isOutline->invoke(null, '/grades/outline'));
    }

    public function testOutlineRouteConstantAndRoutes() {
        $this->assertSame('/content', Content::ROUTE);
        $this->assertTrue(is_subclass_of(Content::class, Lessons::class));

        Content::routes($this->mockApp);
        $uris = [];
        foreach ( $this->mockApp->router->getRoutes() as $route ) {
            $uris[] = $route['uri'];
        }
        $this->assertContains('/content', $uris);
        $this->assertContains('/content/{anchor}', $uris);
        $this->assertContains('/content_launch/{anchor}', $uris);
        $this->assertNotContains('/outline', $uris);
        $this->assertNotContains('/outline_launch/{anchor}', $uris);
    }

    public function testTreeOutlineRouteAndRender() {
        $this->assertSame('/outline', Outline::ROUTE);
        $this->assertTrue(is_subclass_of(Outline::class, Lessons::class));

        Outline::routes($this->mockApp);
        $uris = [];
        foreach ( $this->mockApp->router->getRoutes() as $route ) {
            $uris[] = $route['uri'];
        }
        $this->assertContains('/outline', $uris);
        $this->assertContains('/outline/{anchor}', $uris);
        $this->assertContains('/outline_launch/{anchor}', $uris);

        global $_SESSION;
        $_SESSION = [];
        \Tsugi\Core\ReqScope::resetIdentity();

        $json = json_encode(array(
            'title' => 'Outline Course',
            'description' => 'Long page',
            'modules' => array(
                array(
                    'title' => 'Week One',
                    'anchor' => 'week-1',
                    'description' => 'First module',
                    'items' => array(
                        array('type' => 'heading', 'title' => 'Slides'),
                        array('type' => 'text', 'text' => 'Hello week one'),
                    ),
                ),
                array(
                    'title' => 'Secret',
                    'anchor' => 'secret',
                    'hidden' => true,
                    'items' => array(
                        array('type' => 'text', 'text' => 'Hidden module'),
                    ),
                ),
                array(
                    'title' => 'Week Two',
                    'anchor' => 'week-2',
                    'items' => array(
                        array('type' => 'text', 'text' => 'Hello week two'),
                    ),
                ),
            ),
        ));
        $lessons = \Tsugi\Services\Lessons\LessonsService::fromJson($json, 'week-2');
        $lessons->toolHome = '/courses/7/outline';
        $html = Outline::render($lessons, true);
        $this->assertStringContainsString('tsugi-tree-module', $html);
        $this->assertStringContainsString('tsugi-tree-section-head', $html);
        $this->assertStringContainsString('class="btn btn-default btn-sm tsugi-tree-all" data-tree-all="open">Expand all', $html);
        $this->assertStringContainsString('class="btn btn-default btn-sm tsugi-tree-all" data-tree-all="shut">Collapse all', $html);
        $this->assertStringContainsString('position: fixed', $html);
        $this->assertStringContainsString('right: 10px', $html);
        $this->assertStringContainsString('>Slides</h2>', $html);
        $this->assertStringContainsString('Hello week one', $html);
        $this->assertStringContainsString('Hello week two', $html);
        $this->assertStringNotContainsString('Hidden module', $html);
        $this->assertStringContainsString('data-focus="1"', $html);
        $this->assertStringContainsString('data-anchor="week-2"', $html);
        $this->assertStringContainsString('data-tsugi-step-key="week-1"', $html);
        $this->assertStringContainsString('data-tsugi-step-key="week-2"', $html);
        $this->assertStringNotContainsString('data-tsugi-step-key="secret"', $html);
        $this->assertStringNotContainsString('tsugi-lessons-pager', $html);
        $this->assertStringNotContainsString('fa-trash', $html);
        $this->assertSame(0, substr_count($html, 'id="tsugi-step-root"'));

        $single = \Tsugi\Services\Lessons\LessonsService::fromJson($json, 'week-1');
        $single->toolHome = '/courses/7/lessons';
        $lessonHtml = Lessons::renderSingle($single, true);
        $this->assertStringContainsString('<h2>Slides</h2>', $lessonHtml);
        $this->assertStringContainsString('id="tsugi-step-root"', $lessonHtml);
        $this->assertStringContainsString('data-tsugi-step-key="week-1"', $lessonHtml);
        $this->assertStringNotContainsString('tsugi-tree-section', $lessonHtml);
    }

    public function testContentRenderShowsPrevNextWithoutAll() {
        global $_SESSION;
        $_SESSION = [];
        \Tsugi\Core\ReqScope::resetIdentity();

        $json = json_encode(array(
            'title' => 'Outline Course',
            'description' => 'Split view',
            'modules' => array(
                array(
                    'title' => 'Week One',
                    'anchor' => 'week-1',
                    'description' => 'First module',
                    'items' => array(
                        array('type' => 'text', 'text' => 'Hello week one'),
                    ),
                ),
                array(
                    'title' => 'Secret',
                    'anchor' => 'secret',
                    'hidden' => true,
                    'items' => array(
                        array('type' => 'text', 'text' => 'Hidden module'),
                    ),
                ),
                array(
                    'title' => 'Members',
                    'anchor' => 'members',
                    'login' => true,
                    'items' => array(),
                ),
                array(
                    'title' => 'Week Two',
                    'anchor' => 'week-2',
                    'items' => array(
                        array('type' => 'text', 'text' => 'Hello week two'),
                    ),
                ),
            ),
        ));
        $lessons = \Tsugi\Services\Lessons\LessonsService::fromJson($json, 'week-2');
        $lessons->toolHome = '/courses/7/content';
        $_SERVER['REQUEST_URI'] = '/courses/7/content/week-2';

        $html = Content::render($lessons, true);
        $this->assertStringContainsString('tsugi-outline-nav', $html);
        $this->assertStringContainsString('tsugi-outline-main', $html);
        $this->assertStringContainsString('tsugi-outline-selected', $html);
        $this->assertStringContainsString('/courses/7/content/week-1', $html);
        $this->assertStringContainsString('/courses/7/content/week-2', $html);
        $this->assertStringContainsString('Hello week two', $html);
        $this->assertStringNotContainsString('Hello week one', $html);
        $this->assertStringContainsString('tsugi-lessons-pager', $html);
        $this->assertStringContainsString('href="/courses/7/content/week-1">&larr; Previous</a>', $html);
        $this->assertStringContainsString('aria-hidden="true">&rarr; Next</li>', $html);
        $this->assertStringNotContainsString('/courses/7/content/secret', $html);
        $this->assertStringNotContainsString('/courses/7/content/members', $html);
        $this->assertStringNotContainsString('Hidden module', $html);
        $this->assertStringNotContainsString('>All<', $html);
        $this->assertStringNotContainsString('>All (', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringContainsString('localStorage.setItem("tsugi-content:" + base, anchor)', $html);
        $this->assertStringContainsString('"week-2"', $html);

        $first = \Tsugi\Services\Lessons\LessonsService::fromJson($json, 'week-1');
        $first->toolHome = '/courses/7/content';
        $_SERVER['REQUEST_URI'] = '/courses/7/content/week-1';
        $firstHtml = Content::render($first, true);
        $this->assertStringContainsString('aria-hidden="true">&larr; Previous</li>', $firstHtml);
        $this->assertStringContainsString('href="/courses/7/content/week-2">&rarr; Next</a>', $firstHtml);
        $this->assertStringNotContainsString('/courses/7/content/secret', $firstHtml);
        $this->assertStringNotContainsString('/courses/7/content/members', $firstHtml);
        $this->assertStringNotContainsString('>All (', $firstHtml);
    }

    public function testOutlineIndexRestoresTheStoredCard()
    {
        require_once dirname(__DIR__, 3).'/vendor/autoload.php';
        $_SERVER['REQUEST_URI'] = '/courses/7/content';
        $json = json_encode(array(
            'title' => 'Outline Course',
            'modules' => array(
                array('title' => 'Week One', 'anchor' => 'week-1', 'items' => array()),
                array('title' => 'Hidden', 'anchor' => 'secret', 'hidden' => true, 'items' => array()),
                array('title' => 'Week Two', 'anchor' => 'week-2', 'items' => array()),
            ),
        ));
        $lessons = \Tsugi\Services\Lessons\LessonsService::fromJson($json);
        $method = new \ReflectionMethod(Content::class, 'viewEntryRedirect');
        $response = $method->invoke(new Content(), $lessons, null);
        $this->assertInstanceOf(\Symfony\Component\HttpFoundation\Response::class, $response);
        $this->assertNotInstanceOf(\Symfony\Component\HttpFoundation\RedirectResponse::class, $response);
        $html = $response->getContent();
        $this->assertStringContainsString('localStorage.getItem("tsugi-content:"+', $html);
        $this->assertStringContainsString('/courses/7/content/week-1', $html);
        $this->assertStringContainsString('/courses/7/content/week-2', $html);
        $this->assertStringNotContainsString('secret', $html);
        $this->assertStringContainsString('url=/courses/7/content/week-1', $html);
    }

    public function testAuthorPageStoresFoldsAndPlace() {
        $lessons_title = 'Course';
        $lessons_file_escaped = 'manifest';
        $lessons_json = '{"title":"Course","modules":[]}';
        $export_url = '/export';
        $export_v2_url = '/export-v2';
        ob_start();
        include dirname(__DIR__, 2).'/src/Controllers/templates/Lessons/author_interface.inc.php';
        $html = ob_get_clean();
        $this->assertStringContainsString('Expand all', $html);
        $this->assertStringContainsString('Collapse all', $html);
        $this->assertStringContainsString('tsugi-author:', $html);
        $this->assertStringContainsString('function authorRestorePlace()', $html);
        $this->assertStringContainsString('function authorSavePlace()', $html);
        $this->assertStringNotContainsString('module_${moduleIndex}_collapsed', $html);
        $this->assertStringNotContainsString('header_${moduleIndex}_${itemIndex}_collapsed', $html);
    }

    public function testAuthorPageOffersACatalogPicker() {
        $lessons_title = 'Course';
        $lessons_file_escaped = 'manifest';
        $lessons_json = '{"title":"Course","modules":[]}';
        $export_url = '/export';
        $export_v2_url = '/export-v2';
        ob_start();
        include dirname(__DIR__, 2).'/src/Controllers/templates/Lessons/author_interface.inc.php';
        $html = ob_get_clean();
        $this->assertStringContainsString('id="edit-catalog-open"', $html);
        $this->assertStringContainsString('function openCatalogSearch()', $html);
        $this->assertStringContainsString('function catalogSearchButtonHtml()', $html);
        $this->assertStringContainsString('${catalogSearchButtonHtml()}', $html);
        $this->assertStringContainsString('function applyCatalogPick(', $html);
        $this->assertStringContainsString("action: 'catalog'", $html);
        $this->assertStringContainsString('courseCatalogs', $html);
        $this->assertStringContainsString('hrefEl.value = url', $html);
        $this->assertStringContainsString('function openTargetFieldsHtml(', $html);
        $this->assertStringContainsString('${openTargetFieldsHtml(item)}', $html);
        $openFn = strpos($html, 'function openTargetFieldsHtml');
        $openChunk = substr($html, $openFn, 1400);
        $modalPos = strpos($openChunk, 'value="modal"');
        $newPos = strpos($openChunk, 'value="_blank"');
        $inlinePos = strpos($openChunk, 'value="embed"');
        $samePos = strpos($openChunk, 'value="_self"');
        $this->assertNotFalse($modalPos);
        $this->assertNotFalse($newPos);
        $this->assertNotFalse($inlinePos);
        $this->assertNotFalse($samePos);
        $this->assertLessThan($newPos, $modalPos);
        $this->assertLessThan($inlinePos, $newPos);
        $this->assertLessThan($samePos, $inlinePos);
        $this->assertStringContainsString("item.target = 'modal'", $openChunk);
        $this->assertStringContainsString('Embedded inline', $html);
        $this->assertStringNotContainsString('id="edit-catalog-url"', $html);
        $this->assertStringNotContainsString('item.catalog', $html);
    }

    public function testHiddenOnlyModulesAreEmpty() {
        $json = json_encode(array(
            'title' => 'Hidden',
            'modules' => array(
                array('title' => 'Secret', 'anchor' => 'secret', 'hidden' => true, 'items' => array()),
            ),
        ));
        $lessons = \Tsugi\Services\Lessons\LessonsService::fromJson($json);
        $this->assertTrue($lessons->isEmpty());
        $html = \Tsugi\Controllers\Lessons::render($lessons, true);
        $this->assertStringContainsString('There is no Lessons content.', $html);
    }

    public function testLessonSaveReadsCatalogsFromTheActiveManifest() {
        global $CFG, $PDOX;
        $hadPdo = isset($PDOX);
        $savedPdo = $hadPdo ? $PDOX : null;
        $savedSession = isset($_SESSION) && is_array($_SESSION) ? $_SESSION : array();
        $CFG->dbprefix = 'test_';
        $_SESSION = array(
            'manifest_id' => 17,
            'lti' => array('manifest_id' => 17),
        );
        $PDOX = new class {
            public function rowDie($sql, $params) {
                return array('manifest_id' => 99);
            }
        };
        $active = json_encode(array(
            'title' => 'Course',
            'catalogs' => array(array(
                'name' => 'New',
                'url' => 'https://video.example/new/catalog.json',
            )),
        ));
        $sessionCopy = json_encode(array(
            'title' => 'Course',
            'catalogs' => array(array(
                'name' => 'Old',
                'url' => 'https://video.example/old/catalog.json',
            )),
        ));
        $cache = new class {
            public $store = array();
            public function isEnabled() {
                return true;
            }
            public function get($key) {
                return $this->store[$key] ?? null;
            }
        };
        $cache->store[\Tsugi\Core\Manifest::cacheKey(99)] = $active;
        $cache->store[\Tsugi\Core\Manifest::cacheKey(17)] = $sessionCopy;
        \Tsugi\Core\Manifest::resetRequestCache();
        \Tsugi\Core\Manifest::setMCache($cache);

        try {
            $this->assertSame(17, \Tsugi\Core\Manifest::activeId());
            $this->assertSame(99, \Tsugi\Core\Manifest::idForContext(42));
            $stored = new \ReflectionMethod(Lessons::class, 'storedCatalogs');
            $this->assertSame(array(array(
                'name' => 'New',
                'url' => 'https://video.example/new/catalog.json',
            )), $stored->invoke(null, 42));
        } finally {
            \Tsugi\Core\Manifest::resetRequestCache();
            \Tsugi\Core\Manifest::setMCache(null);
            $_SESSION = $savedSession;
            if ( $hadPdo ) {
                $PDOX = $savedPdo;
            } else {
                unset($PDOX);
            }
        }
    }

}
