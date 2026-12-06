<?php

require_once "src/Core/I18N.php";
require_once "include/setup_i18n.php";
require_once "src/Services/Lessons/JsonCatalog.php";
require_once "src/Services/Lessons/LessonsService.php";
require_once "src/Config/ConfigInfo.php";

use Tsugi\Services\Lessons\JsonCatalog;
use Tsugi\Services\Lessons\LessonsService;

class JsonCatalogTest extends \PHPUnit\Framework\TestCase
{
    private $originalCFG;

    protected function setUp(): void
    {
        global $CFG;
        $this->originalCFG = $CFG;
        $CFG = new \Tsugi\Config\ConfigInfo(basename(__FILE__), 'http://localhost');
        $CFG->wwwroot = 'http://localhost';
    }

    protected function tearDown(): void
    {
        global $CFG;
        $CFG = $this->originalCFG;
    }

    public function testParseWalksItemsInOrderAndIgnoresExtensions() {
        $parsed = JsonCatalog::parse($this->sampleCatalog());
        $this->assertTrue($parsed['ok']);
        $this->assertSame('Python for Everybody', $parsed['title']);
        $this->assertSame('Python programming lecture videos', $parsed['description']);
        $this->assertSame('https://video.example.com/py4e/', $parsed['home_page_url']);
        $this->assertSame(array('ok', 'title', 'items', 'description', 'home_page_url'), array_keys($parsed));
        $this->assertCount(2, $parsed['items']);

        $this->assertSame('https://video.example.com/py4e/intro', $parsed['items'][0]['url']);
        $this->assertSame('Introduction to Python', $parsed['items'][0]['title']);
        $this->assertSame('An introduction to programming.', $parsed['items'][0]['content_text']);
        $this->assertSame(array('id', 'url', 'title', 'content_text'), array_keys($parsed['items'][0]));
        $this->assertArrayNotHasKey('image', $parsed['items'][0]);
        $this->assertArrayNotHasKey('tags', $parsed['items'][0]);
        $this->assertArrayNotHasKey('_example', $parsed['items'][0]);
        $this->assertArrayNotHasKey('_tsugi', $parsed['items'][0]);

        $this->assertSame('https://video.example.com/py4e/expressions', $parsed['items'][1]['url']);
        $this->assertSame('', $parsed['items'][1]['content_text']);
    }

    public function testChosenItemUrlIsTheLessonVideoUrl() {
        $parsed = JsonCatalog::parse($this->sampleCatalog());
        $chosen = $parsed['items'][0];
        $item = (object) array(
            'type' => 'web_link',
            'subtype' => 'video',
            'title' => $chosen['title'],
            'href' => $chosen['url'],
            'youtube' => 'abc123',
            'kaltura_id' => '1_rivimz4s',
        );
        $this->assertSame('https://video.example.com/py4e/intro', LessonsService::plainVideoUrl($item));
    }

    public function testEmptyItemListIsACatalog() {
        $parsed = JsonCatalog::parse(json_encode(array(
            'version' => JsonCatalog::FEED_VERSION,
            'title' => 'Empty',
            'items' => array(),
        )));
        $this->assertTrue($parsed['ok']);
        $this->assertSame(array(), $parsed['items']);
        $this->assertArrayNotHasKey('description', $parsed);
    }

    public function testSkipsItemsThatCannotBeChosen() {
        $parsed = JsonCatalog::parse(json_encode(array(
            'version' => JsonCatalog::FEED_VERSION,
            'title' => 'Mixed',
            'items' => array(
                array(
                    'id' => 'relative',
                    'url' => '/intro',
                    'title' => 'Relative',
                    'content_text' => 'no',
                ),
                array(
                    'id' => 'https://video.example.com/ok',
                    'url' => 'https://video.example.com/ok',
                    'title' => 'Okay',
                    'content_text' => '',
                    'date_published' => '2020-01-01T00:00:00Z',
                    '_tsugi' => array('launch' => 'secret'),
                ),
                array(
                    'id' => 'missing-text',
                    'url' => 'https://video.example.com/missing',
                    'title' => 'Missing description',
                ),
            ),
        )));
        $this->assertTrue($parsed['ok']);
        $this->assertCount(1, $parsed['items']);
        $this->assertSame('https://video.example.com/ok', $parsed['items'][0]['url']);
        $this->assertArrayNotHasKey('date_published', $parsed['items'][0]);
        $this->assertArrayNotHasKey('_tsugi', $parsed['items'][0]);
    }

