<?php

namespace Tests\Unit;

use App\Support\SiteRules;
use PHPUnit\Framework\TestCase;

class SiteRulesTest extends TestCase
{
    private function input(array $over = []): array
    {
        return $over + [
            'email' => 'WebPianoSupport@gmail.com',
            'phone' => '+98 993 007 8591',
            'mapLat' => 36.4525,
            'mapLng' => 52.349,
            'socials' => ['telegram' => 'https://t.me/cringebutfun', 'github' => 'https://github.com/salehre'],
        ];
    }

    public function test_valid_settings_are_normalized(): void
    {
        [$s, $e] = SiteRules::validate($this->input());
        $this->assertNull($e);
        $this->assertSame('WebPianoSupport@gmail.com', $s['email']);
        $this->assertSame('+98 993 007 8591', $s['phone']);
        $this->assertSame(36.4525, $s['mapLat']);
        $this->assertSame('https://t.me/cringebutfun', $s['socials']['telegram']);
        // شبکه‌ی نیامده خالی ذخیره می‌شه و همه‌ی شبکه‌ها همیشه توی خروجی هستن
        $this->assertSame('', $s['socials']['instagram']);
        $this->assertSame(SiteRules::SOCIALS, array_keys($s['socials']));
    }

    public function test_empty_email_phone_and_links_are_allowed(): void
    {
        [$s, $e] = SiteRules::validate($this->input(['email' => '', 'phone' => '', 'socials' => []]));
        $this->assertNull($e);
        $this->assertSame('', $s['email']);
        $this->assertSame([], SiteRules::present($s)['socials']);
    }

    public function test_null_email_and_phone_count_as_empty(): void
    {
        // لاراول '' رو توی بدنه‌ی JSON به null تبدیل می‌کنه؛ پنل با فیلد خالی باید ذخیره بشه
        [$s, $e] = SiteRules::validate($this->input(['email' => null, 'phone' => null, 'socials' => ['github' => null]]));
        $this->assertNull($e);
        $this->assertSame('', $s['email']);
        $this->assertSame('', $s['phone']);
        $this->assertSame('', $s['socials']['github']);
    }

    public function test_persian_digits_in_phone_are_converted(): void
    {
        [$s] = SiteRules::validate($this->input(['phone' => '۰۹۱۲ ۳۴۵ ۶۷۸۹']));
        $this->assertSame('0912 345 6789', $s['phone']);
    }

    public function test_rejects_bad_input(): void
    {
        $cases = [
            'email' => [['email' => 'not-an-email'], 'admin.errors.site.email'],
            'email type' => [['email' => 123], 'admin.errors.site.email'],
            'phone letters' => [['phone' => '09ab'], 'admin.errors.site.phone'],
            'phone short' => [['phone' => '12'], 'admin.errors.site.phone'],
            'lat range' => [['mapLat' => 91.0], 'admin.errors.site.map'],
            'lng range' => [['mapLng' => -181], 'admin.errors.site.map'],
            'lat string' => [['mapLat' => '36.4'], 'admin.errors.site.map'],
            'lat missing' => [['mapLat' => null], 'admin.errors.site.map'],
            'http link' => [['socials' => ['github' => 'http://github.com/x']], 'admin.errors.site.socialUrl'],
            'javascript link' => [['socials' => ['github' => 'javascript:alert(1)']], 'admin.errors.site.socialUrl'],
            'no dot host' => [['socials' => ['github' => 'https://localhost/x']], 'admin.errors.site.socialUrl'],
            'link with space' => [['socials' => ['reddit' => 'https://reddit.com/a b']], 'admin.errors.site.socialUrl'],
        ];
        foreach ($cases as $name => [$over, $key]) {
            [$s, $e] = SiteRules::validate($this->input($over));
            $this->assertNull($s, $name);
            $this->assertSame($key, $e['key'], $name);
        }
    }

    public function test_url_too_long_is_rejected(): void
    {
        $url = 'https://example.com/'.str_repeat('a', SiteRules::URL_MAX);
        [$s, $e] = SiteRules::validate($this->input(['socials' => ['github' => $url]]));
        $this->assertNull($s);
        $this->assertSame('admin.errors.site.socialUrl', $e['key']);
    }

    public function test_normalize_falls_back_per_field(): void
    {
        $s = SiteRules::normalize(['email' => 'bad', 'phone' => '+98 21 1234 5678', 'mapLat' => 500, 'mapLng' => 10, 'socials' => ['telegram' => 'http://x.com', 'github' => 'https://github.com/a']]);
        $this->assertSame('', $s['email']);
        $this->assertSame('+98 21 1234 5678', $s['phone']);
        $this->assertSame(0.0, $s['mapLat']); // یکی از مختصات بد بود: هر دو پیش‌فرض
        $this->assertSame(0.0, $s['mapLng']);
        $this->assertSame('', $s['socials']['telegram']);
        $this->assertSame('https://github.com/a', $s['socials']['github']);
        $this->assertSame(SiteRules::defaults(), SiteRules::normalize('garbage'));
    }

    public function test_present_lists_only_filled_socials_in_fixed_order(): void
    {
        [$s] = SiteRules::validate($this->input(['socials' => ['x' => 'https://x.com/a', 'telegram' => 'https://t.me/a']]));
        $p = SiteRules::present($s);
        $this->assertSame([['id' => 'telegram', 'url' => 'https://t.me/a'], ['id' => 'x', 'url' => 'https://x.com/a']], $p['socials']);
        $this->assertSame(['lat' => 36.4525, 'lng' => 52.349], $p['map']);
    }

    public function test_seed_file_site_settings_are_valid(): void
    {
        $seed = json_decode((string) file_get_contents(__DIR__.'/../../database/data/site_content.json'), true);
        [$s, $e] = SiteRules::validate($seed['site']);
        $this->assertNull($e);
        $this->assertSame($seed['site']['email'], $s['email']);
    }
}
