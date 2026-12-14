<?php

namespace Tests\Unit;

use App\Support\BlogCommentRules;
use PHPUnit\Framework\TestCase;

class BlogCommentRulesTest extends TestCase
{
    public function test_body_is_trimmed_and_blank_lines_are_collapsed(): void
    {
        [$body, $e] = BlogCommentRules::validateBody("  سلام\r\n\r\n\r\n\r\nخسته نباشید  ");
        $this->assertNull($e);
        $this->assertSame("سلام\n\nخسته نباشید", $body);
    }

    public function test_body_length_limits(): void
    {
        $this->assertNull(BlogCommentRules::validateBody('ab')[1]);
        $this->assertNull(BlogCommentRules::validateBody(str_repeat('ا', BlogCommentRules::BODY_MAX))[1]);

        foreach ([null, '', ' ', 'a', 5, str_repeat('a', BlogCommentRules::BODY_MAX + 1)] as $bad) {
            [$body, $e] = BlogCommentRules::validateBody($bad);
            $this->assertNull($body, json_encode($bad));
            $this->assertSame(['blog.commentInvalid', ['min' => BlogCommentRules::BODY_MIN, 'max' => BlogCommentRules::BODY_MAX]], [$e['key'], $e['params']], json_encode($bad));
        }
    }

    public function test_status_helpers(): void
    {
        $this->assertTrue(BlogCommentRules::isStatus('pending'));
        $this->assertFalse(BlogCommentRules::isStatus('spam'));
        $this->assertFalse(BlogCommentRules::isStatus(null));

        $this->assertSame('pending', BlogCommentRules::initialStatus('user'));
        $this->assertSame('approved', BlogCommentRules::initialStatus('admin'));
        $this->assertSame('approved', BlogCommentRules::initialStatus('support'));
        $this->assertSame('pending', BlogCommentRules::initialStatus(null));
    }
}