    public function testRejectsADocumentThatIsNotACatalog() {
        $this->assertSame(
            'That is not a JSON Catalog.',
            JsonCatalog::parse('not json')['error']
        );
        $this->assertSame(
            'That catalog is not JSON Feed 1.1.',
            JsonCatalog::parse(json_encode(array(
                'version' => 'https://jsonfeed.org/version/1',
                'title' => 'Old',
                'items' => array(),
            )))['error']
        );
        $this->assertSame(
            'That catalog has no title.',
            JsonCatalog::parse(json_encode(array(
                'version' => JsonCatalog::FEED_VERSION,
                'title' => '   ',
                'items' => array(),
            )))['error']
        );
        $this->assertSame(
            'That catalog has no item list.',
            JsonCatalog::parse(json_encode(array(
                'version' => JsonCatalog::FEED_VERSION,
                'title' => 'No items',
            )))['error']
        );
        $this->assertSame(
            'That catalog has no items that can be chosen.',
            JsonCatalog::parse(json_encode(array(
                'version' => JsonCatalog::FEED_VERSION,
                'title' => 'Broken',
                'items' => array(array('title' => 'Only a title')),
            )))['error']
        );
    }

    public function testCourseCatalogListIsLinesOfUrls() {
        $parsed = JsonCatalog::urlsFromText("\nhttps://video.example.com/py4e/catalog.json\n\nhttps://video.example.com/py4e/catalog.json\nhttp://localhost:8888/tsugi-video/watch/DJ4E/catalog.json\n");
        $this->assertTrue($parsed['ok']);
        $this->assertSame(array(
            'https://video.example.com/py4e/catalog.json',
            'http://localhost:8888/tsugi-video/watch/DJ4E/catalog.json',
        ), $parsed['urls']);

        $bad = JsonCatalog::urlsFromText("https://video.example.com/ok.json\nfile:///etc/passwd\n");
        $this->assertSame('Line 2: That catalog URL must be http or https.', $bad['error']);

        $kept = JsonCatalog::keepStoredCatalogs(
            array(
                'title' => 'Course',
                'catalogs' => array('https://other.example/catalog.json'),
            ),
            array('http://localhost:8888/tsugi-video/watch/DJ4E/catalog.json')
        );
        $this->assertSame(
            array(array(
                'name' => 'http://localhost:8888/tsugi-video/watch/DJ4E/catalog.json',
                'url' => 'http://localhost:8888/tsugi-video/watch/DJ4E/catalog.json',
            )),
            $kept['catalogs']
        );

        $named = JsonCatalog::keepStoredCatalogs(
            array('title' => 'Course', 'catalogs' => array('https://other.example/catalog.json')),
            array(array(
                'name' => 'DJ4E',
                'url' => 'http://localhost:8888/tsugi-video/watch/DJ4E/catalog.json',
            ))
        );
        $this->assertSame(
            array(array(
                'name' => 'DJ4E',
                'url' => 'http://localhost:8888/tsugi-video/watch/DJ4E/catalog.json',
            )),
            $named['catalogs']
        );

        $cleared = JsonCatalog::keepStoredCatalogs(
            array('title' => 'Course', 'catalogs' => array('https://other.example/catalog.json')),
            null
        );
        $this->assertArrayNotHasKey('catalogs', $cleared);
    }

    public function testNamedCatalogListKeepsNameAndUrl() {
        $stored = array(
            'http://localhost:8888/tsugi-video/watch/DJ4E/catalog.json',
            array('name' => 'PY4E', 'url' => 'https://video.example.com/py4e/catalog.json'),
            array('name' => 'Again', 'url' => 'https://video.example.com/py4e/catalog.json'),
        );
        $this->assertSame(array(
            array(
                'name' => 'http://localhost:8888/tsugi-video/watch/DJ4E/catalog.json',
                'url' => 'http://localhost:8888/tsugi-video/watch/DJ4E/catalog.json',
            ),
            array(
                'name' => 'PY4E',
                'url' => 'https://video.example.com/py4e/catalog.json',
            ),
        ), JsonCatalog::entriesFromDocument($stored));

        $added = JsonCatalog::apply($stored, array(
            'catalog_action' => 'save',
            'catalog_index' => '',
            'name' => 'Office Hours',
            'url' => 'https://video.example.com/hours/catalog.json',
        ));
        $this->assertCount(3, $added);
        $this->assertSame('Office Hours', $added[2]['name']);

        $renamed = JsonCatalog::apply($added, array(
            'catalog_action' => 'save',
            'catalog_index' => '1',
            'name' => 'Python',
            'url' => 'https://video.example.com/py4e/catalog.json',
        ));
        $this->assertSame('Python', $renamed[1]['name']);

        try {
            JsonCatalog::apply($renamed, array(
                'catalog_action' => 'save',
                'catalog_index' => '',
                'name' => 'Copy',
                'url' => 'https://video.example.com/py4e/catalog.json',
            ));
            $this->fail('A duplicate catalog URL should be rejected.');
        } catch ( \InvalidArgumentException $e ) {
            $this->assertSame('That catalog URL is already in the list.', $e->getMessage());
        }

        $moved = JsonCatalog::apply($renamed, array(
            'catalog_action' => 'move',
            'move_dir' => 'up',
            'catalog_index' => '2',
        ));
        $this->assertSame('Office Hours', $moved[1]['name']);

        $deleted = JsonCatalog::apply($moved, array(
            'catalog_action' => 'delete',
            'catalog_index' => '0',
        ));
        $this->assertCount(2, $deleted);
        $this->assertSame('Office Hours', $deleted[0]['name']);
    }

