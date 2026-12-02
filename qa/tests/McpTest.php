<?php

require_once __DIR__ . '/Support/ApiTestCase.php';
require_once __DIR__ . '/Support/ApiFixtures.php';

use Firebase\JWT\JWT;
use Tsugi\Mcp\Token;

/**
 * Public ping, and whoami for a bearer token minted by the MCP tool.
 * Launches use the store Try It harness and do not open Chrome.
 */
final class McpTest extends ApiTestCase
{
    public function testPingReturnsWelcome(): void
    {
        $init = $this->mcp('initialize', [
            'protocolVersion' => '2025-03-26',
            'capabilities' => [],
            'clientInfo' => ['name' => 'panther', 'version' => '1.0.0'],
        ]);
        $this->assertSame('Tsugi', $init['result']['serverInfo']['name'] ?? null);

        $list = $this->mcp('tools/list', []);
        $tools = $list['result']['tools'] ?? null;
        $this->assertIsArray($tools);
        $names = array_column($tools, 'name');
        sort($names);
        $this->assertSame(['courses', 'due_dates', 'files', 'outline', 'pages', 'ping', 'whoami'], $names);
        $byName = [];
        foreach ( $tools as $tool ) {
            $byName[$tool['name']] = $tool;
        }
        $this->assertSame([], $byName['ping']['inputSchema']['required'] ?? []);
        $this->assertSame([], $byName['whoami']['inputSchema']['required'] ?? []);
        $this->assertSame([], $byName['courses']['inputSchema']['required'] ?? []);
        $this->assertSame(['context_id'], $byName['pages']['inputSchema']['required'] ?? null);
        $this->assertSame(['context_id'], $byName['files']['inputSchema']['required'] ?? null);
        $this->assertSame(['context_id'], $byName['outline']['inputSchema']['required'] ?? null);
        $this->assertSame(['context_id'], $byName['due_dates']['inputSchema']['required'] ?? null);
        $this->assertTrue($byName['pages']['annotations']['readOnlyHint'] ?? false);
        $this->assertTrue($byName['files']['annotations']['readOnlyHint'] ?? false);
        $this->assertTrue($byName['outline']['annotations']['readOnlyHint'] ?? false);
        $this->assertTrue($byName['due_dates']['annotations']['readOnlyHint'] ?? false);
        $outlineDescription = $byName['outline']['description'] ?? '';
        $this->assertStringContainsString('single authoritative source', $outlineDescription);
        $this->assertStringContainsString('lessons', $outlineDescription);
        $this->assertStringContainsString('modules', $outlineDescription);
        $this->assertStringContainsString('content area', $outlineDescription);
        $this->assertStringContainsString('table of contents', $outlineDescription);
        $this->assertStringContainsString('manifest', $outlineDescription);
        foreach ( ['lessons', 'content', 'modules', 'content_area'] as $alias ) {
            $this->assertNotContains($alias, $names);
        }

        $call = $this->mcp('tools/call', ['name' => 'ping', 'arguments' => []]);
        $this->assertSame('Welcome to Tsugi!', $call['result']['content'][0]['text'] ?? null);
        $this->assertFalse($call['result']['isError'] ?? true);
    }

    public function testWhoamiRejectsAnonymousAndBadTokens(): void
    {
        $missing = $this->mcp('tools/call', ['name' => 'whoami', 'arguments' => []]);
        $this->assertTrue($missing['result']['isError'] ?? false);
        $this->assertSame('Authentication required.', $missing['result']['content'][0]['text'] ?? null);

        $garbage = $this->mcp('tools/call', ['name' => 'whoami', 'arguments' => []], 'not-a-token');
        $this->assertTrue($garbage['result']['isError'] ?? false);

        $ping = $this->mcp('tools/call', ['name' => 'ping', 'arguments' => []], 'not-a-token');
        $this->assertSame('Welcome to Tsugi!', $ping['result']['content'][0]['text'] ?? null);

        $courses = $this->mcp('tools/call', ['name' => 'courses', 'arguments' => []]);
        $this->assertTrue($courses['result']['isError'] ?? false);
        $this->assertSame('Authentication required.', $courses['result']['content'][0]['text'] ?? null);

        $pages = $this->mcp('tools/call', ['name' => 'pages', 'arguments' => ['context_id' => 1]]);
        $this->assertTrue($pages['result']['isError'] ?? false);
        $this->assertSame('Authentication required.', $pages['result']['content'][0]['text'] ?? null);

        $files = $this->mcp('tools/call', ['name' => 'files', 'arguments' => ['context_id' => 1]], 'not-a-token');
        $this->assertTrue($files['result']['isError'] ?? false);
        $this->assertSame('Authentication required.', $files['result']['content'][0]['text'] ?? null);

        $outline = $this->mcp('tools/call', ['name' => 'outline', 'arguments' => ['context_id' => 1]]);
        $this->assertTrue($outline['result']['isError'] ?? false);
        $this->assertSame('Authentication required.', $outline['result']['content'][0]['text'] ?? null);

        $dueDates = $this->mcp('tools/call', ['name' => 'due_dates', 'arguments' => ['context_id' => 1]]);
        $this->assertTrue($dueDates['result']['isError'] ?? false);
        $this->assertSame('Authentication required.', $dueDates['result']['content'][0]['text'] ?? null);
    }

    public function testStudentsStayInTheirOwnCourses(): void
    {
        $sue = $this->studentToken('learner1', 'mcp-course-a', 'MCP Course A', 'mcp-link-a');
        $ed = $this->studentToken('learner2', 'mcp-course-b', 'MCP Course B', 'mcp-link-b');

        $this->assertNotSame($sue['token'], $ed['token']);
        $this->assertSame('Sue Student', $sue['who']['displayname']);
        $this->assertSame('Ed Student', $ed['who']['displayname']);
        $this->assertSame('lti', $sue['who']['session_type']);
        $this->assertSame('lti', $ed['who']['session_type']);
        $this->assertArrayNotHasKey('context_id', $sue['who']);
        $this->assertArrayNotHasKey('title', $sue['who']);
        $this->assertNotSame($sue['who']['user_id'], $ed['who']['user_id']);
        $this->assertSame($sue['who']['key_id'], $ed['who']['key_id']);
        $this->assertStringNotContainsString('@', json_encode($sue['who']));
        $this->assertStringNotContainsString($sue['token'], json_encode($sue['who']));

        $this->share($sue, false);
        $this->share($ed, false);
        $before = $this->courses($sue['token']);
        $this->assertSame([], $before);

        $this->share($sue, true);
        $sueCourses = $this->courses($sue['token']);
        $this->assertCount(1, $sueCourses);
        $this->assertSame('MCP Course A', $sueCourses[0]['title']);

        $this->share($ed, true);
        $edCourses = $this->courses($ed['token']);
        $this->assertCount(1, $edCourses);
        $this->assertSame('MCP Course B', $edCourses[0]['title']);
        $this->assertNotSame($sueCourses[0]['context_id'], $edCourses[0]['context_id']);
        $stillSue = $this->courses($sue['token']);
        $this->assertSame($sueCourses, $stillSue);

        $override = $this->mcp('tools/call', [
            'name' => 'courses',
            'arguments' => [
                'user_id' => $ed['who']['user_id'],
                'context_id' => $edCourses[0]['context_id'],
                'key_id' => $ed['who']['key_id'],
                'token' => $ed['token'],
            ],
        ], $sue['token']);
        $listed = $override['result']['structuredContent']['courses'] ?? null;
        $this->assertSame($sueCourses, $listed);

        $whoCall = $this->mcp('tools/call', [
            'name' => 'whoami',
            'arguments' => [
                'user_id' => $ed['who']['user_id'],
                'context_id' => $edCourses[0]['context_id'],
            ],
        ], $sue['token']);
        $who = $whoCall['result']['structuredContent'] ?? null;
        $this->assertIsArray($who);
        $this->assertSame($sue['who']['user_id'], $who['user_id']);
        $this->assertArrayNotHasKey('context_id', $who);
        $this->assertSame('Sue Student', $who['displayname']);

        $admin = $this->mcp('tools/call', [
            'name' => 'admin',
            'arguments' => [],
        ], $sue['token']);
        $this->assertArrayNotHasKey('structuredContent', $admin['result'] ?? []);
        $encoded = json_encode($admin);
        $this->assertIsString($encoded);
        $this->assertStringNotContainsString('Sue Student', $encoded);
    }

