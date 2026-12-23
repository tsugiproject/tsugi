<?php

require_once "src/Services/Join/JoinRepository.php";
require_once "src/Config/ConfigInfo.php";

use Tsugi\Services\Join\JoinRepository;

class JoinRepositoryTest extends \PHPUnit\Framework\TestCase
{
    private $originalCFG;

    protected function setUp(): void
    {
        global $CFG;
        $this->originalCFG = $CFG;
        $CFG = new \Tsugi\Config\ConfigInfo(basename(__FILE__), 'http://localhost');
        $CFG->wwwroot = 'http://localhost/tsugi';
        $CFG->apphome = 'http://localhost/app';
    }

    protected function tearDown(): void
    {
        global $CFG;
        $CFG = $this->originalCFG;
    }

    public function testNormalizePinAcceptsLettersAndDigits()
    {
        $this->assertSame('ab12', JoinRepository::normalizePin(' ab12 '));
        $this->assertFalse(JoinRepository::normalizePin('abc'));
        $this->assertFalse(JoinRepository::normalizePin('bad pin'));
        $this->assertFalse(JoinRepository::normalizePin('toolongpinvalue12'));
    }

    public function testTokenFromPastedUrl()
    {
        $token = 'aabbccddeeff00112233445566778899';
        $this->assertSame($token, JoinRepository::normalizeToken(strtoupper($token)));
        $this->assertSame($token, JoinRepository::tokenFromInput('https://example.test/join/'.$token));
        $this->assertSame($token, JoinRepository::tokenFromInput($token));
        $this->assertSame('', JoinRepository::tokenFromInput('not-a-token'));
    }

    public function testJoinUrlUsesApphome()
    {
        $token = 'aabbccddeeff00112233445566778899';
        $this->assertSame('http://localhost/app/join/'.$token, JoinRepository::joinUrl($token));
    }

    public function testExpiryDateCannotExceedOneWeek()
    {
        $ok = JoinRepository::expiresAtFromDate(JoinRepository::todayDate());
        $this->assertNotFalse($ok);
        $tooFar = date('Y-m-d', time() + 10 * 86400);
        $this->assertFalse(JoinRepository::expiresAtFromDate($tooFar));
        $past = date('Y-m-d', time() - 2 * 86400);
        $this->assertFalse(JoinRepository::expiresAtFromDate($past));
    }

    public function testPinMatchesAndOpenWindow()
    {
        $row = array(
            'pin' => '246810',
            'expires_at' => date('Y-m-d H:i:s', time() + 3600),
        );
        $this->assertTrue(JoinRepository::pinMatches($row, '246810'));
        $this->assertFalse(JoinRepository::pinMatches($row, '000000'));
        $this->assertTrue(JoinRepository::isOpen($row));
        $row['expires_at'] = date('Y-m-d H:i:s', time() - 60);
        $this->assertFalse(JoinRepository::isOpen($row));
        $row['join_open'] = 0;
        $this->assertFalse(JoinRepository::isOpen($row));
        $row['join_open'] = 1;
        $this->assertTrue(JoinRepository::isOpen($row));
        $row['enabled'] = 0;
        unset($row['join_open']);
        $row['expires_at'] = date('Y-m-d H:i:s', time() + 3600);
        $this->assertFalse(JoinRepository::isOpen($row));
        $this->assertTrue(JoinRepository::isUnexpired($row));
        $row['enabled'] = 1;
        $this->assertTrue(JoinRepository::isOpen($row));
    }
}
