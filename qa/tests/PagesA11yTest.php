<?php

require_once __DIR__ . '/Support/TsugiPantherTestCase.php';
require_once __DIR__ . '/Support/DemoCourseSteps.php';

use Facebook\WebDriver\WebDriverBy;

/**
 * The Pages editor accessibility check, in a real browser.
 * Silver on white is in the editor's color list and fails WCAG AA contrast.
 * A heading skip is only a best-practice rule, so this checker does not list it.
 */
final class PagesA11yTest extends TsugiPantherTestCase
{
    use DemoCourseSteps;

    public function testCheckAccessibilityOutlinesLowContrastText(): void
    {
        $client = $this->pantherClient();
        $course = $this->startInstructorCourse($client);
        $driver = $client->getWebDriver();
        $driver->get($course['home'].'/pages/add');
        $this->waitForPageText($client, 'Check accessibility');

        $deadline = microtime(true) + 15;
        $editorReady = false;
        while (microtime(true) < $deadline) {
            $editorReady = (bool) $driver->executeScript(
                'return !!(window.tsugiPageEditor && window.tsugiPageEditor.setData);'
            );
            if ($editorReady) {
                break;
            }
            usleep(200000);
        }
        $this->assertTrue($editorReady, 'Page editor did not load.');

        $driver->findElement(WebDriverBy::id('title'))->sendKeys('Safari page');
        $driver->executeScript(
            "window.tsugiPageEditor.setData('<p><span style=\"color:#9ca3af;\">silver words on white</span></p>');"
        );
        usleep(300000);
        $data = (string) $driver->executeScript(
            'return window.tsugiPageEditor ? window.tsugiPageEditor.getData() : "";'
        );
        $this->assertStringContainsString('9ca3af', strtolower($data), 'Editor dropped the color: '.$data);

        $driver->findElement(WebDriverBy::id('tsugi-a11y-check'))->click();

        $needle = 'color contrast';
        $deadline = microtime(true) + 30;
        $found = false;
        while (microtime(true) < $deadline) {
            if (stripos($client->getPageSource(), $needle) !== false) {
                $found = true;
                break;
            }
            usleep(200000);
        }
        if (!$found) {
            $summary = (string) $driver->executeScript(
                "var el = document.getElementById('tsugi-a11y-summary'); return el ? el.textContent : '';"
            );
            $preview = (string) $driver->executeScript(
                "var frame = document.getElementById('tsugi-a11y-frame');
                 return frame && frame.contentDocument ? frame.contentDocument.body.innerHTML : '';"
            );
            $this->captureScreenshot($client, 'debug-pages-a11y');
            $this->fail('No contrast finding. Summary: '.$summary.' Editor: '.$data.' Preview: '.$preview);
        }

        $driver->executeScript(
            "var buttons = document.querySelectorAll('.tsugi-a11y-show');
             var hit = Array.from(buttons).find(function (b) {
                 return (b.innerText || '').toLowerCase().indexOf('contrast') !== -1;
             });
             if (!hit) { throw new Error('finding missing'); }
             hit.click();"
        );
        $outlined = $driver->executeScript(
            "var frame = document.getElementById('tsugi-a11y-frame');
             var doc = frame && frame.contentDocument;
             var node = doc && doc.querySelector('.tsugi-a11y-hit');
             return node ? node.tagName : '';"
        );
        $this->assertSame('SPAN', $outlined);
    }
}