    public function testRejectedTokensDoNotAuthenticate(): void
    {
        $sue = $this->studentToken('learner1', 'mcp-course-a', 'MCP Course A', 'mcp-link-a');
        $claims = $this->claims($sue['token']);
        $this->assertArrayNotHasKey('ctx', $claims);
        $this->assertSame($sue['who']['user_id'], $claims['uid']);

        $parts = explode('.', $sue['token']);
        $tamperedClaims = $claims;
        $tamperedClaims['uid'] = $claims['uid'] + 1;
        $parts[1] = $this->b64encode((string) json_encode($tamperedClaims));
        $tampered = $this->mcp('tools/call', ['name' => 'whoami', 'arguments' => []], implode('.', $parts));
        $this->assertTrue($tampered['result']['isError'] ?? false);

        $query = $this->mcp(
            'tools/call',
            ['name' => 'whoami', 'arguments' => []],
            null,
            '?access_token=' . rawurlencode($sue['token'])
        );
        $this->assertTrue($query['result']['isError'] ?? false);

        $past = time() - Token::TTL - 60;
        $expiredClaims = $claims;
        $expiredClaims['iat'] = $past;
        $expiredClaims['nbf'] = $past;
        $expiredClaims['exp'] = $past + Token::TTL;
        $expired = $this->mcp('tools/call', ['name' => 'whoami', 'arguments' => []], $this->resign($expiredClaims));
        $this->assertTrue($expired['result']['isError'] ?? false);

        $foreignClaims = $claims;
        $foreignClaims['iss'] = 'https://other.example/tsugi';
        $foreign = $this->mcp('tools/call', ['name' => 'whoami', 'arguments' => []], $this->resign($foreignClaims));
        $this->assertTrue($foreign['result']['isError'] ?? false);

        $missingClaims = $claims;
        $missingClaims['uid'] = 999999991;
        $missing = $this->mcp('tools/call', ['name' => 'whoami', 'arguments' => []], $this->resign($missingClaims));
        $this->assertTrue($missing['result']['isError'] ?? false);

        $widenedClaims = $claims;
        $widenedClaims['scope'] = 'mcp:admin';
        $widened = $this->mcp('tools/call', ['name' => 'whoami', 'arguments' => []], $this->resign($widenedClaims));
        $this->assertTrue($widened['result']['isError'] ?? false);

        $courseClaims = $claims;
        $courseClaims['ctx'] = 35;
        $courseScoped = $this->mcp('tools/call', ['name' => 'whoami', 'arguments' => []], $this->resign($courseClaims));
        $this->assertTrue($courseScoped['result']['isError'] ?? false);
    }

