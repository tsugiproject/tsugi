<?php

use Tsugi\Core\LTIX;
use Tsugi\Services\Admin\AdminService;
use Tsugi\UI\Output;
use Tsugi\Core\AgenticBrowser;

/**
 * Observational agentic-browser detection and the once-per-session record.
 *
 * Detection is a soft header match against published operator docs. The
 * sparkle reads the current request. The user row is updated from the
 * request path, once per PHP session, not from login or launch accounting.
 */
class AgenticBrowserTest extends \PHPUnit\Framework\TestCase
{
    private $originalServer;
    private $originalCfg;
    private $originalPdox;
    private $originalSession;

    /** @var RecordingAgenticPDOX */
    private $pdo;

    protected function setUp(): void
    {
        global $CFG, $PDOX;

        $this->originalServer = $_SERVER;
        $this->originalCfg = $CFG ?? null;
        $this->originalPdox = $PDOX ?? null;
        $this->originalSession = isset($_SESSION) && is_array($_SESSION) ? $_SESSION : array();

        $CFG = new \Tsugi\Config\ConfigInfo(basename(__FILE__), 'http://localhost/tsugi');
        $CFG->dbprefix = 't_';
        $CFG->trust_forwarded_ip = false;
        $CFG->servicename = 'Test';

        unset($_SERVER['HTTP_SIGNATURE_AGENT'], $_SERVER['HTTP_USER_AGENT'], $_SERVER['REMOTE_ADDR']);
        unset($_SERVER['HTTP_SIGNATURE'], $_SERVER['HTTP_SIGNATURE_INPUT']);
        unset($_COOKIE[AgenticBrowser::AGENTIC_FAKE_COOKIE]);

        $this->pdo = new RecordingAgenticPDOX();
        $PDOX = $this->pdo;
        $_SESSION = array();
        AgenticBrowser::resetAgenticBrowserDetection();
    }

    protected function tearDown(): void
    {
        global $CFG, $PDOX;

        $_SERVER = $this->originalServer;
        $CFG = $this->originalCfg;
        $PDOX = $this->originalPdox;
        $_SESSION = $this->originalSession;
        unset($_COOKIE[AgenticBrowser::AGENTIC_FAKE_COOKIE]);
        AgenticBrowser::resetAgenticBrowserDetection();
    }

    public function testFakeCookieCountsAsAnAgenticBrowser()
    {
        $this->present(null, 'Mozilla/5.0 Chrome/131.0.0.0');
        $_COOKIE[AgenticBrowser::AGENTIC_FAKE_COOKIE] = 'true';
        AgenticBrowser::resetAgenticBrowserDetection();

        $found = AgenticBrowser::detectAgenticBrowser();
        $this->assertSame(array(
            'agent' => 'Fake Agentic Browser',
            'identifier' => 'x-tsugi-fake-agentic',
            'source' => 'cookie',
            'verified' => false,
            'certainty' => 'sure',
        ), $found);
        $this->assertTrue(AgenticBrowser::fakeAgenticCookieEnabled());

        $jewel = Output::agenticBrowserJewel();
        $this->assertStringContainsString('Agentic browser detected', $jewel);

        LTIX::noteLoggedIn(array('user_id' => 7));
        $login = $this->userUpdates();
        $this->assertCount(1, $login);
        $this->assertStringNotContainsString('agentic_', $login[0][0]);

        $_SESSION['id'] = 7;
        AgenticBrowser::noteSession();
        $user = $this->userUpdates();
        $this->assertCount(2, $user);
        $stored = json_decode($user[1][1][':AGENTIC_JSON'], true);
        $this->assertSame('Fake Agentic Browser', $stored['agent']);
        $this->assertSame('cookie', $stored['source']);
        $this->assertSame('sure', $stored['certainty']);
        AgenticBrowser::noteSession();
        $this->assertCount(2, $this->userUpdates());
    }

