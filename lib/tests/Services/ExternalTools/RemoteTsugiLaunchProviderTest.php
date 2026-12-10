<?php

namespace Tsugi\Tests\Services\ExternalTools;

use PHPUnit\Framework\TestCase;
use Tsugi\Services\ExternalTools\RemoteTsugiLaunchProvider;

class RemoteTsugiLaunchProviderTest extends TestCase
{
    public function testBuildCopiesLaunchAndAddsCallback(): void
    {
        $provider = new RemoteTsugiLaunchProvider();
        $launch = $provider->build(
            array(
                'user_id' => 42,
                'context_id' => 7,
            ),
            'https://remote.example/launch',
            'https://tsugi.example/api/rpc.php?PHPSESSID=abc123',
            'encrypted-token'
        );

        $this->assertSame('https://remote.example/launch', $launch->launch_url);
        $this->assertSame(42, $launch->jwt_claim['lti']['user_id']);
        $this->assertSame(7, $launch->jwt_claim['lti']['context_id']);
        $this->assertSame(
            'https://tsugi.example/api/rpc.php?PHPSESSID=abc123',
            $launch->jwt_claim['callback']['endpoint']
        );
        $this->assertSame('encrypted-token', $launch->jwt_claim['callback']['token']);
        $this->assertSame(array('button' => 'Go'), $launch->extra);
    }

    public function testBuildEnablesDebugModeWhenRequested(): void
    {
        $provider = new RemoteTsugiLaunchProvider();
        $launch = $provider->build(
            array('user_id' => 42),
            'https://remote.example/launch?debug=true',
            'https://tsugi.example/api/rpc.php',
            'encrypted-token'
        );

        $this->assertTrue($launch->debug);
    }

    public function testBuildSendsBinaryGuidsAsHex(): void
    {
        $hex = '550e8400e29b41d4a716446655440000';
        $binary = hex2bin($hex);
        $upper = strtoupper($hex);
        $launchData = array(
            'user_id' => 42,
            'user_guid' => $binary,
            'for_user_guid' => $binary,
            'key_guid' => $binary,
            'context_guid' => $binary,
            'link_guid' => $upper,
            'user_displayname' => 'José',
        );

        $provider = new RemoteTsugiLaunchProvider();
        $launch = $provider->build(
            $launchData,
            'https://remote.example/launch',
            'https://tsugi.example/api/rpc.php',
            'encrypted-token'
        );

        $lti = $launch->jwt_claim['lti'];
        $this->assertSame($hex, $lti['user_guid']);
        $this->assertSame($hex, $lti['for_user_guid']);
        $this->assertSame($hex, $lti['key_guid']);
        $this->assertSame($hex, $lti['context_guid']);
        $this->assertSame($hex, $lti['link_guid']);
        $this->assertSame('José', $lti['user_displayname']);
        $this->assertSame($binary, $launchData['user_guid']);
        $this->assertIsString(json_encode($launch->jwt_claim, JSON_UNESCAPED_SLASHES));
    }

    public function testBuildReplacesInvalidUtf8InsteadOfFailing(): void
    {
        $provider = new RemoteTsugiLaunchProvider();
        $launch = $provider->build(
            array(
                'user_displayname' => "Jos\xE9",
                'context_title' => "ok",
            ),
            'https://remote.example/launch',
            'https://tsugi.example/api/rpc.php',
            'encrypted-token'
        );

        $name = $launch->jwt_claim['lti']['user_displayname'];
        $this->assertIsString($name);
        $this->assertSame(1, preg_match('//u', $name));
        $this->assertSame('ok', $launch->jwt_claim['lti']['context_title']);
        $encoded = json_encode($launch->jwt_claim, JSON_UNESCAPED_SLASHES);
        $this->assertIsString($encoded);
        $this->assertNotFalse($encoded);
    }
}
