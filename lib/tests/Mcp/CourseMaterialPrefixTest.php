<?php

use Tsugi\Mcp\CourseMaterial;

class CourseMaterialPrefixTest extends \PHPUnit\Framework\TestCase
{
    public function testUtf8PrefixDropsACharacterThatDoesNotFit() {
        $this->assertSame('aaaaaaa', $this->prefix("aaaaaaa\xC3\xA9", 8));
    }

    public function testUtf8PrefixDropsACutOffCharacterPastTheLimit() {
        $this->assertSame('aaaaaaaa', $this->prefix("aaaaaaaa\xC3", 8));
    }

    public function testUtf8PrefixKeepsInvalidBytesInsideTheLimit() {
        $kept = $this->prefix("aa\xFFaaaMORE", 6);
        $this->assertStringContainsString("\xFF", $kept);
        $this->assertSame(6, strlen($kept));
    }

    public function testUtf8PrefixLeavesAShortValidStringAlone() {
        $this->assertSame("caf\xC3\xA9", $this->prefix("caf\xC3\xA9", 8));
    }

    public function testAcceptedPrefixKeepsTextCutBeforeACharacter() {
        $this->assertSame('aaaaaaa', $this->accepted("aaaaaaa\xC3\xA9", 8));
    }

    public function testAcceptedPrefixRejectsContinuationBytesInsideTheLimit() {
        $this->assertNull($this->accepted("aaaaa\x80\x80\x80\x80\x80\x80", 8));
    }

    public function testAcceptedPrefixIgnoresBytesPastTheLimit() {
        $this->assertSame('aaaaaaaa', $this->accepted("aaaaaaaa\x80\x80\x80", 8));
    }

    private function prefix(string $bytes, int $max) {
        $method = new ReflectionMethod(CourseMaterial::class, 'utf8Prefix');
        return $method->invoke(null, $bytes, $max);
    }

    private function accepted(string $bytes, int $max) {
        $method = new ReflectionMethod(CourseMaterial::class, 'acceptedPrefix');
        return $method->invoke(null, $bytes, $max);
    }
}
