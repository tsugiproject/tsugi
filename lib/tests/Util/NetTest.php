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

    public function testIntegerHost() {
        $this->assertSame('absent', Net::integerHost('video.example.com')['kind']);
        $this->assertSame('absent', Net::integerHost('8.8.8.8')['kind']);
        $this->assertSame('absent', Net::integerHost('0177.0.0.1')['kind']);
        $this->assertSame('absent', Net::integerHost('2130706433 ')['kind']);
        $this->assertSame('absent', Net::integerHost('+2130706433')['kind']);
        $this->assertSame('absent', Net::integerHost(null)['kind']);
        $this->assertSame('absent', Net::integerHost('')['kind']);

        foreach ( array(
            '0',
            '00',
            '0127',
            '2130706433',
            '134744072',
            '1200000001',
            '4294967295',
            '4294967296',
            '01200000001',
            '017700000001',
            '01002004010',
            '17700000001',
            '99999999999',
        ) as $host ) {
            $got = Net::integerHost($host);
            $this->assertSame('rejected', $got['kind'], $host);
            $this->assertArrayNotHasKey('address', $got, $host);
        }
    }

    public function testFetchTarget() {
        $this->assertTrue(Net::absoluteHttpUrl('https://video.example.com/a'));
        $this->assertTrue(Net::absoluteHttpUrl('http://[::1]/catalog.json'));
        $this->assertFalse(Net::absoluteHttpUrl('file:///etc/passwd'));
        $this->assertFalse(Net::absoluteHttpUrl('http://user:pass@localhost/catalog.json'));
        $this->assertSame('example.com', Net::urlHost('HTTP://Example.COM/a'));
        $this->assertSame('::1', Net::urlHost('http://[::1]/catalog.json'));

        $this->assertSame('empty', Net::fetchTarget('   ')['reason']);
        $this->assertSame('scheme', Net::fetchTarget('file:///etc/passwd')['reason']);
        $this->assertSame('scheme', Net::fetchTarget('http://user:pass@localhost/catalog.json')['reason']);

        $public = Net::fetchTarget('http://8.8.8.8/catalog.json');
        $this->assertSame('ok', $public['reason']);
        $this->assertSame('8.8.8.8', $public['host']);
        $this->assertSame(array('8.8.8.8'), $public['ips']);

        $mapped = Net::fetchTarget('http://[::ffff:8.8.8.8]/catalog.json', true);
        $this->assertSame('ok', $mapped['reason']);
        $this->assertSame(array('::ffff:8.8.8.8'), $mapped['ips']);

        $local = Net::fetchTarget('http://127.0.0.1/catalog.json', true);
        $this->assertSame('ok', $local['reason']);
        $this->assertSame(array('127.0.0.1'), $local['ips']);
        $this->assertSame('ok', Net::fetchTarget('http://10.1.2.3/catalog.json', true)['reason']);
        $this->assertSame('ok', Net::fetchTarget('http://[::1]/catalog.json', true)['reason']);

        foreach ( array(
            'http://127.0.0.1/catalog.json',
            'http://10.1.2.3/catalog.json',
            'http://[::1]/catalog.json',
            'http://2130706433/catalog.json',
            'http://134744072/catalog.json',
            'http://01200000001/catalog.json',
            'http://0177.0.0.1/catalog.json',
            'http://127.1/catalog.json',
            'http://169.254.169.254/latest/',
            'http://[::ffff:169.254.169.254]/latest/',
            'http://[::ffff:127.0.0.1]/catalog.json',
            'http://100.64.0.1/catalog.json',
            'http://224.0.0.1/catalog.json',
        ) as $blocked ) {
            $this->assertSame('blocked', Net::fetchTarget($blocked)['reason'], $blocked);
            $this->assertSame(array(), Net::fetchTarget($blocked)['ips'], $blocked);
        }
        foreach ( array(
            'http://2130706433/catalog.json',
            'http://01200000001/catalog.json',
            'http://0177.0.0.1/catalog.json',
            'http://127.1/catalog.json',
            'http://169.254.169.254/latest/',
            'http://100.64.0.1/catalog.json',
        ) as $stillBlocked ) {
            $this->assertSame('blocked', Net::fetchTarget($stillBlocked, true)['reason'], $stillBlocked);
        }
        $this->assertFalse(Net::addressAllowedForFetch('127.0.0.1'));
        $this->assertTrue(Net::addressAllowedForFetch('127.0.0.1', true));
        $this->assertFalse(Net::addressAllowedForFetch('169.254.169.254', true));
        $this->assertFalse(Net::addressAllowedForFetch('127.0.0.1', 'true'));
        $this->assertTrue(Net::addressAllowedForFetch('8.8.8.8'));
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