    public function testRejectsCatalogUrlsThatMustNotBeFetched() {
        $this->assertSame('Enter a catalog URL.', JsonCatalog::fetch('   ')['error']);
        $this->assertSame(
            'That catalog URL must be http or https.',
            JsonCatalog::fetch('file:///etc/passwd')['error']
        );
        $this->assertSame(
            'That catalog URL must be http or https.',
            JsonCatalog::fetch('http://user:pass@localhost/catalog.json')['error']
        );
        $this->assertSame(
            'That catalog address is not allowed.',
            JsonCatalog::fetch('http://169.254.169.254/latest/meta-data/')['error']
        );
        $this->assertSame(
            'That catalog address is not allowed.',
            JsonCatalog::fetch('http://[::ffff:169.254.169.254]/latest/')['error']
        );
        foreach ( array(
            'http://127.0.0.1/catalog.json',
            'http://2130706433/catalog.json',
            'http://134744072/catalog.json',
            'http://0177.0.0.1/catalog.json',
            'http://127.1/catalog.json',
            'http://01200000001/catalog.json',
            'http://017700000001/catalog.json',
            'http://00/catalog.json',
            'http://10.1.2.3/catalog.json',
            'http://172.16.5.5/catalog.json',
            'http://192.168.1.1/catalog.json',
            'http://100.64.0.1/catalog.json',
            'http://192.0.2.1/catalog.json',
            'http://198.18.0.1/catalog.json',
            'http://203.0.113.1/catalog.json',
            'http://224.0.0.1/catalog.json',
            'http://[::1]/catalog.json',
            'http://[fc00::1]/catalog.json',
            'http://[fd00::1]/catalog.json',
            'http://[fe80::1]/catalog.json',
            'http://[ff02::1]/catalog.json',
            'http://[100::1]/catalog.json',
            'http://[::ffff:127.0.0.1]/catalog.json',
            'http://[::ffff:10.0.0.1]/catalog.json',
            'http://localhost/catalog.json',
        ) as $blocked ) {
            $this->assertSame(
                'That catalog address is not allowed.',
                JsonCatalog::fetch($blocked)['error'],
                $blocked
            );
        }
        $this->assertSame(
            'That catalog address is not allowed.',
            JsonCatalog::fetch('http://4294967296/catalog.json')['error']
        );
    }

