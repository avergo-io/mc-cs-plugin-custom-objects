<?php
/**
 * Custom Objects for Mautic
 * Built & maintained by Avergo(TM)
 * https://avergo.io/mautic
 */


declare(strict_types=1);

namespace MauticPlugin\CustomObjectsBundle\Tests\Unit\Service;

use MauticPlugin\CustomObjectsBundle\Service\HtmlSanitizer;
use PHPUnit\Framework\TestCase;

class HtmlSanitizerTest extends TestCase
{
    private HtmlSanitizer $sanitizer;

    protected function setUp(): void
    {
        $this->sanitizer = new HtmlSanitizer();
    }

    public function testStripsScriptTags(): void
    {
        $input = '<p>Hello</p><script>alert("xss")</script><p>World</p>';
        $result = $this->sanitizer->sanitize($input);

        $this->assertStringNotContainsString('<script>', $result);
        $this->assertStringContainsString('<p>Hello</p>', $result);
        $this->assertStringContainsString('<p>World</p>', $result);
    }

    public function testStripsIframeTags(): void
    {
        $input = '<div><iframe src="evil.com"></iframe></div>';
        $result = $this->sanitizer->sanitize($input);

        $this->assertStringNotContainsString('<iframe', $result);
        $this->assertStringContainsString('<div>', $result);
    }

    public function testStripsOnEventAttributes(): void
    {
        $input = '<img src="img.jpg" onerror="alert(1)" onload="hack()">';
        $result = $this->sanitizer->sanitize($input);

        $this->assertStringNotContainsString('onerror', $result);
        $this->assertStringNotContainsString('onload', $result);
        $this->assertStringContainsString('src="img.jpg"', $result);
    }

    public function testPreservesSafeHtml(): void
    {
        $input = '<table><tr><td>Cell 1</td><td>Cell 2</td></tr></table>';
        $result = $this->sanitizer->sanitize($input);

        $this->assertSame($input, $result);
    }

    public function testStripsFormTags(): void
    {
        $input = '<form action="evil"><input type="text"><button>Submit</button></form>';
        $result = $this->sanitizer->sanitize($input);

        $this->assertStringNotContainsString('<form', $result);
    }

    public function testHandlesEmptyInput(): void
    {
        $this->assertSame('', $this->sanitizer->sanitize(''));
    }

    public function testStripsObjectAndEmbedTags(): void
    {
        $input = '<object data="flash.swf"></object><embed src="flash.swf">';
        $result = $this->sanitizer->sanitize($input);

        $this->assertStringNotContainsString('<object', $result);
        $this->assertStringNotContainsString('<embed', $result);
    }
}