    public function testSharedCourseExposesStudentPagesAndFiles(): void
    {
        $sue = $this->studentToken('learner1', 'mcp-course-a', 'MCP Course A', 'mcp-link-a');
        $ed = $this->studentToken('learner2', 'mcp-course-b', 'MCP Course B', 'mcp-link-b');
        $this->share($sue, false);

        $secret = bin2hex(random_bytes(8));
        $contextId = $this->contextIdFor((int) $sue['who']['user_id'], 'MCP Course A');
        $this->seedCourseMaterial($contextId, (int) $sue['who']['user_id'], $secret);
        $this->seedOutline($contextId, (int) $sue['who']['user_id'], $secret);

        $hidden = $this->mcp('tools/call', [
            'name' => 'pages',
            'arguments' => ['context_id' => $contextId],
        ], $sue['token']);
        $this->assertToolError($hidden, 'That course is not shared with MCP.');
        $this->assertStringNotContainsString('PUBLISHED-PAGE-'.$secret, json_encode($hidden));
        $this->assertStringNotContainsString('INSTRUCTOR-ONLY-'.$secret, json_encode($hidden));

        $hiddenOutline = $this->mcp('tools/call', [
            'name' => 'outline',
            'arguments' => ['context_id' => $contextId],
        ], $sue['token']);
        $this->assertToolError($hiddenOutline, 'That course is not shared with MCP.');
        $this->assertStringNotContainsString('OUTLINE-TITLE-'.$secret, json_encode($hiddenOutline));

        $this->share($sue, true);

        $pages = $this->mcp('tools/call', [
            'name' => 'pages',
            'arguments' => [
                'context_id' => $contextId,
                'user_id' => $ed['who']['user_id'],
            ],
        ], $sue['token']);
        $this->assertFalse($pages['result']['isError'] ?? true);
        $pageList = $pages['result']['structuredContent']['pages'] ?? null;
        $this->assertIsArray($pageList);
        $this->assertCount(1, $pageList);
        $this->assertSame('Week one', $pageList[0]['title']);
        $this->assertTrue($pageList[0]['is_main']);
        $this->assertStringContainsString('PUBLISHED-PAGE-'.$secret, $pageList[0]['body']);
        $this->assertStringContainsString('/files/Student/student-notes.txt', $pageList[0]['body']);
        $course = rtrim(self::siteBase(), '/').'/courses/'.$contextId;
        $this->assertSame($course.'/pages/week-one-'.$secret, $pageList[0]['url']);
        $this->assertStringNotContainsString('$IMS-CC-FILEBASE$', $pageList[0]['body']);
        $this->assertStringNotContainsString('DRAFT-PAGE-'.$secret, json_encode($pages));
        $encodedPages = json_encode($pages);
        $this->assertIsString($encodedPages);
        $this->assertStringNotContainsString('INSTRUCTOR-ONLY-'.$secret, $encodedPages);

        $files = $this->mcp('tools/call', [
            'name' => 'files',
            'arguments' => ['context_id' => $contextId],
        ], $sue['token']);
        $this->assertFalse($files['result']['isError'] ?? true);
        $fileList = $files['result']['structuredContent']['files'] ?? null;
        $this->assertIsArray($fileList);
        $byPath = [];
        foreach ( $fileList as $file ) {
            $byPath[$file['path']] = $file;
        }
        $this->assertSame('STUDENT-NOTES-'.$secret, $byPath['Student/student-notes.txt']['content'] ?? null);
        $this->assertSame($course.'/files/Student/student-notes.txt', $byPath['Student/student-notes.txt']['url']);
        $this->assertSame('PUBLIC-NOTES-'.$secret, $byPath['Public/public-notes.txt']['content'] ?? null);
        $this->assertSame($course.'/files/Public/public-notes.txt', $byPath['Public/public-notes.txt']['url']);
        $this->assertSame('HANDOUT-'.$secret, $byPath['handout.txt']['content'] ?? null);
        $this->assertSame($course.'/files/handout.txt', $byPath['handout.txt']['url']);
        $this->assertTrue($byPath['Student/diagram.png']['binary'] ?? false);
        $this->assertArrayNotHasKey('content', $byPath['Student/diagram.png']);
        $this->assertArrayNotHasKey('Private/instructor-notes.txt', $byPath);
        $encodedFiles = json_encode($files);
        $this->assertIsString($encodedFiles);
        $this->assertStringNotContainsString('INSTRUCTOR-ONLY-'.$secret, $encodedFiles);
        $this->assertStringNotContainsString('instructor-notes.txt', $encodedFiles);

        $stolen = $this->mcp('tools/call', [
            'name' => 'files',
            'arguments' => ['context_id' => $contextId],
        ], $ed['token']);
        $this->assertToolError($stolen, 'That course is not shared with MCP.');
        $this->assertStringNotContainsString('STUDENT-NOTES-'.$secret, json_encode($stolen));

        $outline = $this->mcp('tools/call', [
            'name' => 'outline',
            'arguments' => [
                'context_id' => $contextId,
                'user_id' => $ed['who']['user_id'],
            ],
        ], $sue['token']);
        $this->assertFalse($outline['result']['isError'] ?? true);
        $outlineBody = $outline['result']['structuredContent'] ?? null;
        $this->assertIsArray($outlineBody);
        $this->assertSame($course.'/outline', $outlineBody['url'] ?? null);
        $outlineHtml = $outlineBody['html'] ?? '';
        $this->assertIsString($outlineHtml);
        $this->assertStringContainsString('OUTLINE-TITLE-'.$secret, $outlineHtml);
        $this->assertStringContainsString('LOGIN-MODULE-'.$secret, $outlineHtml);
        $this->assertStringContainsString('/courses/'.$contextId.'/pages/week-one-'.$secret, $outlineHtml);
        $this->assertStringNotContainsString('HIDDEN-MODULE-'.$secret, $outlineHtml);
        $lateRow = null;
        $scoredRow = null;
        if ( preg_match_all('/<li\b.*?<\/li>/s', $outlineHtml, $rows) ) {
            foreach ( $rows[0] as $row ) {
                if ( str_contains($row, 'LATE-QUIZ-'.$secret) ) {
                    $lateRow = $row;
                }
                if ( str_contains($row, 'SCORED-QUIZ-'.$secret) ) {
                    $scoredRow = $row;
                }
            }
        }
        $this->assertIsString($lateRow);
        $this->assertStringContainsString('Late', $lateRow);
        $this->assertIsString($scoredRow);
        $this->assertStringNotContainsString('Late', $scoredRow);
        $this->assertStringContainsString('Due', $scoredRow);
        $moduleUrl = $course.'/content/week';
        $this->assertStringContainsString('href="'.$moduleUrl.'"', $outlineHtml);
        $this->assertStringContainsString('href="'.$moduleUrl.'"', $lateRow);
        $this->assertStringContainsString('href="'.$moduleUrl.'"', $scoredRow);
        $this->assertStringNotContainsString('Login Required', $lateRow);
        $this->assertStringNotContainsString('quiz1/', $outlineHtml);
        $this->assertStringContainsString('href="'.$course.'/content/members"', $outlineHtml);
        $this->assertStringNotContainsString('/content/hidden', $outlineHtml);
        $this->assertStringNotContainsString('/outline/week', $outlineHtml);
        $this->assertStringNotContainsString('PHPSESSID', $outlineHtml);

        $dueDates = $this->mcp('tools/call', [
            'name' => 'due_dates',
            'arguments' => [
                'context_id' => $contextId,
                'user_id' => $ed['who']['user_id'],
            ],
        ], $sue['token']);
        $this->assertFalse($dueDates['result']['isError'] ?? true);
        $dueBody = $dueDates['result']['structuredContent'] ?? null;
        $this->assertIsArray($dueBody);
        $this->assertSame($course.'/calendar?view=list', $dueBody['url'] ?? null);
        $dueHtml = $dueBody['html'] ?? '';
        $this->assertIsString($dueHtml);
        $this->assertStringContainsString('LATE-QUIZ-'.$secret, $dueHtml);
        $this->assertStringContainsString('Late', $dueHtml);
        $this->assertStringContainsString('Jan 1, 2000', $dueHtml);
        $this->assertStringContainsString('SCORED-QUIZ-'.$secret, $dueHtml);
        $this->assertStringContainsString('tsugi-assignments-due-recorded', $dueHtml);
        $this->assertStringContainsString('href="'.$moduleUrl.'"', $dueHtml);
        $this->assertStringNotContainsString('PHPSESSID', $dueHtml);
        $scoredDue = '';
        if ( preg_match_all('/<li\b.*?<\/li>/s', $dueHtml, $dueRows) ) {
            foreach ( $dueRows[0] as $row ) {
                if ( str_contains($row, 'SCORED-QUIZ-'.$secret) ) {
                    $scoredDue = $row;
                }
            }
        }
        $this->assertStringNotContainsString('Late', $scoredDue);

        $stolenDue = $this->mcp('tools/call', [
            'name' => 'due_dates',
            'arguments' => ['context_id' => $contextId],
        ], $ed['token']);
        $this->assertToolError($stolenDue, 'That course is not shared with MCP.');
        $this->assertStringNotContainsString('LATE-QUIZ-'.$secret, json_encode($stolenDue));

        $stolenOutline = $this->mcp('tools/call', [
            'name' => 'outline',
            'arguments' => ['context_id' => $contextId],
        ], $ed['token']);
        $this->assertToolError($stolenOutline, 'That course is not shared with MCP.');
        $this->assertStringNotContainsString('OUTLINE-TITLE-'.$secret, json_encode($stolenOutline));

        $missing = $this->mcp('tools/call', ['name' => 'pages', 'arguments' => []], $sue['token']);
        $this->assertArrayHasKey('error', $missing);

        $unknown = $this->mcp('tools/call', [
            'name' => 'pages',
            'arguments' => ['context_id' => 999999991],
        ], $sue['token']);
        $this->assertToolError($unknown, 'That course is not shared with MCP.');

        $this->share($sue, false);
        $revoked = $this->mcp('tools/call', [
            'name' => 'files',
            'arguments' => ['context_id' => $contextId],
        ], $sue['token']);
        $this->assertToolError($revoked, 'That course is not shared with MCP.');
        $this->assertStringNotContainsString('STUDENT-NOTES-'.$secret, json_encode($revoked));
    }

