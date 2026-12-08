<?php

namespace Tests\Unit;

use App\Support\CampaignText;
use PHPUnit\Framework\TestCase;

class CampaignTextTest extends TestCase
{
    public function test_escapes_html_and_keeps_line_breaks(): void
    {
        $html = CampaignText::toHtml("سلام <b>x</b>\r\nخط دوم & سوم");

        $this->assertStringNotContainsString('<b>', $html);
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $html);
        $this->assertStringContainsString('<br>', $html);
        $this->assertStringContainsString('&amp; سوم', $html);
    }

    public function test_links_http_urls_without_trailing_punctuation(): void
    {
        $html = CampaignText::toHtml('ببینید: https://example.com/a?x=1&y=2.');

        $this->assertStringContainsString('<a href="https://example.com/a?x=1&amp;y=2"', $html);
        $this->assertStringEndsWith('</a>.', $html);
    }

    public function test_does_not_link_dangerous_schemes_or_break_attributes(): void
    {
        $this->assertStringNotContainsString('<a ', CampaignText::toHtml('javascript:alert(1) و ftp://x.com'));

        $html = CampaignText::toHtml('https://x.com/"onmouseover="alert(1)');
        $this->assertStringNotContainsString('onmouseover="', $html);
    }
}