    public function testLikelyMatchIsUsedAndSureMatchStaysStrict()
    {
        $this->present('"https://chatgpt.com"', 'Mozilla/5.0 Chrome/131.0.0.0');
        $likely = AgenticBrowser::likelyAgenticBrowser();
        $this->assertIsArray($likely);
        $this->assertSame('ChatGPT', $likely['agent']);
        $this->assertSame('educated-guess', $likely['certainty']);
        $this->assertSame($likely, AgenticBrowser::detectAgenticBrowser());
        $this->assertFalse(AgenticBrowser::sureAgenticBrowser());

        $this->present(null, 'Mozilla/5.0 Chrome/131.0.0.0');
        $_COOKIE[AgenticBrowser::AGENTIC_FAKE_COOKIE] = 'true';
        AgenticBrowser::resetAgenticBrowserDetection();
        $pretend = AgenticBrowser::likelyAgenticBrowser();
        $this->assertIsArray($pretend);
        $this->assertSame('sure', $pretend['certainty']);
        $this->assertSame($pretend, AgenticBrowser::sureAgenticBrowser());
    }

    public function testFakeCookieIsHonoredOutsideLocalhost()
    {
        global $CFG;
        $CFG->wwwroot = 'https://lti.example.edu/tsugi';
        $this->present('"https://chatgpt.com"', 'Mozilla/5.0 Chrome/131.0.0.0');
        $_COOKIE[AgenticBrowser::AGENTIC_FAKE_COOKIE] = 'true';
        AgenticBrowser::resetAgenticBrowserDetection();

        $this->assertTrue(AgenticBrowser::fakeAgenticCookieEnabled());
        $found = AgenticBrowser::detectAgenticBrowser();
        $this->assertIsArray($found);
        $this->assertSame('Fake Agentic Browser', $found['agent']);
        $this->assertSame('cookie', $found['source']);
        $this->assertSame('sure', $found['certainty']);
    }

    public function testAvatarBadgeKeepsAGreaterThanInsideAlt()
    {
        global $CFG;
        $CFG->wwwroot = 'http://localhost/tsugi';
        $this->present('"https://chatgpt.com"', 'Mozilla/5.0 Chrome/131.0.0.0');

        $set = new \Tsugi\UI\MenuSet();
        $set->setHome('Tsugi', 'http://localhost/tsugi/');
        $menu = new \Tsugi\UI\Menu();
        $menu->addLink('Logout', 'http://localhost/tsugi/logout');
        $set->addRight('<img src="https://example.test/a.png" alt="A > B" style="height: 2em; width: 2em;"/>', $menu);

        $html = (new Output())->menuNav($set);
        $this->assertStringContainsString('alt="A > B"', $html);
        $this->assertStringContainsString('tsugi-avatar-badge-wrap', $html);
        $this->assertDoesNotMatchRegularExpression('/alt="A <span/', $html);
    }

    public function testNestedToolMenuImageDoesNotGetABadge()
    {
        global $CFG;
        $CFG->wwwroot = 'http://localhost/tsugi';
        $this->present('"https://chatgpt.com"', 'Mozilla/5.0 Chrome/131.0.0.0');

        $set = new \Tsugi\UI\MenuSet();
        $set->setHome('Course', 'http://localhost/tsugi/courses/1/home');
        $child = new \Tsugi\UI\Menu();
        $child->addLink('Logout', 'http://localhost/tsugi/logout');
        $parent = new \Tsugi\UI\Menu();
        $parent->addLink('<img src="https://example.test/a.png" alt="Nested" />', $child);
        $set->addRight('More', $parent);

        $html = (new Output())->menuNav($set, true);
        $this->assertStringNotContainsString('tsugi-agentic-browser', $html);
        $this->assertStringNotContainsString('tsugi-avatar-badge-wrap', $html);
    }

    public function testFakeCookieMustBeTheStringTrue()
    {
        foreach ( array('false', '1', 'TRUE', 'yes', '') as $value ) {
            $_COOKIE[AgenticBrowser::AGENTIC_FAKE_COOKIE] = $value;
            $this->present(null, 'Mozilla/5.0 Chrome/131.0.0.0');
            $this->assertFalse(AgenticBrowser::detectAgenticBrowser(), $value);
        }
        unset($_COOKIE[AgenticBrowser::AGENTIC_FAKE_COOKIE]);
        $this->present(null, 'Mozilla/5.0 Chrome/131.0.0.0');
        $this->assertFalse(AgenticBrowser::detectAgenticBrowser());
    }