    public function testInstructorPageDoesNotIssueAToken(): void
    {
        $launch = ApiFixtures::storeLaunch($this, 'mcp', ['identity' => 'instructor']);
        $this->assertStringContainsString('Instructors do not create tokens here.', $launch['html']);
        $this->assertStringNotContainsString('name="issue"', $launch['html']);
        $this->assertStringNotContainsString('name="show"', $launch['html']);
        $this->assertStringNotContainsString('name="acknowledge"', $launch['html']);
        $this->assertStringNotContainsString('name="save_share"', $launch['html']);
        $this->assertStringNotContainsString('name="share"', $launch['html']);
        $this->assertStringNotContainsString('name="unshare"', $launch['html']);
        $this->assertStringNotContainsString('name="delete"', $launch['html']);
        $this->assertStringNotContainsString('id="mcp-token"', $launch['html']);
    }

    public function testIssueRequiresTypedAcknowledgement(): void
    {
        $launch = ApiFixtures::storeLaunch($this, 'mcp', ['identity' => 'learner1']);
        $launch['html'] = $this->withoutStoredToken($launch);
        $this->assertStringContainsString('This token is a password for your account across all of your courses.', $launch['html']);
        $this->assertStringNotContainsString('name="share"', $launch['html']);
        $this->assertStringNotContainsString('type="checkbox"', $launch['html']);
        if ( strpos($launch['html'], 'name="unshare"') === false ) {
            $this->assertStringContainsString('Generate a token before you can share this course.', $launch['html']);
        }
        $this->assertStringNotContainsString('name="save_share"', $launch['html']);
        $this->assertStringNotContainsString('name="delete"', $launch['html']);
        $this->assertStringContainsString('Anyone who has it can read the courses you share, as you, until it expires.', $launch['html']);
        $this->assertStringContainsString('id="mcp-acknowledge"', $launch['html']);
        $this->assertStringContainsString('Generate token', $launch['html']);
        $this->assertStringNotContainsString('name="show"', $launch['html']);
        $this->assertStringNotContainsString('id="mcp-token"', $launch['html']);

        $action = '';
        if ( preg_match('/<form method="post" action="([^"]+)"/', $launch['html'], $match) ) {
            $action = html_entity_decode($match[1], ENT_QUOTES, 'UTF-8');
        }
        $csrf = $this->csrfToken($launch['html']);
        $this->assertNotSame('', $action);
        $this->assertNotSame('', $csrf);

        $refused = $launch['http']->request('POST', $action, [
            'form' => [
                'CSRF_TOKEN' => $csrf,
                'share' => '1',
            ],
        ]);
        $this->assertPageHasNoPhpError($refused->body, 'share without a token');
        $this->assertStringContainsString('Generate a token before you can share this course.', $refused->body);
        $this->assertStringNotContainsString('name="share"', $refused->body);
        $this->assertStringNotContainsString('id="mcp-token"', $refused->body);

        $missing = $launch['http']->request('POST', $action, [
            'form' => [
                'CSRF_TOKEN' => $csrf,
                'issue' => '1',
            ],
        ]);
        $this->assertPageHasNoPhpError($missing->body, 'issue without acknowledgement');
        $this->assertStringContainsString('Type the acknowledgement exactly. A token was not created.', $missing->body);
        $this->assertStringNotContainsString('id="mcp-token"', $missing->body);

        $wrong = $launch['http']->request('POST', $action, [
            'form' => [
                'CSRF_TOKEN' => $csrf,
                'issue' => '1',
                'acknowledge' => 'i will protect this token',
            ],
        ]);
        $this->assertPageHasNoPhpError($wrong->body, 'issue with wrong acknowledgement');
        $this->assertStringContainsString('Type the acknowledgement exactly. A token was not created.', $wrong->body);
        $this->assertStringNotContainsString('id="mcp-token"', $wrong->body);
    }

