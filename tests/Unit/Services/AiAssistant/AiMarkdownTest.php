<?php

namespace Tests\Unit\Services\AiAssistant;

use App\Services\AiAssistant\AiMarkdown;
use PHPUnit\Framework\TestCase;

class AiMarkdownTest extends TestCase
{
    public function test_it_renders_bold_lists_headings_code_and_links()
    {
        $html = (new AiMarkdown())->toHtml("## Title\n\nThe answer is **bold**.\n\n- one\n- two\n\nUse `code` and [Monica](https://example.com).");

        $this->assertStringContainsString('<h2>Title</h2>', $html);
        $this->assertStringContainsString('<strong>bold</strong>', $html);
        $this->assertStringContainsString('<li>one</li>', $html);
        $this->assertStringContainsString('<code>code</code>', $html);
        $this->assertStringContainsString('href="https://example.com"', $html);
    }

    public function test_it_does_not_render_html_tags()
    {
        $html = (new AiMarkdown())->toHtml('Hello <script>alert(1)</script>');

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }
}
