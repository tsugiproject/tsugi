<?php

require_once "src/Util/Net.php";

use \Tsugi\Util\Net;
use \Tsugi\Util\U;

class NetTest extends \PHPUnit\Framework\TestCase
{
    public function testGet() {
        $stuff = Net::doGet("https://www.dr-chuck.com/page1.htm");
        // Handle rate limiting or network failures gracefully in CI
        if ($stuff === false || empty($stuff)) {
            $this->markTestSkipped('External HTTP request failed (likely rate limiting in CI)');
            return;
        }
        $this->assertStringContainsStringIgnoringCase("The First Page",$stuff);
    }

    public function testGetCurl() {
        global $LastCurlError;
        $stuff = Net::getCurl("https://www.dr-chuck.com/page1.htm");
        // Handle rate limiting or network failures gracefully in CI
        if ($stuff === false || empty($stuff) || $LastCurlError) {
            $this->markTestSkipped('External HTTP request failed (likely rate limiting in CI)');
            return;
        }
        $this->assertStringContainsStringIgnoringCase("The First Page",$stuff);
        $this->assertFalse($LastCurlError);
    }

    public function testGetCurlFail() {
        global $LastCurlError;
        // Wow - AT&T fakes a domain response - Thanks AT&T
        $stuff = Net::getCurl("https://fail.lkdfjdfljfdlj1298.com/page1.htm");
        $this->assertTrue(is_string($LastCurlError));
    }

    public function testGetIP() {
        $stuff = Net::getIP("https://www.dr-chuck.com/page1.htm");
        $this->assertNull($stuff);
    }

    public function testRoutable() {
        $this->assertFalse(Net::isRoutable('bob'));
        $this->assertFalse(Net::isRoutable('172.20.5.5'));
        $this->assertFalse(Net::isRoutable('10.20.5.5'));
        $this->assertFalse(Net::isRoutable('192.168.5.5'));
        $this->assertTrue(Net::isRoutable('120.138.20.36'));
        $this->assertTrue(Net::isRoutable('35.8.1.10'));
        $this->assertTrue(Net::isRoutable('141.8.1.10'));
    }

    public function testDangerousAddress() {
        foreach ( array(
            'bob',
            '127.0.0.1',
            '10.1.2.3',
            '172.16.5.5',
            '192.168.1.1',
            '169.254.169.254',
            '100.64.0.1',
            '192.0.2.1',
            '198.18.0.1',
            '203.0.113.1',
            '224.0.0.1',
            '::1',
            'fc00::1',
            'fe80::1',
            'ff02::1',
            '100::1',
            '::ffff:127.0.0.1',
            '::ffff:10.0.0.1',
            '::ffff:169.254.169.254',
        ) as $ip ) {
            $this->assertTrue(Net::isDangerousAddress($ip), $ip);
        }
        $this->assertFalse(Net::isDangerousAddress('8.8.8.8'));
        $this->assertFalse(Net::isDangerousAddress('1.1.1.1'));
        $this->assertFalse(Net::isDangerousAddress('::ffff:8.8.8.8'));

        $this->assertTrue(Net::isLocalAddress('127.0.0.1'));
        $this->assertTrue(Net::isLocalAddress('10.1.2.3'));
        $this->assertTrue(Net::isLocalAddress('::1'));
        $this->assertTrue(Net::isLocalAddress('fd00::1'));
        $this->assertTrue(Net::isLocalAddress('::ffff:192.168.1.1'));
        $this->assertFalse(Net::isLocalAddress('169.254.169.254'));
        $this->assertFalse(Net::isLocalAddress('100.64.0.1'));
        $this->assertFalse(Net::isLocalAddress('8.8.8.8'));
        $this->assertFalse(Net::isLocalAddress('bob'));

        // isRoutable is the looser client-address check. These are public to
        // that check and still dangerous as a fetch target.
        $this->assertTrue(Net::isRoutable('100.64.0.1'));
        $this->assertTrue(Net::isDangerousAddress('100.64.0.1'));
        $this->assertTrue(Net::isRoutable('::ffff:127.0.0.1'));
        $this->assertTrue(Net::isDangerousAddress('::ffff:127.0.0.1'));
    }

    public function testUserAgent() {
        $ua = Net::getUserAgent();
        $this->assertStringContainsString('Tsugi/', $ua);
        $this->assertStringContainsString('PHP/', $ua);

        $withUa = Net::ensureUserAgentHeader("Accept: application/json");
        $this->assertStringContainsString('Accept: application/json', $withUa);
        $this->assertStringContainsString('User-Agent: ', $withUa);

        $existing = Net::ensureUserAgentHeader("User-Agent: Custom/1.0\r\nAccept: text/plain");
        $this->assertStringContainsString('User-Agent: Custom/1.0', $existing);
        $this->assertEquals(1, preg_match_all('/User-Agent:/i', $existing));
    }

    public function testParseHeadersIgnoreCase() {
        // HTTP/2 lowercases header names (RFC 9113). parseHeaders() does not
        // rewrite keys, so 'Link' is absent and getIgnoreCase() is required.
        $raw = "HTTP/2 200\ncontent-type: application/vnd.ims.lti-nrps.v2.membershipcontainer+json\nlink: </api/lti/courses/1/names_and_roles?page=2>; rel=\"next\"\n\n";
        $headers = Net::parseHeaders($raw);
        $this->assertNull(U::get($headers, 'Link'));
        $this->assertEquals('</api/lti/courses/1/names_and_roles?page=2>; rel="next"', U::getIgnoreCase($headers, 'Link'));
        $this->assertEquals('application/vnd.ims.lti-nrps.v2.membershipcontainer+json', U::getIgnoreCase($headers, 'Content-Type'));
    }

}
