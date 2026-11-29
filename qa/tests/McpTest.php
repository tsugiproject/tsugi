<?php

require_once __DIR__ . '/Support/ApiTestCase.php';
require_once __DIR__ . '/Support/ApiFixtures.php';

use Firebase\JWT\JWT;
use Tsugi\Config\ConfigInfo;
use Tsugi\Core\ReqScope;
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
        $this->assertSame(['courses', 'ping', 'whoami'], $names);
        foreach ( $tools as $tool ) {
            $this->assertSame([], $tool['inputSchema']['required'] ?? []);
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

        $query = $this->mcp(
            'tools/call',
            ['name' => 'whoami', 'arguments' => []],
            null,
            '?access_token=' . rawurlencode($this->forge())
        );
        $this->assertTrue($query['result']['isError'] ?? false);

        $courses = $this->mcp('tools/call', ['name' => 'courses', 'arguments' => []]);
        $this->assertTrue($courses['result']['isError'] ?? false);
        $this->assertSame('Authentication required.', $courses['result']['content'][0]['text'] ?? null);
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
        $parts = explode('.', $sue['token']);
        $body = json_decode($this->b64($parts[1]), true);
        $this->assertIsArray($body);
        $this->assertArrayNotHasKey('ctx', $body);
        $body['uid'] = $body['uid'] + 1;
        $parts[1] = $this->b64encode((string) json_encode($body));
        $tampered = $this->mcp('tools/call', ['name' => 'whoami', 'arguments' => []], implode('.', $parts));
        $this->assertTrue($tampered['result']['isError'] ?? false);

        $expired = $this->mcp('tools/call', [
            'name' => 'whoami',
            'arguments' => [],
        ], $this->forge(time() - Token::TTL - 60));
        $this->assertTrue($expired['result']['isError'] ?? false);

        $foreign = $this->mcp('tools/call', [
            'name' => 'whoami',
            'arguments' => [],
        ], $this->forge(time(), 'https://other.example/tsugi'));
        $this->assertTrue($foreign['result']['isError'] ?? false);

        $missing = $this->mcp('tools/call', ['name' => 'whoami', 'arguments' => []], $this->forge());
        $this->assertTrue($missing['result']['isError'] ?? false);

        $widened = $this->mcp('tools/call', [
            'name' => 'whoami',
            'arguments' => [],
        ], $this->forgeScope('mcp:admin'));
        $this->assertTrue($widened['result']['isError'] ?? false);

        $courseScoped = $this->mcp('tools/call', [
            'name' => 'whoami',
            'arguments' => [],
        ], $this->forgeScope(Token::SCOPE, true));
        $this->assertTrue($courseScoped['result']['isError'] ?? false);
    }

    public function testInstructorPageDoesNotIssueAToken(): void
    {
        $launch = ApiFixtures::storeLaunch($this, 'mcp', ['identity' => 'instructor']);
        $this->assertStringContainsString('Instructors do not create tokens here.', $launch['html']);
        $this->assertStringNotContainsString('name="issue"', $launch['html']);
        $this->assertStringNotContainsString('name="save_share"', $launch['html']);
        $this->assertStringNotContainsString('id="mcp-token"', $launch['html']);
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

        $issued = $launch['http']->request('POST', $action, [
            'form' => [
                'CSRF_TOKEN' => $csrf,
                'issue' => '1',
                'user_id' => '1',
                'context_id' => '2',
                'key_id' => '3',
            ],
        ]);
        $this->assertPageHasNoPhpError($issued->body, 'issue token');
        $this->assertStringNotContainsString('could not be issued', $issued->body, $issued->excerpt());
        if ( ! preg_match('/id="mcp-token"[^>]*>\s*([^<]+)\s*<\/textarea>/', $issued->body, $match) ) {
            $this->fail('Token was not shown. ' . $issued->excerpt());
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
            'html' => $issued->body,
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
                'save_share' => '1',
                'share' => $on ? '1' : '0',
            ],
        ]);
        $this->assertPageHasNoPhpError($saved->body, 'share course');
        $needle = $on ? 'This course is shared with MCP.' : 'This course is no longer shared with MCP.';
        $this->assertStringContainsString($needle, $saved->body, $saved->excerpt());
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

    private function forge(?int $now = null, ?string $issuer = null): string
    {
        global $CFG;
        $saved = $CFG ?? null;
        $base = $issuer ?? rtrim(self::siteBase(), '/');
        $CFG = new ConfigInfo(dirname(__DIR__, 2), $base);
        $CFG->mcp_secret = ApiFixtures::dockerConfigValue('mcp_secret');
        $CFG->cookiesecret = 'different-cookie-secret-value-32ch';
        $now = $now ?? time();
        $token = Token::issue(ReqScope::SESSION_LTI, 999999991, 999999993, '', $now);
        $CFG = $saved;
        $this->assertIsString($token);
        return $token;
    }

    private function forgeScope(string $scope, bool $course = false): string
    {
        $now = time();
        $secret = ApiFixtures::dockerConfigValue('mcp_secret');
        $issuer = rtrim(self::siteBase(), '/');
        $claims = [
            'jti' => bin2hex(random_bytes(16)),
            'idt' => ReqScope::SESSION_LTI,
            'uid' => 999999991,
            'kid' => 999999993,
            'dep' => '',
            'iss' => $issuer,
            'aud' => $issuer . '/mcp',
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + Token::TTL,
            'scope' => $scope,
        ];
        if ( $course ) {
            $claims['ctx'] = 999999992;
        }
        return JWT::encode($claims, $secret, Token::ALG);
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
}