    public function testShowDisplaysStoredTokenAndGenerateReplacesIt(): void
    {
        $launch = ApiFixtures::storeLaunch($this, 'mcp', ['identity' => 'learner1']);
        $launch['html'] = $this->withoutStoredToken($launch);
        $action = '';
        $phrase = '';
        if ( preg_match('/<form method="post" action="([^"]+)"/', $launch['html'], $match) ) {
            $action = html_entity_decode($match[1], ENT_QUOTES, 'UTF-8');
        }
        if ( preg_match('/id="mcp-acknowledge-phrase"[^>]*>([^<]*)</', $launch['html'], $match) ) {
            $phrase = html_entity_decode(trim($match[1]), ENT_QUOTES, 'UTF-8');
        }
        $csrf = $this->csrfToken($launch['html']);
        $this->assertNotSame('', $action);
        $this->assertSame('I will protect this token', $phrase);

        $created = $launch['http']->request('POST', $action, [
            'form' => [
                'CSRF_TOKEN' => $csrf,
                'issue' => '1',
                'acknowledge' => $phrase,
            ],
        ]);
        $this->assertPageHasNoPhpError($created->body, 'first token');
        $this->assertStringContainsString('Token created. It expires in seven days.', $created->body);
        $this->assertStringNotContainsString('id="mcp-token"', $created->body);

        $shown = $launch['http']->request('POST', $action, [
            'form' => [
                'CSRF_TOKEN' => $csrf,
                'show' => '1',
                'acknowledge' => $phrase,
            ],
        ]);
        $this->assertPageHasNoPhpError($shown->body, 'show token');
        $this->assertStringContainsString('This is your token. Copy it now.', $shown->body);
        $first = $this->tokenOnPage($shown->body);
        $fresh = ApiFixtures::storeLaunch($this, 'mcp', ['identity' => 'learner1']);
        $this->assertStringContainsString('name="show"', $fresh['html']);
        $this->assertStringNotContainsString('id="mcp-token"', $fresh['html']);
        $this->assertStringNotContainsString($first, $fresh['html']);

        $hidden = $launch['http']->request('GET', $action);
        $this->assertPageHasNoPhpError($hidden->body, 'reload hides token');
        $this->assertStringNotContainsString('id="mcp-token"', $hidden->body);
        $this->assertStringNotContainsString($first, $hidden->body);
        $this->assertStringContainsString('name="show"', $hidden->body);
        $this->assertStringContainsString('Generate new token', $hidden->body);
        // A second launch of this same student reuses the LTI session and rotates CSRF.
        $csrf = $this->csrfToken($hidden->body);
        $this->assertNotSame('', $csrf);

        $blocked = $launch['http']->request('POST', $action, [
            'form' => [
                'CSRF_TOKEN' => $csrf,
                'show' => '1',
            ],
        ]);
        $this->assertPageHasNoPhpError($blocked->body, 'show without acknowledgement');
        $this->assertStringContainsString('Type the acknowledgement exactly. The token was not shown.', $blocked->body);
        $this->assertStringNotContainsString('id="mcp-token"', $blocked->body);
        $this->assertStringNotContainsString($first, $blocked->body);

        $again = $launch['http']->request('POST', $action, [
            'form' => [
                'CSRF_TOKEN' => $csrf,
                'show' => '1',
                'acknowledge' => $phrase,
            ],
        ]);
        $this->assertPageHasNoPhpError($again->body, 'show token again');
        $this->assertSame($first, $this->tokenOnPage($again->body));

        $replaced = $launch['http']->request('POST', $action, [
            'form' => [
                'CSRF_TOKEN' => $csrf,
                'issue' => '1',
                'acknowledge' => $phrase,
            ],
        ]);
        $this->assertPageHasNoPhpError($replaced->body, 'replace token');
        $this->assertStringContainsString('New token created. It expires in seven days.', $replaced->body);
        $this->assertStringNotContainsString('id="mcp-token"', $replaced->body);
        $this->assertStringNotContainsString($first, $replaced->body);

        $shownNew = $launch['http']->request('POST', $action, [
            'form' => [
                'CSRF_TOKEN' => $csrf,
                'show' => '1',
                'acknowledge' => $phrase,
            ],
        ]);
        $this->assertPageHasNoPhpError($shownNew->body, 'show replaced token');
        $second = $this->tokenOnPage($shownNew->body);
        $this->assertNotSame($first, $second);

        $stillFirst = $this->mcp('tools/call', ['name' => 'whoami', 'arguments' => []], $first);
        $this->assertTrue($stillFirst['result']['isError'] ?? false);
        $this->assertSame('Authentication required.', $stillFirst['result']['content'][0]['text'] ?? null);
        $nowSecond = $this->mcp('tools/call', ['name' => 'whoami', 'arguments' => []], $second);
        $this->assertFalse($nowSecond['result']['isError'] ?? true);

        $deleted = $launch['http']->request('POST', $action, [
            'form' => [
                'CSRF_TOKEN' => $csrf,
                'delete' => '1',
            ],
        ]);
        $this->assertPageHasNoPhpError($deleted->body, 'delete token');
        $this->assertStringContainsString('The stored token was deleted.', $deleted->body);
        $this->assertStringNotContainsString('id="mcp-token"', $deleted->body);
        $this->assertStringNotContainsString('name="show"', $deleted->body);
        $this->assertStringNotContainsString('name="delete"', $deleted->body);
        $this->assertStringContainsString('>Generate token<', $deleted->body);
        $afterDelete = $this->mcp('tools/call', ['name' => 'whoami', 'arguments' => []], $second);
        $this->assertTrue($afterDelete['result']['isError'] ?? false);
        $this->assertSame('Authentication required.', $afterDelete['result']['content'][0]['text'] ?? null);
    }

    public function testExpiredTokenIsClearedAndThePageNamesTheDate(): void
    {
        $launch = ApiFixtures::storeLaunch($this, 'mcp', ['identity' => 'learner1']);
        $launch['html'] = $this->withoutStoredToken($launch);
        $action = '';
        $phrase = '';
        if ( preg_match('/<form method="post" action="([^"]+)"/', $launch['html'], $match) ) {
            $action = html_entity_decode($match[1], ENT_QUOTES, 'UTF-8');
        }
        if ( preg_match('/id="mcp-acknowledge-phrase"[^>]*>([^<]*)</', $launch['html'], $match) ) {
            $phrase = html_entity_decode(trim($match[1]), ENT_QUOTES, 'UTF-8');
        }
        $csrf = $this->csrfToken($launch['html']);
        $this->assertNotSame('', $action);
        $this->assertSame('I will protect this token', $phrase);

        $created = $launch['http']->request('POST', $action, [
            'form' => [
                'CSRF_TOKEN' => $csrf,
                'issue' => '1',
                'acknowledge' => $phrase,
            ],
        ]);
        $this->assertPageHasNoPhpError($created->body, 'issue before expiry');
        $shown = $launch['http']->request('POST', $action, [
            'form' => [
                'CSRF_TOKEN' => $csrf,
                'show' => '1',
                'acknowledge' => $phrase,
            ],
        ]);
        $this->assertPageHasNoPhpError($shown->body, 'show before expiry');
        $token = $this->tokenOnPage($shown->body);
        $who = $this->mcp('tools/call', ['name' => 'whoami', 'arguments' => []], $token);
        $this->assertFalse($who['result']['isError'] ?? true);
        $claims = $this->claims($token);
        $planted = $this->plantExpiredToken(
            (int) $claims['uid'],
            (string) $claims['idt'],
            (int) $claims['kid'],
            (string) ($claims['dep'] ?? '')
        );

        $dead = $this->mcp('tools/call', ['name' => 'whoami', 'arguments' => []], $planted['token']);
        $this->assertTrue($dead['result']['isError'] ?? false);
        $this->assertSame('Authentication required.', $dead['result']['content'][0]['text'] ?? null);

        $page = $launch['http']->request('GET', $action);
        $this->assertPageHasNoPhpError($page->body, 'expired token page');
        $this->assertStringContainsString('id="mcp-expired"', $page->body);
        $this->assertStringContainsString(
            'Your MCP token expired on ' . $planted['date'] . '. It has stopped working. Generate a new token and put it into your MCP client.',
            $page->body
        );
        $this->assertStringNotContainsString('name="show"', $page->body);
        $this->assertStringNotContainsString($planted['token'], $page->body);

        $again = $launch['http']->request('GET', $action);
        $this->assertStringContainsString('id="mcp-expired"', $again->body);
        $stillDead = $this->mcp('tools/call', ['name' => 'whoami', 'arguments' => []], $planted['token']);
        $this->assertSame('Authentication required.', $stillDead['result']['content'][0]['text'] ?? null);

        $csrf = $this->csrfToken($again->body);
        $replaced = $launch['http']->request('POST', $action, [
            'form' => [
                'CSRF_TOKEN' => $csrf,
                'issue' => '1',
                'acknowledge' => $phrase,
            ],
        ]);
        $this->assertPageHasNoPhpError($replaced->body, 'generate after expiry');
        $this->assertStringContainsString('Token created. It expires in seven days.', $replaced->body);
        $this->assertStringNotContainsString('id="mcp-expired"', $replaced->body);
    }

