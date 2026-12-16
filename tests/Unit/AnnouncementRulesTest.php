<?php

namespace Tests\Unit;

use App\Support\AnnouncementRules;
use PHPUnit\Framework\TestCase;

class AnnouncementRulesTest extends TestCase
{
    private function input(array $over = []): array
    {
        return $over + [
            'enabled' => true, 'kind' => 'warning', 'dismissible' => true, 'startsOn' => null, 'endsOn' => null,
            'link' => '', 'texts' => ['fa' => '  فردا ساعت ۲ بروزرسانی داریم  ', 'en' => 'Maintenance tomorrow at 2 AM'],
        ];
    }

    public function test_valid_input_is_cleaned(): void
    {
        [$s, $e] = AnnouncementRules::validate($this->input(['texts' => ['fa' => '  سلام  ', 'en' => '', 'ar' => null], 'link' => ' https://example.com/news ']));
        $this->assertNull($e);
        $this->assertSame(['fa' => 'سلام'], $s['texts']);
        $this->assertSame('https://example.com/news', $s['link']);
        $this->assertSame('warning', $s['kind']);
    }

    public function test_a_disabled_banner_may_have_no_text_but_an_enabled_one_may_not(): void
    {
        $this->assertNull(AnnouncementRules::validate($this->input(['enabled' => false, 'texts' => []]))[1]);
        $this->assertSame('admin.errors.announcement.noText', AnnouncementRules::validate($this->input(['texts' => ['fa' => ' ']]))[1]['key']);
        $this->assertSame('admin.errors.announcement.noText', AnnouncementRules::validate($this->input(['texts' => []]))[1]['key']);
    }

    public function test_rejects_bad_input(): void
    {
        $cases = [
            'kind' => [['kind' => 'danger'], 'admin.errors.announcement.kind'],
            'enabled type' => [['enabled' => 1], 'admin.errors.invalid'],
            'dismissible type' => [['dismissible' => 'yes'], 'admin.errors.invalid'],
            'bad date' => [['startsOn' => '2026-13-01'], 'admin.errors.announcement.dates'],
            'date type' => [['endsOn' => 20261231], 'admin.errors.announcement.dates'],
            'ends before start' => [['startsOn' => '2026-12-20', 'endsOn' => '2026-12-19'], 'admin.errors.announcement.dates'],
            'http link' => [['link' => 'http://example.com'], 'admin.errors.announcement.link'],
            'javascript link' => [['link' => 'javascript:alert(1)'], 'admin.errors.announcement.link'],
            'text long' => [['texts' => ['en' => str_repeat('a', 301)]], 'admin.errors.announcement.textTooLong'],
            'text newline' => [['texts' => ['en' => "line one\nline two"]], 'admin.errors.announcement.singleLine'],
            'unknown locale' => [['texts' => ['de' => 'x']], 'admin.errors.invalid'],
            'texts type' => [['texts' => 'x'], 'admin.errors.invalid'],
        ];
        foreach ($cases as $name => [$over, $key]) {
            [$s, $e] = AnnouncementRules::validate($this->input($over));
            $this->assertNull($s, $name);
            $this->assertSame($key, $e['key'], $name);
        }
        $this->assertNull(AnnouncementRules::validate($this->input(['startsOn' => '2026-12-20', 'endsOn' => '2026-12-20']))[1]);
    }

    public function test_normalize_falls_back_per_field(): void
    {
        $n = AnnouncementRules::normalize(['enabled' => 'yes', 'kind' => 'nope', 'link' => 'http://x.com', 'startsOn' => 'bad', 'texts' => ['fa' => 'سلام', 'en' => 5]]);
        $this->assertSame(AnnouncementRules::defaults()['kind'], $n['kind']);
        $this->assertFalse($n['enabled']);
        $this->assertSame('', $n['link']);
        $this->assertNull($n['startsOn']);
        $this->assertSame(['fa' => 'سلام'], $n['texts']);
        $this->assertSame(AnnouncementRules::defaults(), AnnouncementRules::normalize('junk'));
    }

    public function test_present_follows_the_enabled_flag_and_dates(): void
    {
        $base = AnnouncementRules::normalize($this->input());
        $this->assertSame('Maintenance tomorrow at 2 AM', AnnouncementRules::present($base, 'en', '2026-12-20')['text']);

        $this->assertNull(AnnouncementRules::present(['enabled' => false] + $base, 'en', '2026-12-20'));
        $window = ['startsOn' => '2026-12-20', 'endsOn' => '2026-12-22'] + $base;
        $this->assertNull(AnnouncementRules::present($window, 'en', '2026-12-19'));
        $this->assertNotNull(AnnouncementRules::present($window, 'en', '2026-12-20')); // روز اول داخل بازه است
        $this->assertNotNull(AnnouncementRules::present($window, 'en', '2026-12-22')); // روز آخر هم
        $this->assertNull(AnnouncementRules::present($window, 'en', '2026-12-23'));
    }

    public function test_present_uses_fallback_languages_and_a_content_version(): void
    {
        $only = AnnouncementRules::normalize($this->input(['texts' => ['fa' => 'فقط فارسی']]));
        $p = AnnouncementRules::present($only, 'tr', '2026-12-20');
        $this->assertSame('فقط فارسی', $p['text']); // ترکی متن نداره: زبان جایگزین
        $this->assertSame(['kind', 'text', 'link', 'dismissible', 'version'], array_keys($p));

        $again = AnnouncementRules::present($only, 'ar', '2026-12-21');
        $this->assertSame($p['version'], $again['version']); // محتوای یکسان = نسخه‌ی یکسان

        $changed = AnnouncementRules::normalize($this->input(['texts' => ['fa' => 'متن دیگر']]));
        $this->assertNotSame($p['version'], AnnouncementRules::present($changed, 'tr', '2026-12-20')['version']);

        $noText = AnnouncementRules::normalize($this->input(['texts' => []]) + ['enabled' => true]);
        $this->assertNull(AnnouncementRules::present(['enabled' => true] + $noText, 'en', '2026-12-20'));
    }
}
