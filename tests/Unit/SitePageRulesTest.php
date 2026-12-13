<?php

namespace Tests\Unit;

use App\Support\SitePageRules;
use PHPUnit\Framework\TestCase;

class SitePageRulesTest extends TestCase
{
    private function seed(): array
    {
        return json_decode((string) file_get_contents(__DIR__.'/../../database/data/site_content.json'), true)['pages'];
    }

    private function legal(array $over = []): array
    {
        return $over + [
            'title' => '  Terms  ',
            'intro' => 'Intro',
            'sections' => [
                ['title' => 'One', 'text' => 'Text one', 'items' => ['a', '  ', 'b']],
                ['title' => '', 'text' => '', 'items' => []], // ردیف کاملاً خالی نادیده گرفته می‌شه
                ['title' => 'Two', 'text' => 'Text two'],
            ],
        ];
    }

    public function test_seed_file_contents_are_valid_for_every_page_and_locale(): void
    {
        foreach ($this->seed() as $page => $data) {
            $input = ['updatedAt' => $data['updatedAt'], 'locales' => $data['locales']];
            [$out, $e] = SitePageRules::validate($page, $input);
            $this->assertNull($e, $page);
            $this->assertSame(['fa', 'en', 'ar', 'tr'], array_keys($out['locales']), $page);
        }
    }

    public function test_legal_locale_is_cleaned(): void
    {
        [$out, $e] = SitePageRules::validate('terms', ['updatedAt' => '2026-12-12', 'locales' => ['en' => $this->legal()]]);
        $this->assertNull($e);
        $this->assertSame('2026-12-12', $out['updatedAt']);
        $en = $out['locales']['en'];
        $this->assertSame('Terms', $en['title']);
        $this->assertCount(2, $en['sections']);
        $this->assertSame(['a', 'b'], $en['sections'][0]['items']);
        $this->assertSame([], $en['sections'][1]['items']);
    }

    public function test_empty_locale_is_skipped_so_site_default_text_is_used(): void
    {
        $empty = ['title' => ' ', 'intro' => '', 'sections' => [['title' => '', 'text' => '', 'items' => []]]];
        [$out, $e] = SitePageRules::validate('privacy', ['updatedAt' => '2026-12-12', 'locales' => ['fa' => $empty, 'en' => $this->legal()]]);
        $this->assertNull($e);
        $this->assertSame(['en'], array_keys($out['locales']));

        [$none, $e2] = SitePageRules::validate('privacy', ['updatedAt' => '2026-12-12', 'locales' => []]);
        $this->assertNull($e2);
        $this->assertSame([], $none['locales']);
    }

    public function test_partial_locale_is_an_error_naming_the_locale(): void
    {
        $cases = [
            'no intro' => $this->legal(['intro' => '']),
            'no title' => $this->legal(['title' => '']),
            'no sections' => $this->legal(['sections' => []]),
            'section without text' => $this->legal(['sections' => [['title' => 'One', 'text' => '', 'items' => []]]]),
        ];
        foreach ($cases as $name => $locale) {
            [$out, $e] = SitePageRules::validate('terms', ['updatedAt' => '2026-12-12', 'locales' => ['ar' => $locale]]);
            $this->assertNull($out, $name);
            $this->assertSame('admin.errors.pages.localeIncomplete', $e['key'], $name);
            $this->assertSame(['locale' => 'ar'], $e['params'], $name);
        }
    }

    public function test_rejects_malformed_input(): void
    {
        $this->assertSame('admin.errors.pages.invalid', SitePageRules::validate('nope', ['locales' => []])[1]['key']);
        $this->assertSame('admin.errors.pages.invalid', SitePageRules::validate('about', [])[1]['key']);
        $this->assertSame('admin.errors.pages.invalid', SitePageRules::validate('about', ['locales' => ['de' => []]])[1]['key']);
        $this->assertSame('admin.errors.pages.invalid', SitePageRules::validate('about', ['locales' => [['title' => 'x']]])[1]['key']);
    }

    public function test_legal_pages_need_a_valid_date_but_about_does_not(): void
    {
        foreach ([null, '', '2026-13-01', '2026-02-30', '12/12/2026', 20261212] as $bad) {
            $this->assertSame('admin.errors.pages.date', SitePageRules::validate('terms', ['updatedAt' => $bad, 'locales' => []])[1]['key'], json_encode($bad));
        }
        [$out, $e] = SitePageRules::validate('about', ['locales' => []]);
        $this->assertNull($e);
        $this->assertNull($out['updatedAt']);
    }

    public function test_limits(): void
    {
        $long = fn (int $n): string => str_repeat('a', $n);

        $e = SitePageRules::validate('terms', ['updatedAt' => '2026-12-12', 'locales' => ['en' => $this->legal(['title' => $long(SitePageRules::TITLE_MAX + 1)])]])[1];
        $this->assertSame(['admin.errors.pages.tooLong', ['locale' => 'en', 'max' => SitePageRules::TITLE_MAX]], [$e['key'], $e['params']]);

        $sections = array_fill(0, SitePageRules::SECTIONS_MAX + 1, ['title' => 'T', 'text' => 'X']);
        $e = SitePageRules::validate('terms', ['updatedAt' => '2026-12-12', 'locales' => ['en' => $this->legal(['sections' => $sections])]])[1];
        $this->assertSame('admin.errors.pages.tooManySections', $e['key']);

        $items = array_fill(0, SitePageRules::ITEMS_MAX + 1, 'x');
        $e = SitePageRules::validate('terms', ['updatedAt' => '2026-12-12', 'locales' => ['en' => $this->legal(['sections' => [['title' => 'T', 'text' => 'X', 'items' => $items]]])]])[1];
        $this->assertSame('admin.errors.pages.tooManyItems', $e['key']);

        $about = $this->seed()['about']['locales']['en'];
        $about['story']['p1'] = $long(SitePageRules::ABOUT_TEXT_MAX + 1);
        $e = SitePageRules::validate('about', ['locales' => ['en' => $about]])[1];
        $this->assertSame('admin.errors.pages.tooLong', $e['key']);
    }

    public function test_about_must_be_complete(): void
    {
        $about = $this->seed()['about']['locales']['en'];
        [$out, $e] = SitePageRules::validate('about', ['locales' => ['en' => $about]]);
        $this->assertNull($e);
        $this->assertSame($about, $out['locales']['en']);

        $about['features']['items']['learn']['text'] = '  ';
        [$out, $e] = SitePageRules::validate('about', ['locales' => ['en' => $about]]);
        $this->assertNull($out);
        $this->assertSame('admin.errors.pages.localeIncomplete', $e['key']);
    }

    public function test_normalize_drops_broken_stored_locales_and_date(): void
    {
        $stored = ['updatedAt' => 'garbage', 'locales' => ['en' => $this->legal(), 'fa' => ['title' => 'only title'], 'xx' => $this->legal()]];
        $n = SitePageRules::normalize('terms', $stored);
        $this->assertNull($n['updatedAt']);
        $this->assertSame(['en'], array_keys($n['locales']));
        $this->assertSame(['updatedAt' => null, 'locales' => []], SitePageRules::normalize('about', 'garbage'));
    }

    public function test_present_returns_null_content_for_a_locale_without_text(): void
    {
        $stored = ['updatedAt' => '2026-12-12', 'locales' => []];
        $this->assertSame(
            ['page' => 'terms', 'locale' => 'fa', 'updatedAt' => '2026-12-12', 'content' => null],
            SitePageRules::present('terms', 'fa', $stored),
        );
    }
}
