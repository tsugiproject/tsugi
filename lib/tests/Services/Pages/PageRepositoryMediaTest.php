<?php

require_once __DIR__ . '/../../../src/Services/Pages/PageRepository.php';

use Tsugi\Services\Pages\PageRepository;

/**
 * Titles on embedded video frames. These stay on the public render method
 * because the student page and the accessibility preview share it.
 */
class PageRepositoryMediaTest extends \PHPUnit\Framework\TestCase
{
    public function testYoutubeEmbedWithoutATitleGetsOne()
    {
        $html = PageRepository::renderEmbeddedMedia(
            '<iframe src="https://www.youtube.com/embed/abcdef"></iframe>'
        );
        $this->assertStringContainsString('title="Embedded video"', $html);
    }

    public function testVimeoEmbedWithoutATitleGetsOne()
    {
        $html = PageRepository::renderEmbeddedMedia(
            '<iframe src="https://player.vimeo.com/video/123456789"></iframe>'
        );
        $this->assertStringContainsString('title="Embedded video"', $html);
    }

    public function testOembedBecomesATitledIframe()
    {
        $html = PageRepository::renderEmbeddedMedia(
            '<oembed url="https://www.youtube.com/watch?v=dQw4w9WgXcQ"></oembed>'
        );
        $this->assertStringContainsString('youtube.com/embed/dQw4w9WgXcQ', $html);
        $this->assertStringContainsString('title="Embedded video"', $html);
        $this->assertStringNotContainsString('<oembed', $html);
    }

    public function testEmptyAriaLabelDoesNotHideARealTitle()
    {
        $html = PageRepository::renderEmbeddedMedia(
            '<iframe src="https://www.youtube.com/embed/abcdef" aria-label="" title="Lecture introduction"></iframe>'
        );
        $this->assertStringContainsString('title="Lecture introduction"', $html);
        $this->assertStringNotContainsString('Embedded video', $html);
    }

    public function testBlankAriaLabelStillGetsATitle()
    {
        $html = PageRepository::renderEmbeddedMedia(
            '<iframe src="https://www.youtube.com/embed/abcdef" aria-label=""></iframe>'
        );
        $this->assertStringContainsString('title="Embedded video"', $html);
    }

    public function testUnquotedTitleIsLeftAlone()
    {
        $html = '<iframe src="https://www.youtube.com/embed/abcdef" title=Lecture></iframe>';
        $this->assertSame($html, PageRepository::renderEmbeddedMedia($html));
    }

    public function testExistingTitleIsLeftAlone()
    {
        $html = PageRepository::renderEmbeddedMedia(
            '<iframe src="https://www.youtube.com/embed/abcdef" title="Lecture"></iframe>'
        );
        $this->assertStringContainsString('title="Lecture"', $html);
        $this->assertStringNotContainsString('Embedded video', $html);
    }

    public function testDataTitleDoesNotCountAsATitle()
    {
        $html = PageRepository::renderEmbeddedMedia(
            '<iframe src="https://www.youtube.com/embed/abcdef" data-title="Lecture"></iframe>'
        );
        $this->assertStringContainsString('title="Embedded video"', $html);
        $this->assertStringContainsString('data-title="Lecture"', $html);
    }

    public function testAYoutubeMentionInTheQueryIsNotAVideo()
    {
        $html = '<iframe src="/help?topic=youtube.com"></iframe>';
        $this->assertSame($html, PageRepository::renderEmbeddedMedia($html));
    }

    public function testDataSrcIsNotTheFrameAddress()
    {
        $html = '<iframe data-src="https://www.youtube.com/embed/abcdef"></iframe>';
        $this->assertSame($html, PageRepository::renderEmbeddedMedia($html));
    }

    public function testOtherIframesAreLeftAlone()
    {
        $html = '<iframe src="https://example.com/tool"></iframe>';
        $this->assertSame($html, PageRepository::renderEmbeddedMedia($html));
    }
}
