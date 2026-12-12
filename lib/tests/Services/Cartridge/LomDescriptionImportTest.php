<?php

require_once "src/Core/I18N.php";
require_once "include/setup_i18n.php";
require_once "src/Config/ConfigInfo.php";

use Tsugi\Services\Cartridge\Fingerprint;
use Tsugi\Services\Cartridge\Importer;
use Tsugi\Services\Cartridge\Matcher;
use Tsugi\Services\Cartridge\Package;
use Tsugi\Services\Cartridge\Session;
use Tsugi\Services\Lessons\LessonsCartridge;
use Tsugi\Services\Lessons\LessonsLegacyExport;
use Tsugi\Services\Quiz1\SampleQuiz1;

class CartridgeLomDescriptionImportTest extends \PHPUnit\Framework\TestCase
{
    private $originalCFG;
    private $dir;

    protected function setUp(): void
    {
        global $CFG;
        $this->originalCFG = $CFG;
        $CFG = new \Tsugi\Config\ConfigInfo(basename(__FILE__), 'http://localhost');
        $CFG->apphome = 'http://localhost/app';
        $CFG->wwwroot = 'http://localhost';
        $CFG->fontawesome = 'http://localhost/fontawesome';
        $this->dir = sys_get_temp_dir().'/cc-lom-'.bin2hex(random_bytes(4));
        mkdir($this->dir, 0775, true);
    }

    protected function tearDown(): void
    {
        global $CFG;
        $CFG = $this->originalCFG;
        if ( is_dir($this->dir) ) {
            foreach ( glob($this->dir.'/*') ?: array() as $file ) {
                @unlink($file);
            }
            @rmdir($this->dir);
        }
    }

    public function testImportSetsLessonDescriptionFromItemLom() {
        $html = '<p>Hello <strong>world</strong></p>';
        $path = $this->writeLessonCartridge('Django Models', $html);
        $pkg = Package::open($path);
        try {
            $this->assertCount(1, $pkg->modules);
            $this->assertSame('Django Models', $pkg->modules[0]['title']);
            $this->assertSame($html, $pkg->modules[0]['description']);

            $modules = $this->importModules($pkg);
            $this->assertCount(1, $modules);
            $this->assertSame('Django Models', $modules[0]['title']);
            $this->assertSame($html, $modules[0]['description']);
            $this->assertCount(1, $modules[0]['items']);
            $this->assertSame('Docs', $modules[0]['items'][0]['title']);
        } finally {
            $pkg->close();
        }
    }

    public function testImportLeavesDescriptionEmptyWithoutItemLom() {
        $path = $this->writeLessonCartridge('Week 1', null);
        $pkg = Package::open($path);
        try {
            $this->assertNull($pkg->modules[0]['description']);
            $modules = $this->importModules($pkg);
            $this->assertSame('', $modules[0]['description']);
        } finally {
            $pkg->close();
        }
    }