    public function testDemoLoginAllowsLoopbackAndPrivateCatalogs() {
        global $CFG;
        $approved = new \ReflectionMethod(JsonCatalog::class, 'approvedForFetch');
        $CFG->qa_demo_login = true;
        $loop = $approved->invoke(null, 'http://127.0.0.1/catalog.json');
        $this->assertNull($loop['error']);
        $this->assertSame(array('127.0.0.1'), $loop['ips']);
        $this->assertNull($approved->invoke(null, 'http://10.1.2.3/catalog.json')['error']);
        $this->assertNull($approved->invoke(null, 'http://192.168.1.1/catalog.json')['error']);
        $this->assertNull($approved->invoke(null, 'http://[::1]/catalog.json')['error']);
        $this->assertSame(
            'That catalog address is not allowed.',
            $approved->invoke(null, 'http://169.254.169.254/latest/')['error']
        );
        $this->assertSame(
            'That catalog address is not allowed.',
            $approved->invoke(null, 'http://100.64.0.1/catalog.json')['error']
        );
        $this->assertSame(
            'That catalog address is not allowed.',
            $approved->invoke(null, 'http://224.0.0.1/catalog.json')['error']
        );
        $this->assertNull($approved->invoke(null, 'http://8.8.8.8/catalog.json')['error']);
        $this->assertTrue(\Tsugi\Util\Net::isDangerousAddress('127.0.0.1'));
        $this->assertTrue(\Tsugi\Util\Net::isDangerousAddress('10.1.2.3'));
        $this->assertSame(
            'That catalog address is not allowed.',
            JsonCatalog::fetch('http://01200000001/catalog.json')['error']
        );
        $this->assertSame(
            'That catalog address is not allowed.',
            JsonCatalog::fetch('http://0177.0.0.1/catalog.json')['error']
        );

        $CFG->qa_demo_login = false;
        $this->assertSame(
            'That catalog address is not allowed.',
            $approved->invoke(null, 'http://127.0.0.1/catalog.json')['error']
        );
        $this->assertSame(
            'That catalog address is not allowed.',
            $approved->invoke(null, 'http://10.1.2.3/catalog.json')['error']
        );
        $CFG->qa_demo_login = 'true';
        $this->assertSame(
            'That catalog address is not allowed.',
            $approved->invoke(null, 'http://127.0.0.1/catalog.json')['error']
        );
    }