    public function testOrdinaryBrowsersAreNotAgentic()
    {
        $agents = array(
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:133.0) Gecko/20100101 Firefox/133.0',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Safari/605.1.15',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0',
            'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 NVDA/2024.1',
            'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/131.0.0.0 Safari/537.36',
            'Mozilla/5.0 (compatible; Playwright/1.49; +https://playwright.dev)',
            'Mozilla/5.0 (compatible; Selenium/4.0)',
        );
        foreach ( $agents as $ua ) {
            $this->present(null, $ua);
            $this->assertFalse(AgenticBrowser::detectAgenticBrowser(), $ua);
        }
    }

    public function testCrawlersAndUserFetchersAreNotAgenticBrowsers()
    {
        $agents = array(
            'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; GPTBot/1.4; +https://openai.com/gptbot',
            'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36; compatible; OAI-SearchBot/1.4; +https://openai.com/searchbot',
            'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot',
            'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)',
            'Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)',
            'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ClaudeBot/1.0; +https://www.anthropic.com',
            'CCBot/2.0 (https://commoncrawl.org/faq/)',
            'Mozilla/5.0 (Linux; Android 6.0.1; Nexus 5X) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36 (compatible; Google-InspectionTool/1.0)',
            'Mozilla/5.0 (compatible; PerplexityBot/1.0; +https://perplexity.ai/perplexitybot)',
            'Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Perplexity-User/1.0; +https://perplexity.ai/perplexity-user)',
        );
        foreach ( $agents as $ua ) {
            $this->present(null, $ua);
            $this->assertFalse(AgenticBrowser::detectAgenticBrowser(), $ua);
        }
    }

    public function testChatGptCloudBrowserSignatureIsSelfDeclared()
    {
        $signature = 'sig1=:'.str_repeat('a', 40).':';
        $this->present('"https://chatgpt.com"', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/138.0.0.0 Safari/537.36');
        $_SERVER['HTTP_SIGNATURE'] = $signature;
        $_SERVER['HTTP_SIGNATURE_INPUT'] = 'sig1=("@authority" "signature-agent");keyid="example";tag="web-bot-auth"';

        $found = AgenticBrowser::detectAgenticBrowser();
        $this->assertSame(array(
            'agent' => 'ChatGPT',
            'identifier' => 'https://chatgpt.com',
            'source' => 'signature-agent',
            'verified' => false,
            'certainty' => 'educated-guess',
        ), $found);
        $encoded = json_encode($found);
        $this->assertIsString($encoded);
        $this->assertStringNotContainsString($signature, $encoded);
        $this->assertStringNotContainsString('keyid', $encoded);
    }

    public function testGoogleAgentSignatureAndUserAgent()
    {
        $ua = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko; compatible; Google-Agent; +https://developers.google.com/crawling/docs/crawlers-fetchers/google-agent) Chrome/131.0.0.0 Safari/537.36';
        $this->present('g="https://agent.bot.goog"', $ua);
        $_SERVER['HTTP_SIGNATURE'] = 'g=:not-checked:';

        $this->assertSame(array(
            'agent' => 'Google-Agent',
            'identifier' => 'https://agent.bot.goog',
            'source' => 'signature-agent',
            'verified' => false,
            'certainty' => 'educated-guess',
        ), AgenticBrowser::detectAgenticBrowser());

        $this->present(null, $ua);
        $this->assertSame(array(
            'agent' => 'Google-Agent',
            'identifier' => 'Google-Agent',
            'source' => 'user-agent',
            'verified' => false,
            'certainty' => 'educated-guess',
        ), AgenticBrowser::detectAgenticBrowser());
    }

    public function testOtherDocumentedAgentBrowsers()
    {
        $signed = array(
            'https://www.browserbase.com' => 'Browserbase',
            'https://api.manus.im' => 'Manus',
            'https://muse.ai' => 'Muse',
            'https://www.kernel.sh' => 'Kernel',
            'https://api.anchorbrowser.io' => 'Anchor Browser',
            'https://agent.getonlane.com' => 'Lane',
            'https://cloudsurf.shopify.io' => 'Shopify Cloudsurf',
            'https://web-bot-auth.cloudflare-browser-rendering-085.workers.dev' => 'Cloudflare Browser Run',
        );
        foreach ( $signed as $origin => $agent ) {
            $this->present('sig1="'.$origin.'"', 'Mozilla/5.0 Chrome/131.0.0.0');
            $this->assertSame(array(
                'agent' => $agent,
                'identifier' => $origin,
                'source' => 'signature-agent',
                'verified' => false,
                'certainty' => 'educated-guess',
            ), AgenticBrowser::detectAgenticBrowser(), $origin);
        }

        $ua = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko; compatible; Claude-Agent/1.0) Chrome/154.0.0.0 Safari/537.36';
        $this->present(null, $ua);
        $this->assertSame(array(
            'agent' => 'Claude-Agent',
            'identifier' => 'Claude-Agent',
            'source' => 'user-agent',
            'verified' => false,
            'certainty' => 'educated-guess',
        ), AgenticBrowser::detectAgenticBrowser());

        $this->present('"https://browserbase.com"', 'Mozilla/5.0 Chrome/131.0.0.0');
        $this->assertFalse(AgenticBrowser::detectAgenticBrowser());
    }

    public function testMalformedAndUnknownSignaturesAreNotDetections()
    {
        $headers = array(
            '',
            'https://chatgpt.com',
            '"http://chatgpt.com"',
            '"https://chatgpt.com.evil.test"',
            '"https://evil.chatgpt.com"',
            '"https://notchatgpt.com"',
            '"https://user:pass@chatgpt.com"',
            '"https://chatgpt.com:443"',
            '"https://chatgpt.com/path"',
            '"not a url"',
            'sig1="https://example.com"',
        );
        foreach ( $headers as $header ) {
            $this->present($header, 'Mozilla/5.0 Chrome/131.0.0.0');
            $this->assertFalse(AgenticBrowser::detectAgenticBrowser(), $header);
        }
    }

    public function testSignatureHeadersAloneDoNotIdentifyABrowser()
    {
        $this->present(null, 'Mozilla/5.0 Chrome/131.0.0.0');
        $_SERVER['HTTP_SIGNATURE'] = 'sig1=:abcd:';
        $_SERVER['HTTP_SIGNATURE_INPUT'] = 'sig1=("@authority");tag="web-bot-auth"';
        $this->assertFalse(AgenticBrowser::detectAgenticBrowser());
    }

    public function testKnownOriginIsCanonicalAndCaseInsensitive()
    {
        $this->present('sig1="https://CHATGPT.com/"', null);
        $found = AgenticBrowser::detectAgenticBrowser();
        $this->assertIsArray($found);
        $this->assertSame('https://chatgpt.com', $found['identifier']);
        $this->assertFalse($found['verified']);
    }

    public function testDetectionIsMemoizedForTheRequest()
    {
        $this->present('"https://chatgpt.com"', null);
        $first = AgenticBrowser::detectAgenticBrowser();
        $_SERVER['HTTP_SIGNATURE_AGENT'] = '"https://agent.bot.goog"';
        $this->assertSame($first, AgenticBrowser::detectAgenticBrowser());

        AgenticBrowser::resetAgenticBrowserDetection();
        $second = AgenticBrowser::detectAgenticBrowser();
        $this->assertIsArray($second);
        $this->assertSame('Google-Agent', $second['agent']);
    }

    public function testDetectionDoesNotTouchTheDatabase()
    {
        global $PDOX;
        $PDOX = new ThrowingAgenticPDOX();
        $this->present('"https://chatgpt.com"', null);
        $this->assertIsArray(AgenticBrowser::detectAgenticBrowser());
        $this->assertStringContainsString('Agentic browser detected', Output::agenticBrowserJewel());
    }

    public function testNavigationJewelFollowsTheCurrentRequest()
    {
        global $CFG;
        $CFG->wwwroot = 'http://localhost/tsugi';

        $this->present(null, 'Mozilla/5.0 Chrome/131.0.0.0');
        $quiet = (new Output())->menuNav($this->siteMenu());
        $this->assertStringNotContainsString('tsugi-agentic-browser', $quiet);
        $this->assertSame('', Output::agenticBrowserJewel());

        $this->present('"https://chatgpt.com"', 'Mozilla/5.0 Chrome/131.0.0.0');
        $jewel = Output::agenticBrowserJewel();
        $this->assertStringContainsString('title="Agentic browser detected"', $jewel);
        $this->assertStringContainsString('aria-label="Agentic browser detected"', $jewel);
        $this->assertStringContainsString('role="img"', $jewel);
        $this->assertStringNotContainsString('href=', $jewel);
        $this->assertStringContainsString('#f5c518', Output::navbarAlignCss());
        $this->assertStringContainsString('tsugi-avatar-badge-wrap', Output::navbarAlignCss());

        $site = (new Output())->menuNav($this->siteMenu());
        $course = (new Output())->menuNav($this->courseMenu());
        $tool = (new Output())->menuNav($this->courseMenu(), true);
        $plain = (new Output())->menuNav($this->menuWithoutAvatar());
        $this->assertSame(1, substr_count($site, 'class="tsugi-agentic-browser"'));
        $this->assertSame(1, substr_count($course, 'class="tsugi-agentic-browser"'));
        $this->assertSame(1, substr_count($site, 'tsugi-agentic-browser-float'));
        $this->assertSame(1, substr_count($course, 'tsugi-agentic-browser-float'));
        $this->assertStringContainsString('tsugi-avatar-badge-wrap', $site);
        $this->assertStringContainsString('tsugi-avatar-badge-wrap', $course);
        $this->assertStringContainsString('Agentic browser detected', $site);
        $this->assertStringNotContainsString('tsugi-agentic-browser', $tool);
        $this->assertStringNotContainsString('tsugi-avatar-badge-wrap', $plain);
        $this->assertSame(1, substr_count($plain, 'tsugi-agentic-browser-float'));
        $this->assertStringNotContainsString('tsugi-agentic-browser-float', $tool);
        $this->assertStringContainsString(trim($jewel), $site);
        $this->assertStringContainsString(trim($jewel), $course);

        $done = (new Output())->menuNav($this->doneMenu());
        $this->assertSame(1, substr_count($done, 'class="tsugi-agentic-browser"'));
        $this->assertSame(1, substr_count($done, 'tsugi-agentic-browser-float'));
        $this->assertStringNotContainsString('tsugi-avatar-badge-wrap', $done);
        $this->assertMatchesRegularExpression('/navbar-brand[^>]*>Done.*tsugi-agentic-browser/s', $done);
    }

    public function testOrdinaryLoginLeavesAgenticColumnsUntouched()
    {
        $this->present(null, 'Mozilla/5.0 Chrome/131.0.0.0');
        LTIX::noteLoggedIn(array('user_id' => 7, 'context_id' => 3, 'key_id' => 9));

        $user = $this->userUpdates();
        $this->assertCount(1, $user);
        $this->assertStringContainsString('login_count=login_count+1', $user[0][0]);
        $this->assertStringNotContainsString('agentic_', $user[0][0]);
        $this->assertArrayNotHasKey(':AGENTIC_JSON', $user[0][1]);
        foreach ( $this->pdo->queries as $query ) {
            $this->assertStringNotContainsString('agentic_', $query[0]);
        }
    }

    public function testAgenticSessionRecordsOnceAndLoginDoesNot()
    {
        $this->present('"https://chatgpt.com"', null);
        $_SERVER['REMOTE_ADDR'] = '203.0.113.10';
        LTIX::noteLoggedIn(array('user_id' => 7, 'context_id' => 3, 'key_id' => 9));

        $login = $this->userUpdates();
        $this->assertCount(1, $login);
        $this->assertStringContainsString('login_count=login_count+1', $login[0][0]);
        $this->assertStringNotContainsString('agentic_', $login[0][0]);
        $this->assertStringContainsString('ipaddr=:IP', $login[0][0]);
        $this->assertSame('203.0.113.10', $login[0][1][':IP']);

        $_SESSION['id'] = 7;
        AgenticBrowser::noteSession();
        AgenticBrowser::noteSession();

        $user = $this->userUpdates();
        $this->assertCount(2, $user);
        $this->assertStringContainsString('agentic_count=agentic_count+1', $user[1][0]);
        $this->assertStringContainsString('agentic_at=NOW()', $user[1][0]);
        $this->assertStringNotContainsString('login_count', $user[1][0]);
        $this->assertSame(7, $user[1][1][':user_id']);
        $stored = json_decode($user[1][1][':AGENTIC_JSON'], true);
        $this->assertSame('ChatGPT', $stored['agent']);
        $this->assertFalse($stored['verified']);
        $this->assertSame('educated-guess', $stored['certainty']);
        $this->assertTrue($_SESSION[AgenticBrowser::SESSION_NOTED]);

        $others = 0;
        foreach ( $this->pdo->queries as $query ) {
            if ( str_contains($query[0], 'lti_user') ) {
                continue;
            }
            $others++;
            $this->assertStringNotContainsString('agentic_', $query[0]);
        }
        $this->assertSame(2, $others);
    }

    public function testAFailedAgenticUpdateDoesNotRetryOrTouchLogin()
    {
        $this->present('g="https://agent.bot.goog"', null);
        $this->pdo->failAgentic = true;
        $_SESSION['id'] = 4;
        LTIX::noteLoggedIn(array('user_id' => 4));
        AgenticBrowser::noteSession();
        AgenticBrowser::noteSession();

        $user = $this->userUpdates();
        $this->assertCount(2, $user);
        $this->assertStringContainsString('login_count=login_count+1', $user[0][0]);
        $this->assertStringNotContainsString('agentic_', $user[0][0]);
        $this->assertTrue($user[0]['success']);
        $this->assertStringContainsString('agentic_count=agentic_count+1', $user[1][0]);
        $this->assertFalse($user[1]['success']);
        $this->assertTrue($_SESSION[AgenticBrowser::SESSION_NOTED]);
    }

    public function testLoggedOutAndOrdinarySessionsDoNotRecord()
    {
        $this->present('"https://chatgpt.com"', null);
        AgenticBrowser::noteSession();
        $this->assertSame(array(), $this->pdo->queries);
        $this->assertArrayNotHasKey(AgenticBrowser::SESSION_NOTED, $_SESSION);

        $_SESSION['id'] = 7;
        $this->present(null, 'Mozilla/5.0 Chrome/131.0.0.0');
        AgenticBrowser::noteSession();
        $this->assertSame(array(), $this->pdo->queries);
        $this->assertArrayNotHasKey(AgenticBrowser::SESSION_NOTED, $_SESSION);

        $_COOKIE[AgenticBrowser::AGENTIC_FAKE_COOKIE] = 'true';
        AgenticBrowser::resetAgenticBrowserDetection();
        AgenticBrowser::noteSession();
        $this->assertCount(1, $this->userUpdates());
    }

    public function testLaunchRowUserIsRecordedWithoutASiteId()
    {
        $this->present('"https://chatgpt.com"', null);
        $_SESSION['lti'] = array('user_id' => 11);
        AgenticBrowser::noteSession();
        AgenticBrowser::noteSession();

        $user = $this->userUpdates();
        $this->assertCount(1, $user);
        $this->assertSame(11, $user[0][1][':user_id']);
        $this->assertStringContainsString('agentic_count=agentic_count+1', $user[0][0]);
    }

    public function testCookielessRelaunchDebouncesAndLogoutCountsAgain()
    {
        $this->present('"https://chatgpt.com"', null);
        $_SESSION['lti'] = array('user_id' => 11);
        $_SESSION['tsugi_permanent_start_time'] = 100;
        AgenticBrowser::noteSession();
        $this->assertCount(1, $this->userUpdates());
        $this->assertStringStartsWith('tsugi_permanent_', AgenticBrowser::SESSION_NOTED);

        $kept = array();
        foreach ( $_SESSION as $key => $value ) {
            if ( strpos($key, 'tsugi_permanent_') !== 0 ) {
                continue;
            }
            $kept[$key] = $value;
        }
        $_SESSION = $kept;
        $_SESSION['lti'] = array('user_id' => 11);
        AgenticBrowser::resetAgenticBrowserDetection();
        AgenticBrowser::noteSession();
        $this->assertCount(1, $this->userUpdates());

        $_SESSION = array('id' => 11);
        AgenticBrowser::resetAgenticBrowserDetection();
        AgenticBrowser::noteSession();
        $this->assertCount(2, $this->userUpdates());
    }

    public function testFailedAuthenticationDoesNotUpdateTheUser()
    {
        $this->present('"https://chatgpt.com"', null);
        LTIX::noteLoggedIn(array('email' => 'student@example.edu'));
        $this->assertSame(array(), $this->pdo->queries);

        unset($GLOBALS['PDOX']);
        LTIX::noteLoggedIn(array('user_id' => 7));
        $this->assertSame(array(), $this->pdo->queries);
    }

    public function testMultiStepAuthenticationCountsOnce()
    {
        $this->present('"https://chatgpt.com"', null);
        $this->assertIsArray(AgenticBrowser::detectAgenticBrowser());
        $this->assertSame(array(), $this->pdo->queries);

        $_SESSION['id'] = 7;
        AgenticBrowser::noteSession();
        AgenticBrowser::noteSession();
        $this->assertCount(1, $this->userUpdates());
    }

    public function testLoginAccountingHasOneCallSitePerPathway()
    {
        $root = dirname(__DIR__, 2).'/src';
        $calls = array();
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root));
        foreach ( $iterator as $file ) {
            if ( ! $file->isFile() || $file->getExtension() !== 'php' ) {
                continue;
            }
            $path = $file->getPathname();
            $src = file_get_contents($path);
            $count = substr_count($src, '::noteLoggedIn(');
            if ( $count > 0 ) {
                $calls[str_replace($root.'/', '', $path)] = $count;
            }
        }
        ksort($calls);
        $this->assertSame(array(
            'Controllers/GoogleClassroom.php' => 1,
            'Core/LTIX.php' => 1,
            'Services/Login/GoogleLoginService.php' => 1,
        ), $calls);

        $lti = file_get_contents($root.'/Core/LTIX.php');
        $this->assertMatchesRegularExpression(
            '/isset\(\$row\[\'user_id\'\]\) && \$start_time === false \) \{\s*self::noteLoggedIn\(\$row\);/s',
            $lti
        );
        $jwtFail = strpos($lti, "abort_with_error_log('JWT validation fail");
        $noted = strpos($lti, 'self::noteLoggedIn(');
        $this->assertNotFalse($jwtFail);
        $this->assertLessThan($noted, $jwtFail);

        $google = file_get_contents($root.'/Services/Login/GoogleLoginService.php');
        $this->assertLessThan(strpos($google, 'LTIX::noteLoggedIn('), strpos($google, 'resetSessionToEmpty()'));
        $this->assertLessThan(strpos($google, 'LTIX::noteLoggedIn('), strpos($google, 'return $result'));

        $classroom = file_get_contents($root.'/Controllers/GoogleClassroom.php');
        $this->assertMatchesRegularExpression(
            '/if \( \$start_time === false \) \{\s*LTIX::noteLoggedIn\(\$lti\);/s',
            $classroom
        );

        $noted = new ReflectionMethod(LTIX::class, 'noteLoggedIn');
        $notedLines = file($noted->getFileName());
        $notedBody = implode('', array_slice(
            $notedLines,
            $noted->getStartLine() - 1,
            $noted->getEndLine() - $noted->getStartLine() + 1
        ));
        $this->assertStringNotContainsString('agentic', $notedBody);

        $request = new ReflectionMethod(LTIX::class, 'requireDataPrivate');
        $requestLines = file($request->getFileName());
        $requestBody = implode('', array_slice(
            $requestLines,
            $request->getStartLine() - 1,
            $request->getEndLine() - $request->getStartLine() + 1
        ));
        $this->assertStringContainsString('AgenticBrowser::noteSession()', $requestBody);

        $admin = new ReflectionMethod(\Tsugi\Controllers\Admin::class, 'provisionAdminIdentity');
        $adminLines = file($admin->getFileName());
        $adminBody = implode('', array_slice(
            $adminLines,
            $admin->getStartLine() - 1,
            $admin->getEndLine() - $admin->getStartLine() + 1
        ));
        $this->assertStringContainsString('AgenticBrowser::noteSession()', $adminBody);
        $this->assertStringNotContainsString('noteSession', $google);
        $this->assertStringNotContainsString('agentic_', $google);
        $this->assertStringNotContainsString('noteSession', $classroom);
        $this->assertStringNotContainsString('agentic_', $classroom);
    }

    public function testAgenticAdminRequiresAnAdministrator()
    {
        $_SESSION = array();
        $this->assertFalse(AdminService::isAdmin());
        $_SESSION['admin'] = 'yes';
        $this->assertTrue(AdminService::isAdmin());

        $method = new ReflectionMethod(\Tsugi\Controllers\Admin\Check::class, 'agentic');
        $lines = file($method->getFileName());
        $body = implode('', array_slice($lines, $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1));
        $this->assertLessThan(strpos($body, 'view('), strpos($body, "gate('admin.agentic')"));

        $template = file_get_contents(dirname(__DIR__, 2).'/src/Controllers/templates/Admin/check/agentic.php');
        $this->assertStringContainsString('isAdmin()', $template);
        $this->assertStringContainsString('Recent Agentic Browser Usage', $template);
        $this->assertStringContainsString('likely agentic browser usage', $template);
        $this->assertStringNotContainsString('identified an agentic browser', $template);
        $this->assertStringContainsString('Pretend this browser is agentic', $template);
        $this->assertStringContainsString('AGENTIC_FAKE_COOKIE', $template);
        $this->assertStringContainsString('csrfField()', $template);
        $this->assertStringContainsString('csrfRedirect(', $template);
        $this->assertStringContainsString('agentic_at IS NOT NULL', $template);
        $schema = file_get_contents(dirname(__DIR__, 2).'/src/Services/Lti/database.php');
        $this->assertStringContainsString('agentic_count', $schema);
        $this->assertStringContainsString('lti_user_indx_agentic_at', $schema);
        $this->assertSame('ChatGPT', AgenticBrowser::agenticBrowserName('{"agent":"ChatGPT","verified":false}'));
        $this->assertSame('', AgenticBrowser::agenticBrowserName('{'));
    }

    private function present($signature, $userAgent)
    {
        AgenticBrowser::resetAgenticBrowserDetection();
        unset($_SERVER['HTTP_SIGNATURE_AGENT'], $_SERVER['HTTP_USER_AGENT']);
        if ( is_string($signature) ) {
            $_SERVER['HTTP_SIGNATURE_AGENT'] = $signature;
        }
        if ( is_string($userAgent) ) {
            $_SERVER['HTTP_USER_AGENT'] = $userAgent;
        }
    }

    private function siteMenu()
    {
        $set = new \Tsugi\UI\MenuSet();
        $set->setHome('Tsugi', 'http://localhost/tsugi/');
        $set->addLeft('Tools', 'http://localhost/tsugi/store');
        $this->addAvatar($set);
        return $set;
    }

    private function courseMenu()
    {
        $set = new \Tsugi\UI\MenuSet();
        $set->setHome('Course', 'http://localhost/tsugi/courses/1/home');
        $set->addRight('Lessons', 'http://localhost/tsugi/courses/1/lessons');
        $this->addAvatar($set);
        return $set;
    }

    private function doneMenu()
    {
        $set = new \Tsugi\UI\MenuSet();
        $set->setHome('Done', 'javascript:window_close();');
        return $set;
    }

    private function menuWithoutAvatar()
    {
        $set = new \Tsugi\UI\MenuSet();
        $set->setHome('Tsugi', 'http://localhost/tsugi/');
        $set->addRight('Login', 'http://localhost/tsugi/login');
        return $set;
    }

    private function addAvatar($set)
    {
        $menu = new \Tsugi\UI\Menu();
        $menu->addLink('Logout', 'http://localhost/tsugi/logout');
        $set->addRight('<img src="https://example.test/a.png" alt="User Profile Menu" style="height: 2em; width: 2em;"/>', $menu);
    }

    private function userUpdates()
    {
        $rows = array();
        foreach ( $this->pdo->queries as $query ) {
            if ( str_contains($query[0], 'lti_user') ) {
                $rows[] = $query;
            }
        }
        return $rows;
    }
}

class RecordingAgenticPDOX
{
    public $queries = array();
    public $failAgentic = false;

    public function queryReturnError($sql, $params = false)
    {
        $success = ! ($this->failAgentic && is_string($sql) && str_contains($sql, 'agentic_json'));
        $this->queries[] = array($sql, is_array($params) ? $params : array(), 'success' => $success);
        $stmt = new \stdClass();
        $stmt->success = $success;
        $stmt->errorImplode = $success ? '' : 'Unknown column agentic_json';
        return $stmt;
    }
}

class ThrowingAgenticPDOX
{
    public function __call($name, $args)
    {
        throw new \RuntimeException('database used');
    }
}
