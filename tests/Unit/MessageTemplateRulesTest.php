<?php

namespace Tests\Unit;

use App\Support\MessageTemplateRules;
use PHPUnit\Framework\TestCase;

class MessageTemplateRulesTest extends TestCase
{
    public function test_defaults_are_within_the_limits(): void
    {
        $defaults = MessageTemplateRules::defaults();
        $this->assertSame(['clubConfirm', 'clubCampaign', 'clubResult'], array_keys($defaults));
        foreach ($defaults as $template => $fields) {
            foreach ($fields as $field => $text) {
                $this->assertNotSame('', $text, "$template.$field");
                $this->assertLessThanOrEqual(MessageTemplateRules::limit($field), mb_strlen($text), "$template.$field");
            }
        }
        $this->assertDoesNotMatchRegularExpression('/[\r\n]/', $defaults['clubConfirm']['subject']);
    }

    public function test_normalize_applies_valid_overrides_and_falls_back_per_field(): void
    {
        $this->assertSame(MessageTemplateRules::defaults(), MessageTemplateRules::normalize(null));
        $this->assertSame(MessageTemplateRules::defaults(), MessageTemplateRules::normalize('junk'));

        $n = MessageTemplateRules::normalize([
            'clubConfirm' => [
                'introEn' => '  Hello there  ',
                'buttonEn' => '',                                        // خالی: پیش‌فرض
                'introFa' => 5,                                          // غیررشته: پیش‌فرض
                'subject' => "line one\nline two",                       // خط جدید توی موضوع: پیش‌فرض
                'ignoreEn' => str_repeat('a', MessageTemplateRules::TEXT_MAX + 1), // بلندتر از سقف: پیش‌فرض
            ],
            'clubResult' => ['confirmedFa' => 'تأیید شد'],
            'unknown' => ['x' => 'y'],
        ]);
        $d = MessageTemplateRules::defaults();

        $this->assertSame('Hello there', $n['clubConfirm']['introEn']);
        $this->assertSame($d['clubConfirm']['buttonEn'], $n['clubConfirm']['buttonEn']);
        $this->assertSame($d['clubConfirm']['introFa'], $n['clubConfirm']['introFa']);
        $this->assertSame($d['clubConfirm']['subject'], $n['clubConfirm']['subject']);
        $this->assertSame($d['clubConfirm']['ignoreEn'], $n['clubConfirm']['ignoreEn']);
        $this->assertSame('تأیید شد', $n['clubResult']['confirmedFa']);
        $this->assertArrayNotHasKey('unknown', $n);
    }

    public function test_validate_keeps_only_values_that_differ_from_the_default(): void
    {
        $d = MessageTemplateRules::defaults();
        [$out, $e] = MessageTemplateRules::validate([
            'clubConfirm' => ['subject' => '  New subject  ', 'heading' => $d['clubConfirm']['heading'], 'buttonFa' => null, 'buttonEn' => ''],
            'clubCampaign' => ['brand' => 'My club'],
        ]);
        $this->assertNull($e);
        $this->assertSame(['clubConfirm' => ['subject' => 'New subject'], 'clubCampaign' => ['brand' => 'My club']], $out);

        // هیچ‌چیز = همه‌ی متن‌ها پیش‌فرض
        $this->assertSame([[], null], MessageTemplateRules::validate([]));
    }

    public function test_validate_rejects_bad_input(): void
    {
        $this->assertSame('admin.errors.messages.invalid', MessageTemplateRules::validate(['nope' => ['a' => 'b']])[1]['key']);
        $this->assertSame('admin.errors.messages.invalid', MessageTemplateRules::validate(['clubConfirm' => ['nope' => 'b']])[1]['key']);
        $this->assertSame('admin.errors.messages.invalid', MessageTemplateRules::validate(['clubConfirm' => 'text'])[1]['key']);
        $this->assertSame('admin.errors.messages.invalid', MessageTemplateRules::validate(['clubConfirm' => ['subject' => 5]])[1]['key']);
        $this->assertSame('admin.errors.messages.invalid', MessageTemplateRules::validate([['subject' => 'x']])[1]['key']);

        $e = MessageTemplateRules::validate(['clubConfirm' => ['subject' => str_repeat('a', MessageTemplateRules::SUBJECT_MAX + 1)]])[1];
        $this->assertSame(['admin.errors.messages.tooLong', ['max' => MessageTemplateRules::SUBJECT_MAX]], [$e['key'], $e['params']]);

        $e = MessageTemplateRules::validate(['clubResult' => ['confirmedEn' => str_repeat('a', MessageTemplateRules::TEXT_MAX + 1)]])[1];
        $this->assertSame(['admin.errors.messages.tooLong', ['max' => MessageTemplateRules::TEXT_MAX]], [$e['key'], $e['params']]);

        $this->assertSame('admin.errors.messages.subjectLine', MessageTemplateRules::validate(['clubConfirm' => ['subject' => "a\r\nBcc: x@y.z"]])[1]['key']);
    }
}