    /**
     * @return array{date: string, token: string}
     */
    private function plantExpiredToken(int $userId, string $sessionType, int $keyId, string $deployment): array
    {
        $root = dirname(__DIR__, 2);
        $file = tempnam(sys_get_temp_dir(), 'mcp-exp-');
        $this->assertNotFalse($file);
        $phpFile = $file . '.php';
        $this->assertTrue(rename($file, $phpFile));
        $job = var_export(array(
            'root' => $root,
            'userId' => $userId,
            'sessionType' => $sessionType,
            'keyId' => $keyId,
            'deployment' => $deployment,
        ), true);
        $code = <<<PHP
<?php
\$job = {$job};
require \$job['root'] . '/config.php';
\$now = time() - \\Tsugi\\Mcp\\Token::TTL - 120;
\$token = \\Tsugi\\Mcp\\Token::issue(\$job['sessionType'], \$job['userId'], \$job['keyId'], \$job['deployment'], \$now);
if ( ! is_string(\$token) ) {
    fwrite(STDERR, "issue failed\\n");
    exit(1);
}
\$claims = \\Tsugi\\Mcp\\Token::expiredClaims(\$token);
if ( ! is_array(\$claims) ) {
    fwrite(STDERR, "not expired\\n");
    exit(1);
}
if ( ! \\Tsugi\\Mcp\\StoredToken::save(\$job['userId'], \$token, \$claims['expires_at']) ) {
    fwrite(STDERR, "save failed\\n");
    exit(1);
}
echo 'MCP_EXPIRED_DATE' . "\\t" . date('F j, Y', \$claims['expires_at']) . "\\n";
echo 'MCP_EXPIRED_TOKEN' . "\\t" . \$token . "\\n";
PHP;
        $this->assertNotFalse(file_put_contents($phpFile, $code));
        $command = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($phpFile);
        $output = array();
        $status = 0;
        exec($command . ' 2>&1', $output, $status);
        unlink($phpFile);
        $date = '';
        $token = '';
        foreach ( $output as $line ) {
            if ( str_starts_with($line, 'MCP_EXPIRED_DATE' . "\t") ) {
                $date = substr($line, strlen('MCP_EXPIRED_DATE' . "\t"));
            }
            if ( str_starts_with($line, 'MCP_EXPIRED_TOKEN' . "\t") ) {
                $token = substr($line, strlen('MCP_EXPIRED_TOKEN' . "\t"));
            }
        }
        $this->assertSame(0, $status, "Could not plant an expired token.\n" . implode("\n", $output));
        $this->assertNotSame('', $date);
        $this->assertNotSame('', $token);
        return array(
            'date' => $date,
            'token' => $token,
        );
    }

    /**
     * @param array{http: mixed, html: string} $launch
     */
    private function withoutStoredToken(array $launch): string
    {
        if ( strpos($launch['html'], 'name="delete"') === false ) {
            return $launch['html'];
        }
        $action = '';
        $csrf = '';
        if ( preg_match('/<form method="post" action="([^"]+)"/', $launch['html'], $match) ) {
            $action = html_entity_decode($match[1], ENT_QUOTES, 'UTF-8');
        }
        if ( preg_match('/name="CSRF_TOKEN" value="([^"]+)"/', $launch['html'], $match) ) {
            $csrf = $match[1];
        }
        $this->assertNotSame('', $action);
        $this->assertNotSame('', $csrf);
        $deleted = $launch['http']->request('POST', $action, [
            'form' => [
                'CSRF_TOKEN' => $csrf,
                'delete' => '1',
            ],
        ]);
        $this->assertPageHasNoPhpError($deleted->body, 'clear stored token');
        $this->assertStringNotContainsString('name="show"', $deleted->body);
        return $deleted->body;
    }

