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

    private function prefix(string $bytes, int $max) {
        $method = new ReflectionMethod(CourseMaterial::class, 'utf8Prefix');
        return $method->invoke(null, $bytes, $max);
    }
}