    public function testImportRestoresWebLinkWindowTarget() {
        $l = (object) array(
            'lessons' => (object) array(
                'title' => 'Course',
                'modules' => array(
                    (object) array(
                        'title' => 'Week 1',
                        'anchor' => 'w1',
                        'items' => array(
                            (object) array(
                                'type' => 'web_link',
                                'subtype' => 'reference',
                                'title' => 'PythonAnywhere',
                                'href' => 'https://www.pythonanywhere.com/',
                                'target' => '_blank',
                            ),
                            (object) array(
                                'type' => 'web_link',
                                'subtype' => 'reference',
                                'title' => 'Same page',
                                'href' => 'https://example.com/docs',
                                'target' => '_self',
                            ),
                            (object) array(
                                'type' => 'web_link',
                                'subtype' => 'reference',
                                'title' => 'Modal',
                                'href' => 'https://example.com/modal',
                                'target' => 'modal',
                            ),
                            (object) array(
                                'type' => 'web_link',
                                'subtype' => 'reference',
                                'title' => 'Ordinary',
                                'href' => 'https://example.com/',
                            ),
                        ),
                    ),
                ),
            ),
        );
        $path = $this->dir.'/targets.imscc';
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path, \ZipArchive::CREATE) === true);
        LessonsCartridge::writeZip($l, $zip, array('tsugi_lms' => 'generic'));
        $zip->close();

        $pkg = Package::open($path);
        try {
            $byTitle = array();
            foreach ( $pkg->importableResources() as $res ) {
                $made = $this->materializeWebLink($pkg, $res);
                $byTitle[$made['lesson']['title']] = $made['lesson'];
            }
            $this->assertSame('_blank', $byTitle['PythonAnywhere']['target']);
            $this->assertSame('https://www.pythonanywhere.com/', $byTitle['PythonAnywhere']['href']);
            $this->assertSame('_self', $byTitle['Same page']['target']);
            $this->assertSame('modal', $byTitle['Modal']['target']);
            $this->assertSame('_blank', $byTitle['Ordinary']['target']);

            $this->assertSame('_blank', $pkg->modules[0]['items'][0]['target']);
            $modules = $this->importModules($pkg);
            $imported = array();
            foreach ( $modules[0]['items'] as $item ) {
                $imported[$item['title']] = $item;
            }
            $this->assertSame('_blank', $imported['PythonAnywhere']['target']);
            $this->assertSame('_self', $imported['Same page']['target']);
            $this->assertSame('modal', $imported['Modal']['target']);
            $this->assertSame('_blank', $imported['Ordinary']['target']);
        } finally {
            $pkg->close();
        }
    }

    public function testImportRestoresIconAndHrefSource() {
        $l = (object) array(
            'lessons' => (object) array(
                'title' => 'Course',
                'modules' => array(
                    (object) array(
                        'title' => 'Week 1',
                        'anchor' => 'w1',
                        'icon' => 'fa-rocket',
                        'items' => array(
                            (object) array(
                                'type' => 'web_link',
                                'subtype' => 'reference',
                                'title' => 'PythonAnywhere',
                                'href' => 'https://www.pythonanywhere.com/',
                                'href_source' => 'course',
                                'icon' => 'fa-globe',
                            ),
                        ),
                    ),
                ),
            ),
        );
        $path = $this->dir.'/icon.imscc';
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path, \ZipArchive::CREATE) === true);
        LessonsCartridge::writeZip($l, $zip, array('tsugi_lms' => 'generic'));
        $zip->close();

        $pkg = Package::open($path);
        try {
            $this->assertSame('fa-rocket', $pkg->modules[0]['icon']);
            $this->assertSame('fa-globe', $pkg->modules[0]['items'][0]['icon']);
            $this->assertSame('course', $pkg->modules[0]['items'][0]['href_source']);
            $modules = $this->importModules($pkg);
            $this->assertSame('fa-rocket', $modules[0]['icon']);
            $this->assertSame('fa-globe', $modules[0]['items'][0]['icon']);
            $this->assertSame('course', $modules[0]['items'][0]['href_source']);
        } finally {
            $pkg->close();
        }
    }

    public function testImportKeepsGradableWithoutADueDate() {
        $l = (object) array(
            'lessons' => (object) array(
                'title' => 'Course',
                'modules' => array(
                    (object) array(
                        'title' => 'Week 1',
                        'anchor' => 'w1',
                        'items' => array(
                            (object) array(
                                'type' => 'lti',
                                'title' => 'Assignment: Draft',
                                'launch' => 'https://example.com/draft',
                                'resource_link_id' => 'draft-1',
                                'due' => '2026-10-20',
                                'result' => false,
                            ),
                            (object) array(
                                'type' => 'lti',
                                'title' => 'Assignment: Live',
                                'launch' => 'https://example.com/live',
                                'resource_link_id' => 'live-1',
                                'due' => '2026-11-01',
                            ),
                        ),
                    ),
                ),
            ),
        );
        $path = $this->dir.'/due.imscc';
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path, \ZipArchive::CREATE) === true);
        LessonsCartridge::writeZip($l, $zip, array('tsugi_lms' => 'generic'));
        $zip->close();

        $pkg = Package::open($path);
        try {
            $this->assertNull($pkg->modules[0]['items'][0]['due']);
            $this->assertFalse($pkg->modules[0]['items'][0]['gradable']);
            $this->assertNull($pkg->modules[0]['items'][1]['due']);
            $this->assertTrue($pkg->modules[0]['items'][1]['gradable']);

            $actions = array();
            $lessonsByRes = array();
            foreach ( $pkg->importableResources() as $res ) {
                $id = (string) ($res['identifier'] ?? '');
                $kind = Fingerprint::localKind((string) ($res['type'] ?? ''), (string) ($res['href'] ?? ''));
                $made = $this->materializeKind($pkg, $res, $kind);
                $actions[$id] = Matcher::NEW;
                $lessonsByRes[$id] = $made['lesson'];
            }
            $session = new Session(10, 3);
            $ref = new \ReflectionMethod(Importer::class, 'buildLessonsModules');
            $modules = $ref->invoke(null, $pkg, $session, $actions, $lessonsByRes);
            $imported = array();
            foreach ( $modules[0]['items'] as $item ) {
                $imported[$item['title']] = $item;
            }
            $this->assertArrayNotHasKey('due', $imported['Assignment: Draft']);
            $this->assertSame('draft-1', $imported['Assignment: Draft']['resource_link_id']);
            $this->assertFalse($imported['Assignment: Draft']['result']);
            $this->assertSame('lti', $imported['Assignment: Draft']['type']);
            $this->assertArrayNotHasKey('due', $imported['Assignment: Live']);
            $this->assertSame('live-1', $imported['Assignment: Live']['resource_link_id']);
            $this->assertArrayNotHasKey('result', $imported['Assignment: Live']);
        } finally {
            $pkg->close();
        }
    }

    public function testExportImportKeepsLtiResourceLinkId() {
        $l = (object) array(
            'lessons' => (object) array(
                'title' => 'Course',
                'modules' => array(
                    (object) array(
                        'title' => 'Installing Django',
                        'anchor' => 'install',
                        'items' => array(
                            (object) array(
                                'type' => 'lti',
                                'title' => 'Auto-grader: Installing Django',
                                'launch' => 'https://example.com/dj4e/install',
                                'resource_link_id' => 'dj4e_install',
                            ),
                            (object) array(
                                'type' => 'lti',
                                'title' => 'Tool: Colon key',
                                'launch' => 'https://example.com/tool',
                                'resource_link_id' => 'py4e:install',
                            ),
                        ),
                    ),
                ),
            ),
        );
        $path = $this->dir.'/lti-rlid.imscc';
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path, \ZipArchive::CREATE) === true);
        LessonsCartridge::writeZip($l, $zip, array('tsugi_lms' => 'generic'));
        $zip->close();

        $pkg = Package::open($path);
        try {
            $byExportId = array();
            foreach ( $pkg->modules[0]['items'] as $item ) {
                $byExportId[(string) $item['identifier']] = $item;
            }
            $this->assertArrayHasKey('dj4e_install', $byExportId);
            $this->assertArrayHasKey('py4e_colon_install', $byExportId);

            $actions = array();
            $lessonsByRes = array();
            foreach ( $pkg->importableResources() as $res ) {
                $id = (string) ($res['identifier'] ?? '');
                $kind = Fingerprint::localKind((string) ($res['type'] ?? ''), (string) ($res['href'] ?? ''));
                $made = $this->materializeKind($pkg, $res, $kind);
                $actions[$id] = Matcher::NEW;
                $lessonsByRes[$id] = $made['lesson'];
            }
            $session = new Session(11, 4);
            $ref = new \ReflectionMethod(Importer::class, 'buildLessonsModules');
            $modules = $ref->invoke(null, $pkg, $session, $actions, $lessonsByRes);
            $imported = array();
            foreach ( $modules[0]['items'] as $item ) {
                $imported[$item['resource_link_id']] = $item;
            }
            $this->assertSame('lti', $imported['dj4e_install']['type']);
            $this->assertSame('Auto-grader: Installing Django', $imported['dj4e_install']['title']);
            $this->assertSame('lti', $imported['py4e:install']['type']);
            $this->assertSame('Tool: Colon key', $imported['py4e:install']['title']);
            $this->assertArrayNotHasKey('content_id', $imported['dj4e_install']);
        } finally {
            $pkg->close();
        }
    }

    public function testManifestCartridgeKeepsVideoUrlAndTarget() {
        $l = (object) array(
            'lessons' => (object) array(
                'title' => 'Course',
                'modules' => array(
                    (object) array(
                        'title' => 'Week 1',
                        'anchor' => 'w1',
                        'items' => array(
                            (object) array(
                                'type' => 'web_link',
                                'subtype' => 'video',
                                'title' => 'Modal clip',
                                'href' => 'https://video.example/embed/modal',
                                'target' => 'modal',
                            ),
                            (object) array(
                                'type' => 'web_link',
                                'subtype' => 'video',
                                'title' => 'Inline clip',
                                'href' => 'https://video.example/embed/inline',
                                'target' => 'embed',
                            ),
                            (object) array(
                                'type' => 'web_link',
                                'subtype' => 'video',
                                'title' => 'New page clip',
                                'href' => 'https://video.example/embed/page',
                                'target' => '_blank',
                            ),
                        ),
                    ),
                ),
            ),
        );
        $byHref = $this->roundTripLessons($l, 'manifest');
        $this->assertSame('modal', $byHref['https://video.example/embed/modal']['target']);
        $this->assertSame('embed', $byHref['https://video.example/embed/inline']['target']);
        $this->assertSame('_blank', $byHref['https://video.example/embed/page']['target']);
    }

    public function testFileCartridgeKeepsVideoUrlAndTarget() {
        $l = (object) array(
            'lessons' => (object) array(
                'title' => 'Course',
                'modules' => array(
                    (object) array(
                        'title' => 'Legacy videos',
                        'anchor' => 'legacy',
                        'videos' => array(
                            (object) array(
                                'title' => 'Modal lecture',
                                'href' => 'https://video.example/embed/legacy',
                                'target' => 'modal',
                            ),
                        ),
                    ),
                    (object) array(
                        'title' => 'File items',
                        'anchor' => 'items',
                        'items' => array(
                            (object) array(
                                'type' => 'video',
                                'title' => 'Inline lecture',
                                'href' => 'https://video.example/embed/items',
                                'target' => 'embed',
                            ),
                        ),
                    ),
                ),
            ),
        );
        $byHref = $this->roundTripLessons($l, 'file');
        $this->assertSame('modal', $byHref['https://video.example/embed/legacy']['target']);
        $this->assertSame('embed', $byHref['https://video.example/embed/items']['target']);
    }

    public function testImportReadsQuizResourceLinkIdFromLom() {
        $l = (object) array(
            'lessons' => (object) array(
                'title' => 'Course',
                'modules' => array(
                    (object) array(
                        'title' => 'Week 1',
                        'anchor' => 'w1',
                        'items' => array(
                            (object) array(
                                'type' => 'quiz',
                                'title' => 'Week 1 Quiz',
                                'quiz_id' => 7,
                            ),
                        ),
                    ),
                ),
            ),
        );
        $path = $this->dir.'/quiz-rlid.imscc';
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path, \ZipArchive::CREATE) === true);
        LessonsCartridge::writeZip($l, $zip, array(
            'tsugi_lms' => 'generic',
            'load_quiz' => function ($id) {
                $quiz = SampleQuiz1::build($id);
                $quiz->link_key = 'quiz1_k0123456789abcdef';
                return $quiz;
            },
        ));
        $zip->close();

        $pkg = Package::open($path);
        try {
            $this->assertSame('quiz1_k0123456789abcdef', $pkg->modules[0]['items'][0]['resource_link_id']);
            $this->assertSame('quiz1_k0123456789abcdef', $pkg->modules[0]['items'][0]['identifier']);
            $quizRes = null;
            foreach ( $pkg->importableResources() as $res ) {
                if ( (string) ($res['item_identifier'] ?? '') === 'quiz1_k0123456789abcdef' ) {
                    $quizRes = $res;
                    break;
                }
            }
            $this->assertNotNull($quizRes);
            $ref = new \ReflectionMethod(Importer::class, 'quizLinkKeyFromResource');
            $this->assertSame('quiz1_k0123456789abcdef', $ref->invoke(null, $quizRes));
        } finally {
            $pkg->close();
        }
    }

    /**
     * @param string $title
     * @param string|null $description
     * @return string
     */
    private function writeLessonCartridge($title, $description) {
        $module = (object) array(
            'title' => $title,
            'anchor' => 'w1',
            'items' => array(
                (object) array(
                    'type' => 'web_link',
                    'subtype' => 'reference',
                    'title' => 'Docs',
                    'href' => 'https://example.com/',
                ),
            ),
        );
        if ( $description !== null ) {
            $module->description = $description;
        }
        $l = (object) array(
            'lessons' => (object) array(
                'title' => 'Course',
                'modules' => array($module),
            ),
        );
        $path = $this->dir.'/lesson.imscc';
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path, \ZipArchive::CREATE) === true);
        LessonsCartridge::writeZip($l, $zip, array('tsugi_lms' => 'generic'));
        $zip->close();
        return $path;
    }

    /**
     * Export the way course copy does, then import the web links the way a manifest course does.
     *
     * @param object $l
     * @param string $kind manifest or file
     * @return array<string, array<string, mixed>> href => lesson item
     */
    private function roundTripLessons($l, $kind) {
        $path = $this->dir.'/'.$kind.'-videos.imscc';
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($path, \ZipArchive::CREATE) === true);
        if ( $kind === 'file' ) {
            LessonsLegacyExport::writeZip($l, $zip, array('tsugi_lms' => 'tsugi', 'title' => 'Course import'));
        } else {
            LessonsCartridge::writeZip($l, $zip, array('tsugi_lms' => 'tsugi'));
        }
        $zip->close();

        $pkg = Package::open($path);
        try {
            $modules = $this->importMaterializedModules($pkg);
        } finally {
            $pkg->close();
        }
        $byHref = array();
        foreach ( $modules as $module ) {
            foreach ( $module['items'] as $item ) {
                if ( isset($item['href']) && is_string($item['href']) ) {
                    $byHref[$item['href']] = $item;
                }
            }
        }
        return $byHref;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function importMaterializedModules(Package $pkg) {
        $actions = array();
        $lessonsByRes = array();
        $claimed = array();
        $fileHrefToLocal = array();
        $materialize = new \ReflectionMethod(Importer::class, 'materialize');
        foreach ( $pkg->importableResources() as $res ) {
            $id = (string) ($res['identifier'] ?? '');
            $kind = Fingerprint::localKind((string) ($res['type'] ?? ''), (string) ($res['href'] ?? ''));
            $made = $materialize->invokeArgs(null, array($pkg, $res, $kind, 0, 0, $fileHrefToLocal, &$claimed, false));
            $actions[$id] = Matcher::NEW;
            if ( is_array($made['lesson'] ?? null) ) {
                $lessonsByRes[$id] = $made['lesson'];
            }
        }
        $session = new Session(10, 3);
        $build = new \ReflectionMethod(Importer::class, 'buildLessonsModules');
        return $build->invoke(null, $pkg, $session, $actions, $lessonsByRes);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function importModules(Package $pkg) {
        $actions = array();
        $lessonsByRes = array();
        foreach ( $pkg->importableResources() as $res ) {
            $id = (string) ($res['identifier'] ?? '');
            $actions[$id] = Matcher::NEW;
            $lessonsByRes[$id] = array(
                'type' => 'web_link',
                'title' => (string) ($res['title'] ?? ''),
                'href' => (string) ($res['href'] ?? ''),
            );
        }
        $session = new Session(10, 3);
        $ref = new \ReflectionMethod(Importer::class, 'buildLessonsModules');
        return $ref->invoke(null, $pkg, $session, $actions, $lessonsByRes);
    }

    /**
     * @param array<string, mixed> $res
     * @return array{local_kind:string,local_id:?int,local_key:?string,lesson:?array}
     */
    private function materializeWebLink(Package $pkg, array $res) {
        return $this->materializeKind($pkg, $res, 'web_link');
    }

    /**
     * @param array<string, mixed> $res
     * @param string $kind
     * @return array{local_kind:string,local_id:?int,local_key:?string,lesson:?array}
     */
    private function materializeKind(Package $pkg, array $res, $kind) {
        $ref = new \ReflectionMethod(Importer::class, 'materialize');
        $claimed = array();
        return $ref->invokeArgs(null, array($pkg, $res, $kind, 0, 0, array(), &$claimed, false));
    }
}
