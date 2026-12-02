<?php

use Firebase\JWT\JWT;
use Tsugi\Config\ConfigInfo;
use Tsugi\Core\ReqScope;
use Tsugi\Mcp\Token;

class TokenTest extends \PHPUnit\Framework\TestCase
{
    private string $secret = 'unit-test-mcp-secret-not-a-cookie-secret-48bytes';

    protected function setUp(): void
    {
        global $CFG;
        $CFG = new ConfigInfo('/tmp/tsugi', 'https://mcp.example/tsugi');
        $CFG->mcp_secret = $this->secret;
        $CFG->cookiesecret = 'different-cookie-secret-value-32ch';
        JWT::$timestamp = null;
    }

    protected function tearDown(): void
    {
        JWT::$timestamp = null;
    }

    public function testRoundTripKeepsTheSignedIdentity(): void
    {
        $now = 1_700_000_000;
        $token = Token::issue(ReqScope::SESSION_LTI, 42, 3, 'deploy-1', $now);
        $this->assertIsString($token);

        $claims = Token::verify($token, $now + 10);
        $this->assertIsArray($claims);
        $this->assertSame(ReqScope::SESSION_LTI, $claims['session_type']);
        $this->assertSame(42, $claims['user_id']);
        $this->assertArrayNotHasKey('context_id', $claims);
        $this->assertSame(3, $claims['key_id']);
        $this->assertSame('deploy-1', $claims['deployment']);
        $this->assertSame($now + Token::TTL, $claims['expires_at']);
        $payload = $this->payload($token);
        $this->assertArrayNotHasKey('ctx', $payload);
        $this->assertSame('https://mcp.example/tsugi', $payload['iss']);
        $this->assertSame('https://mcp.example/tsugi/mcp', $payload['aud']);
        $this->assertSame(Token::SCOPE, $payload['scope']);
    }

    public function testPlaceholderAndSharedCookieSecretAreRefused(): void
    {
        global $CFG;
        $CFG->mcp_secret = Token::PLACEHOLDER;
        $this->assertNull(Token::issue(ReqScope::SESSION_LTI, 1, 1, ''));

        $CFG->mcp_secret = 'short';
        $this->assertNull(Token::secret());

        $CFG->mcp_secret = $CFG->cookiesecret;
        $this->assertNull(Token::secret());
    }

    public function testModifiedPayloadIsRejected(): void
    {
        $token = Token::issue(ReqScope::SESSION_LTI, 42, 3, '', 1_700_000_000);
        $this->assertIsString($token);
        $parts = explode('.', $token);
        $body = $this->payload($token);
        $body['uid'] = 99;
        $parts[1] = $this->encode($body);
        $tampered = implode('.', $parts);

        $this->assertNull(Token::verify($tampered, 1_700_000_010));
    }

    public function testExpiredTokenIsRejected(): void
    {
        $now = 1_700_000_000;
        $token = Token::issue(ReqScope::SESSION_GOOGLE, 5, 8, '', $now);
        $this->assertIsString($token);
        $this->assertIsArray(Token::verify($token, $now + Token::TTL - 5));
        $this->assertNull(Token::expiredClaims($token, $now + Token::TTL - 5));
        $this->assertNull(Token::verify($token, $now + Token::TTL));
        $expired = Token::expiredClaims($token, $now + Token::TTL);
        $this->assertIsArray($expired);
        $this->assertSame(5, $expired['user_id']);
        $this->assertSame(8, $expired['key_id']);
        $this->assertSame($now + Token::TTL, $expired['expires_at']);

        $parts = explode('.', $token);
        $body = $this->payload($token);
        $body['uid'] = 99;
        $parts[1] = $this->encode($body);
        $this->assertNull(Token::expiredClaims(implode('.', $parts), $now + Token::TTL));
    }

    public function testOtherInstallationIsRejected(): void
    {
        global $CFG;
        $token = Token::issue(ReqScope::SESSION_LTI, 5, 8, '', 1_700_000_000);
        $this->assertIsString($token);
        $CFG->wwwroot = 'https://other.example/tsugi';
        $this->assertNull(Token::verify($token, 1_700_000_010));
    }

    public function testWrongAlgorithmAndScopeAreRejected(): void
    {
        $now = 1_700_000_000;
        $claims = array(
            'jti' => bin2hex(random_bytes(16)),
            'idt' => ReqScope::SESSION_LTI,
            'uid' => 5,
            'kid' => 8,
            'dep' => '',
            'iss' => 'https://mcp.example/tsugi',
            'aud' => 'https://mcp.example/tsugi/mcp',
            'iat' => $now,
            'nbf' => $now,
            'exp' => $now + Token::TTL,
            'scope' => 'mcp:admin',
        );
        $widened = JWT::encode($claims, $this->secret, Token::ALG);
        $this->assertNull(Token::verify($widened, $now + 1));

        $otherAlg = JWT::encode($claims, $this->secret, 'HS384');
        $this->assertNull(Token::verify($otherAlg, $now + 1));

        $header = $this->encode(array('alg' => 'none', 'typ' => 'JWT'));
        $body = $this->encode($claims);
        $this->assertNull(Token::verify($header . '.' . $body . '.', $now + 1));
    }

    public function testUnknownSessionTypeIsRejected(): void
    {
        $this->assertNull(Token::issue('admin', 5, 8, ''));
        $this->assertNull(Token::issue(ReqScope::SESSION_PLUS, 5, 8, ''));
        $withCourse = array(
            'jti' => bin2hex(random_bytes(16)),
            'idt' => ReqScope::SESSION_LTI,
            'uid' => 5,
            'ctx' => 6,
            'kid' => 8,
            'dep' => '',
            'iss' => 'https://mcp.example/tsugi',
            'aud' => 'https://mcp.example/tsugi/mcp',
            'iat' => 1_700_000_000,
            'nbf' => 1_700_000_000,
            'exp' => 1_700_000_000 + Token::TTL,
            'scope' => Token::SCOPE,
        );
        $courseToken = JWT::encode($withCourse, $this->secret, Token::ALG);
        $this->assertNull(Token::verify($courseToken, 1_700_000_010));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(string $jwt): array
    {
        $parts = explode('.', $jwt);
        $json = json_decode($this->decode($parts[1]), true);
        $this->assertIsArray($json);
        return $json;
    }

    /**
     * @param array<string, mixed> $value
     */
    private function encode(array $value): string
    {
        $json = json_encode($value);
        $this->assertIsString($json);
        return rtrim(strtr(base64_encode($json), '+/', '-_'), '=');
    }

    private function decode(string $segment): string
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
}