    private function tokenOnPage(string $html): string
    {
        if ( ! preg_match('/id="mcp-token"[^>]*>\s*([^<]+)\s*<\/textarea>/', $html, $match) ) {
            $this->fail('Token was not shown.');
        }
        return trim($match[1]);
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     */
    private function mcp(string $method, array $params, ?string $token = null, string $query = ''): array
    {
        $headers = [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json, text/event-stream',
        ];
        if ( $token !== null ) {
            $headers['Authorization'] = 'Bearer ' . $token;
        }
        if ( $params === [] ) {
            $encodedParams = new stdClass();
        } else {
            foreach ( array('arguments', 'capabilities') as $key ) {
                if ( isset($params[$key]) && $params[$key] === [] ) {
                    $params[$key] = new stdClass();
                }
            }
            $encodedParams = $params;
        }
        $response = $this->http()->request('POST', 'mcp' . $query, [
            'headers' => $headers,
            'body' => json_encode([
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => $method,
                'params' => $encodedParams,
            ]),
        ]);
        $this->assertHttpStatus($response, 200, 'mcp ' . $method);
        $this->assertPageHasNoPhpError($response->body, 'mcp ' . $method);
        $json = $this->assertJsonObject($response, 'mcp ' . $method);
        if ( $token !== null ) {
            $this->assertStringNotContainsString($token, $response->body);
        }
        return $json;
    }

    /**
     * @return array{token: string, who: array<string, mixed>, http: mixed, action: string, html: string}
     */
    private function studentToken(string $identity, string $contextId, string $title, string $linkId): array
    {
        $launch = ApiFixtures::storeLaunch($this, 'mcp', [
            'identity' => $identity,
            'context_id' => $contextId,
            'context_title' => $title,
            'resource_link_id' => $linkId,
        ]);
        $this->assertStringContainsString($title, $launch['html'], $launch['html']);
        $this->assertStringContainsString('name="issue"', $launch['html']);
        $this->assertStringContainsString('name="acknowledge"', $launch['html']);

        $action = '';
        $csrf = '';
        $phrase = '';
        if ( preg_match('/<form method="post" action="([^"]+)"/', $launch['html'], $match) ) {
            $action = html_entity_decode($match[1], ENT_QUOTES, 'UTF-8');
        }
        if ( preg_match('/name="CSRF_TOKEN" value="([^"]+)"/', $launch['html'], $match) ) {
            $csrf = $match[1];
        }
        if ( preg_match('/id="mcp-acknowledge-phrase"[^>]*>([^<]*)</', $launch['html'], $match) ) {
            $phrase = html_entity_decode(trim($match[1]), ENT_QUOTES, 'UTF-8');
        }
        $this->assertNotSame('', $action);
        $this->assertNotSame('', $csrf);
        $this->assertSame('I will protect this token', $phrase);

        $issued = $launch['http']->request('POST', $action, [
            'form' => [
                'CSRF_TOKEN' => $csrf,
                'issue' => '1',
                'acknowledge' => $phrase,
                'user_id' => '1',
                'context_id' => '2',
                'key_id' => '3',
            ],
        ]);
        $this->assertPageHasNoPhpError($issued->body, 'issue token');
        $this->assertStringNotContainsString('could not be issued', $issued->body, $issued->excerpt());
        $this->assertStringNotContainsString('id="mcp-token"', $issued->body);

        $shown = $launch['http']->request('POST', $action, [
            'form' => [
                'CSRF_TOKEN' => $csrf,
                'show' => '1',
                'acknowledge' => $phrase,
            ],
        ]);
        $this->assertPageHasNoPhpError($shown->body, 'show token');
        if ( ! preg_match('/id="mcp-token"[^>]*>\s*([^<]+)\s*<\/textarea>/', $shown->body, $match) ) {
            $this->fail('Token was not shown. ' . $shown->excerpt());
        }
        $token = trim($match[1]);
        $who = $this->mcp('tools/call', ['name' => 'whoami', 'arguments' => []], $token);
        $structured = $who['result']['structuredContent'] ?? null;
        $this->assertIsArray($structured);
        $this->assertFalse($who['result']['isError'] ?? true);
        return [
            'token' => $token,
            'who' => $structured,
            'http' => $launch['http'],
            'action' => $action,
            'html' => $shown->body,
        ];
    }

    /**
     * @param array{http: mixed, action: string, html: string} $student
     */
    private function share(array $student, bool $on): void
    {
        $csrf = '';
        if ( preg_match('/name="CSRF_TOKEN" value="([^"]+)"/', $student['html'], $match) ) {
            $csrf = $match[1];
        }
        $this->assertNotSame('', $csrf);
        $saved = $student['http']->request('POST', $student['action'], [
            'form' => [
                'CSRF_TOKEN' => $csrf,
                $on ? 'share' : 'unshare' => '1',
            ],
        ]);
        $this->assertPageHasNoPhpError($saved->body, 'share course');
        $needle = $on ? 'This course is shared with MCP.' : 'This course is no longer shared with MCP.';
        $this->assertStringContainsString($needle, $saved->body, $saved->excerpt());
        if ( $on ) {
            $this->assertStringContainsString('name="unshare"', $saved->body);
            $this->assertStringContainsString('>Unshare<', $saved->body);
            $this->assertStringNotContainsString('name="share"', $saved->body);
        } else {
            $this->assertStringContainsString('name="share"', $saved->body);
            $this->assertStringContainsString('>Share<', $saved->body);
            $this->assertStringNotContainsString('name="unshare"', $saved->body);
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function courses(string $token): array
    {
        $call = $this->mcp('tools/call', ['name' => 'courses', 'arguments' => []], $token);
        $this->assertFalse($call['result']['isError'] ?? true);
        $courses = $call['result']['structuredContent']['courses'] ?? null;
        $this->assertIsArray($courses);
        return array_values($courses);
    }

    /**
     * @return array<string, mixed>
     */
    private function claims(string $token): array
    {
        $parts = explode('.', $token);
        $body = json_decode($this->b64($parts[1]), true);
        $this->assertIsArray($body);
        return $body;
    }

    /**
     * Re-sign one changed copy of a token this server already accepted.
     *
     * @param array<string, mixed> $claims
     */
    private function resign(array $claims): string
    {
        return JWT::encode($claims, ApiFixtures::dockerConfigValue('mcp_secret'), Token::ALG);
    }

    private function b64(string $segment): string
    {
        $padded = strtr($segment, '-_', '+/');
        $pad = strlen($padded) % 4;
        if ( $pad > 0 ) {
            $padded .= str_repeat('=', 4 - $pad);
        }
        $raw = base64_decode($padded, true);
        $this->assertIsString($raw);
        return $raw;
    }

    private function b64encode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /**
     * @param array<string, mixed> $call
     */
    private function assertToolError(array $call, string $text): void
    {
        $this->assertTrue($call['result']['isError'] ?? false, json_encode($call) ?: '');
        $this->assertSame($text, $call['result']['content'][0]['text'] ?? null);
    }

    private function contextIdFor(int $userId, string $title): int
    {
        $stmt = ApiFixtures::pdo()->prepare(
            'SELECT c.context_id
             FROM lti_context AS c
             JOIN lti_membership AS m ON m.context_id = c.context_id
             WHERE m.user_id = :uid AND c.title = :title AND c.deleted = 0 AND m.deleted = 0
             ORDER BY c.context_id DESC LIMIT 1'
        );
        $stmt->execute([':uid' => $userId, ':title' => $title]);
        $id = $stmt->fetchColumn();
        $this->assertNotFalse($id, 'No course row for '.$title);
        return (int) $id;
    }

    private function seedOutline(int $contextId, int $userId, string $secret): void
    {
        $pdo = ApiFixtures::pdo();
        $pdo->prepare('UPDATE lti_context SET manifest_id = NULL WHERE context_id = :cid')
            ->execute([':cid' => $contextId]);
        $pdo->prepare('DELETE FROM manifest WHERE context_id = :cid')
            ->execute([':cid' => $contextId]);
        $json = json_encode([
            'title' => 'OUTLINE-TITLE-'.$secret,
            'description' => 'OUTLINE-DESC-'.$secret,
            'modules' => [
                [
                    'title' => 'Visible week',
                    'anchor' => 'week',
                    'items' => [
                        [
                            'type' => 'html_page',
                            'title' => 'Syllabus',
                            'href' => '/pages/week-one-'.$secret,
                        ],
                        [
                            'type' => 'quiz',
                            'title' => 'LATE-QUIZ-'.$secret,
                            'quiz_id' => $this->seedQuiz($contextId, $userId, 'LATE-QUIZ-'.$secret, '2000-01-01 23:59:59', null),
                        ],
                        [
                            'type' => 'quiz',
                            'title' => 'SCORED-QUIZ-'.$secret,
                            'quiz_id' => $this->seedQuiz($contextId, $userId, 'SCORED-QUIZ-'.$secret, '2000-01-02 23:59:59', 0.4),
                        ],
                    ],
                ],
                [
                    'title' => 'HIDDEN-MODULE-'.$secret,
                    'anchor' => 'hidden',
                    'hidden' => true,
                    'items' => [
                        [
                            'type' => 'html_page',
                            'title' => 'Secret page',
                            'href' => '/pages/secret-'.$secret,
                        ],
                    ],
                ],
                [
                    'title' => 'LOGIN-MODULE-'.$secret,
                    'anchor' => 'members',
                    'login' => true,
                    'items' => [
                        [
                            'type' => 'html_page',
                            'title' => 'Members page',
                            'href' => '/pages/members-'.$secret,
                        ],
                    ],
                ],
            ],
        ], JSON_THROW_ON_ERROR);
        $insert = $pdo->prepare(
            'INSERT INTO manifest (context_id, version, title, manifest, user_id)
             VALUES (:cid, 1, :title, :json, :uid)'
        );
        $insert->execute([
            ':cid' => $contextId,
            ':title' => 'OUTLINE-TITLE-'.$secret,
            ':json' => $json,
            ':uid' => $userId,
        ]);
        $manifestId = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE lti_context SET manifest_id = :mid WHERE context_id = :cid')
            ->execute([':mid' => $manifestId, ':cid' => $contextId]);
        $navigation = json_encode([
            'items' => [
                ['id' => 'lessons', 'left' => true, 'available' => true],
                ['id' => 'content', 'left' => true, 'default' => true, 'available' => true],
                ['id' => 'outline', 'left' => true, 'available' => true],
            ],
        ], JSON_THROW_ON_ERROR);
        $pdo->prepare('UPDATE manifest SET navigation = :nav WHERE manifest_id = :mid')
            ->execute([':nav' => $navigation, ':mid' => $manifestId]);
    }

    private function seedQuiz(
        int $contextId,
        int $userId,
        string $title,
        string $due,
        ?float $grade
    ): int {
        $pdo = ApiFixtures::pdo();
        $quiz = $pdo->prepare(
            'INSERT INTO quiz1_quiz (context_id, user_id, title) VALUES (:cid, :uid, :title)'
        );
        $quiz->execute([':cid' => $contextId, ':uid' => $userId, ':title' => $title]);
        $quizId = (int) $pdo->lastInsertId();
        $key = 'quiz1:'.$quizId;
        $link = $pdo->prepare(
            'INSERT INTO lti_link
                (link_sha256, link_key, context_id, title, path, published, end_datetime)
             VALUES (:sha, :key, :cid, :title, :path, 1, :due)'
        );
        $link->execute([
            ':sha' => hash('sha256', $key),
            ':key' => $key,
            ':cid' => $contextId,
            ':title' => $title,
            ':path' => 'quiz1/'.$quizId,
            ':due' => $due,
        ]);
        $linkId = (int) $pdo->lastInsertId();
        $pdo->prepare('UPDATE quiz1_quiz SET link_id = :lid WHERE quiz_id = :qid')
            ->execute([':lid' => $linkId, ':qid' => $quizId]);
        if ( $grade !== null ) {
            $pdo->prepare(
                'INSERT INTO lti_result (link_id, user_id, grade) VALUES (:lid, :uid, :grade)'
            )->execute([':lid' => $linkId, ':uid' => $userId, ':grade' => $grade]);
        }
        return $quizId;
    }

    private function seedCourseMaterial(int $contextId, int $userId, string $secret): void
    {
        $pdo = ApiFixtures::pdo();
        $pdo->prepare('DELETE FROM pages WHERE context_id = :cid')->execute([':cid' => $contextId]);
        $pdo->prepare("DELETE FROM blob_file WHERE context_id = :cid AND backref = 'files'")
            ->execute([':cid' => $contextId]);

        $page = $pdo->prepare(
            'INSERT INTO pages
                (context_id, title, logical_key, body, published, is_main, is_front_page, user_id)
             VALUES
                (:cid, :title, :key, :body, :published, :main, 0, :uid)'
        );
        $page->execute([
            ':cid' => $contextId,
            ':title' => 'Week one',
            ':key' => 'week-one-'.$secret,
            ':body' => '<p>PUBLISHED-PAGE-'.$secret.'</p><p><a href="$IMS-CC-FILEBASE$files/Student/student-notes.txt">notes</a></p>',
            ':published' => 1,
            ':main' => 1,
            ':uid' => $userId,
        ]);
        $page->execute([
            ':cid' => $contextId,
            ':title' => 'Draft week',
            ':key' => 'draft-week-'.$secret,
            ':body' => '<p>DRAFT-PAGE-'.$secret.'</p>',
            ':published' => 0,
            ':main' => 0,
            ':uid' => $userId,
        ]);

        $linkId = $this->filesLink($contextId);
        $this->insertFile($contextId, $linkId, 'Student', 'student-notes.txt', 'STUDENT-NOTES-'.$secret, 'text/plain');
        $this->insertFile($contextId, $linkId, 'Public', 'public-notes.txt', 'PUBLIC-NOTES-'.$secret, 'text/plain');
        $this->insertFile($contextId, $linkId, '', 'handout.txt', 'HANDOUT-'.$secret, 'text/plain');
        $this->insertFile($contextId, $linkId, 'Private', 'instructor-notes.txt', 'INSTRUCTOR-ONLY-'.$secret, 'text/plain');
        $this->insertFile($contextId, $linkId, 'Student', 'diagram.png', "\x89PNG\r\n\x1a\n".$secret, 'image/png');
    }

    private function filesLink(int $contextId): int
    {
        $pdo = ApiFixtures::pdo();
        $sha = hash('sha256', 'lms:/files');
        $select = $pdo->prepare(
            'SELECT link_id FROM lti_link WHERE context_id = :cid AND link_sha256 = :sha'
        );
        $select->execute([':cid' => $contextId, ':sha' => $sha]);
        $id = $select->fetchColumn();
        if ( $id !== false ) {
            return (int) $id;
        }
        $insert = $pdo->prepare(
            'INSERT INTO lti_link (link_sha256, link_key, context_id, title, path)
             VALUES (:sha, :key, :cid, :title, :path)'
        );
        $insert->execute([
            ':sha' => $sha,
            ':key' => 'lms:/files',
            ':cid' => $contextId,
            ':title' => 'Files',
            ':path' => '/files',
        ]);
        return (int) $pdo->lastInsertId();
    }

    private function insertFile(
        int $contextId,
        int $linkId,
        string $folder,
        string $name,
        string $bytes,
        string $type
    ): void {
        $pdo = ApiFixtures::pdo();
        $sha = hash('sha256', $bytes);
        $select = $pdo->prepare('SELECT blob_id FROM blob_blob WHERE blob_sha256 = :sha');
        $select->execute([':sha' => $sha]);
        $blobId = $select->fetchColumn();
        if ( $blobId === false ) {
            $blob = $pdo->prepare('INSERT INTO blob_blob (blob_sha256, content) VALUES (:sha, :content)');
            $blob->execute([':sha' => $sha, ':content' => $bytes]);
            $blobId = $pdo->lastInsertId();
        }
        $file = $pdo->prepare(
            'INSERT INTO blob_file
                (file_sha256, context_id, link_id, backref, file_name, bytelen, contenttype, json, blob_id)
             VALUES
                (:sha, :cid, :lid, :backref, :name, :len, :type, :json, :bid)'
        );
        $file->execute([
            ':sha' => $sha,
            ':cid' => $contextId,
            ':lid' => $linkId,
            ':backref' => 'files',
            ':name' => $name,
            ':len' => strlen($bytes),
            ':type' => $type,
            ':json' => json_encode(['kind' => 'file', 'folder' => $folder]),
            ':bid' => $blobId,
        ]);
    }
}