    public function testFetchReadsStaticAndDynamicCatalogs() {
        global $CFG;
        $CFG->qa_demo_login = true;
        $dir = sys_get_temp_dir().'/tsugi-json-catalog-'.bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir.'/catalog.json', $this->sampleCatalog());
        file_put_contents($dir.'/router.php', <<<'PHP'
<?php
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
if ($uri === '/go') {
    header('Location: /catalog.json', true, 302);
    return true;
}
if ($uri === '/feed/catalog' && !isset($_GET['format'])) {
    header('Location: ?format=json', true, 302);
    return true;
}
if ($uri === '/feed/catalog') {
    header('Content-Type: application/feed+json; charset=utf-8');
    readfile(__DIR__.'/catalog.json');
    return true;
}
if ($uri === '/dynamic') {
    header('Content-Type: application/feed+json; charset=utf-8');
    readfile(__DIR__.'/catalog.json');
    return true;
}
if ($uri === '/meta') {
    header('Location: http://169.254.169.254/latest/meta-data/', true, 302);
    return true;
}
if ($uri === '/passwd') {
    header('Location: file:///etc/passwd', true, 302);
    return true;
}
if ($uri === '/loop') {
    header('Location: /loop', true, 302);
    return true;
}
return false;
PHP
        );
        $server = $this->startServer($dir);
        try {
            $base = 'http://127.0.0.1:'.$server['port'];
            $static = JsonCatalog::fetch($base.'/catalog.json');
            $this->assertTrue($static['ok'], $static['error'] ?? '');
            $this->assertSame('https://video.example.com/py4e/intro', $static['items'][0]['url']);
            $this->assertNotSame($base.'/catalog.json', $static['items'][0]['url']);

            $dynamic = JsonCatalog::fetch($base.'/dynamic');
            $this->assertTrue($dynamic['ok'], $dynamic['error'] ?? '');
            $this->assertSame('Variables and Expressions', $dynamic['items'][1]['title']);

            $redirected = JsonCatalog::fetch($base.'/go');
            $this->assertTrue($redirected['ok'], $redirected['error'] ?? '');
            $this->assertSame('Introduction to Python', $redirected['items'][0]['title']);

            $query = JsonCatalog::fetch($base.'/feed/catalog');
            $this->assertTrue($query['ok'], $query['error'] ?? '');
            $this->assertSame('Introduction to Python', $query['items'][0]['title']);

            $this->assertSame(
                'That catalog address is not allowed.',
                JsonCatalog::fetch($base.'/meta')['error']
            );
            $this->assertSame(
                'That catalog URL must be http or https.',
                JsonCatalog::fetch($base.'/passwd')['error']
            );
            $this->assertSame(
                'That catalog redirected too many times.',
                JsonCatalog::fetch($base.'/loop')['error']
            );
        } finally {
            $this->stopServer($server);
            $this->removeTree($dir);
        }
    }

    public function testLongCatalogNameIsCutOnAUtf8Boundary() {
        $name = str_repeat('a', 199)."\xC3\xA9";
        $entries = JsonCatalog::entriesFromDocument(array(array(
            'name' => $name,
            'url' => 'https://video.example.com/catalog/PY4E',
        )));
        $this->assertSame(str_repeat('a', 199), $entries[0]['name']);
        $this->assertLessThanOrEqual(200, strlen($entries[0]['name']));
        $this->assertSame(1, preg_match('//u', $entries[0]['name']));
    }

    public function testMergeKeepsExistingCatalogOnDuplicateUrl() {
        $existing = array(
            array('name' => 'Local PY4E', 'url' => 'https://video.example.com/catalog/PY4E'),
            array('name' => 'PG4E', 'url' => 'https://video.example.com/catalog/PG4E'),
        );
        $incoming = array(
            array('name' => 'Imported PY4E', 'url' => 'https://video.example.com/catalog/PY4E'),
            array('name' => 'DJ4E', 'url' => 'https://video.example.com/catalog/DJ4E?x=1&y=2'),
        );
        $merged = JsonCatalog::mergeEntries($existing, $incoming);
        $this->assertSame('Local PY4E', $merged[0]['name']);
        $this->assertSame('https://video.example.com/catalog/PY4E', $merged[0]['url']);
        $this->assertSame('PG4E', $merged[1]['name']);
        $this->assertSame('DJ4E', $merged[2]['name']);
        $this->assertSame('https://video.example.com/catalog/DJ4E?x=1&y=2', $merged[2]['url']);
    }

    private function sampleCatalog() {
        return <<<'JSON'
{
    "version": "https://jsonfeed.org/version/1.1",
    "title": "Python for Everybody",
    "home_page_url": "https://video.example.com/py4e/",
    "description": "Python programming lecture videos",
    "date_published": "2020-01-01T00:00:00Z",
    "_tsugi": {"ignored": true},
    "items": [
        {
            "id": "https://video.example.com/py4e/intro",
            "url": "https://video.example.com/py4e/intro",
            "title": "Introduction to Python",
            "content_text": "An introduction to programming.",
            "image": "https://video.example.com/py4e/intro.jpg",
            "tags": ["introduction", "python"],
            "date_published": "2020-01-02T00:00:00Z",
            "_example": {"example_property": "example value"},
            "_tsugi": {"embed": "no"}
        },
        {
            "id": "https://video.example.com/py4e/expressions",
            "url": "https://video.example.com/py4e/expressions",
            "title": "Variables and Expressions",
            "content_text": ""
        }
    ]
}
JSON;
    }

    /**
     * @param string $dir
     * @return array{proc:resource, port:int, pipes:array<int, resource>}
     */
    private function startServer($dir) {
        $sock = stream_socket_server('tcp://127.0.0.1:0', $errno, $errstr);
        $this->assertNotFalse($sock, $errstr);
        $name = stream_socket_get_name($sock, false);
        fclose($sock);
        $port = (int) substr((string) strrchr((string) $name, ':'), 1);
        $pipes = array();
        $proc = proc_open(
            array(PHP_BINARY, '-S', '127.0.0.1:'.$port, '-t', $dir, $dir.'/router.php'),
            array(
                0 => array('pipe', 'r'),
                1 => array('file', $dir.'/stdout.log', 'a'),
                2 => array('file', $dir.'/stderr.log', 'a'),
            ),
            $pipes,
            $dir
        );
        $this->assertIsResource($proc);
        $ready = false;
        for ( $i = 0; $i < 50; $i++ ) {
            $fp = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
            if ( is_resource($fp) ) {
                fclose($fp);
                $ready = true;
                break;
            }
            usleep(50000);
        }
        $log = is_file($dir.'/stderr.log') ? (string) file_get_contents($dir.'/stderr.log') : $errstr;
        $this->assertTrue($ready, $log);
        return array('proc' => $proc, 'port' => $port, 'pipes' => $pipes);
    }

    /**
     * @param array{proc:resource, port:int, pipes:array<int, resource>} $server
     */
    private function stopServer($server) {
        foreach ( $server['pipes'] as $pipe ) {
            if ( is_resource($pipe) ) {
                fclose($pipe);
            }
        }
        proc_terminate($server['proc']);
        proc_close($server['proc']);
    }

    /**
     * @param string $dir
     */
    private function removeTree($dir) {
        if ( ! is_dir($dir) ) {
            return;
        }
        $items = scandir($dir);
        if ( ! is_array($items) ) {
            return;
        }
        foreach ( $items as $item ) {
            if ( $item === '.' || $item === '..' ) {
                continue;
            }
            $path = $dir.'/'.$item;
            if ( is_dir($path) ) {
                $this->removeTree($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }
}
