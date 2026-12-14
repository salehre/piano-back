<?php

namespace Tests\Unit;

use App\Support\BlogTermRules;
use PHPUnit\Framework\TestCase;

class BlogTermRulesTest extends TestCase
{
    public function test_slug_limits_differ_by_kind(): void
    {
        $this->assertTrue(BlogTermRules::validSlug('category', str_repeat('a', 20)));
        $this->assertFalse(BlogTermRules::validSlug('category', str_repeat('a', 21)));
        $this->assertTrue(BlogTermRules::validSlug('tag', str_repeat('a', 40)));
        $this->assertFalse(BlogTermRules::validSlug('tag', str_repeat('a', 41)));
        foreach (['Upper', 'with space', 'two--dashes', '-lead', 'trail-', 'کلید', ''] as $bad) {
            $this->assertFalse(BlogTermRules::validSlug('tag', $bad), $bad);
        }
        $this->assertTrue(BlogTermRules::validSlug('tag', 'ear-training-2'));
        $this->assertFalse(BlogTermRules::validSlug('nope', 'abc'));
    }

    public function test_valid_input_is_cleaned(): void
    {
        [$d, $e] = BlogTermRules::validate('tag', ['slug' => ' ear-training ', 'sortOrder' => 3, 'names' => ['fa' => '  تمرین گوش ', 'en' => 'Ear training', 'ar' => '', 'tr' => null]]);
        $this->assertNull($e);
        $this->assertSame(['slug' => 'ear-training', 'sort_order' => 3, 'names' => ['fa' => 'تمرین گوش', 'en' => 'Ear training']], $d);

        // لاراول '' رو null می‌کنه: ترتیب خالی = ۰
        [$d] = BlogTermRules::validate('category', ['slug' => 'tips', 'sortOrder' => null, 'names' => ['en' => 'Tips']]);
        $this->assertSame(0, $d['sort_order']);
    }

    public function test_rejects_bad_input(): void
    {
        $names = ['en' => 'Name'];
        $cases = [
            'slug' => [['slug' => 'Bad Slug', 'names' => $names], 'admin.errors.blogTerms.slug'],
            'slug missing' => [['names' => $names], 'admin.errors.blogTerms.slug'],
            'category slug long' => [['slug' => str_repeat('a', 21), 'names' => $names], 'admin.errors.blogTerms.slug', 'category'],
            'order' => [['slug' => 'ok', 'sortOrder' => -1, 'names' => $names], 'admin.errors.blogTerms.order'],
            'order string' => [['slug' => 'ok', 'sortOrder' => '2', 'names' => $names], 'admin.errors.blogTerms.order'],
            'no names' => [['slug' => 'ok', 'names' => ['en' => ' ', 'fa' => null]], 'admin.errors.blogTerms.noName'],
            'names missing' => [['slug' => 'ok'], 'admin.errors.blogTerms.noName'],
            'name long' => [['slug' => 'ok', 'names' => ['en' => str_repeat('a', 61)]], 'admin.errors.blogTerms.nameTooLong'],
            'unknown locale' => [['slug' => 'ok', 'names' => ['de' => 'x']], 'admin.errors.invalid'],
            'names type' => [['slug' => 'ok', 'names' => 'x'], 'admin.errors.invalid'],
            'name type' => [['slug' => 'ok', 'names' => ['en' => 5]], 'admin.errors.invalid'],
        ];
        foreach ($cases as $name => $case) {
            [$input, $key] = $case;
            [$d, $e] = BlogTermRules::validate($case[2] ?? 'tag', $input);
            $this->assertNull($d, $name);
            $this->assertSame($key, $e['key'], $name);
        }
    }

    public function test_label_falls_back_by_locale_order_then_slug(): void
    {
        $names = ['en' => 'Tips', 'fa' => 'نکته‌ها'];
        $this->assertSame('نکته‌ها', BlogTermRules::label($names, 'fa', 'tips'));
        $this->assertSame('Tips', BlogTermRules::label($names, 'tr', 'tips'));   // جایگزین: en
        $this->assertSame('نکته‌ها', BlogTermRules::label(['fa' => 'نکته‌ها'], 'ar', 'tips')); // en نیست: fa
        $this->assertSame('tips', BlogTermRules::label([], 'en', 'tips'));
    }

    public function test_post_tag_slugs(): void
    {
        $this->assertSame([], BlogTermRules::normalizeSlugs(null));
        $this->assertSame(['a', 'b'], BlogTermRules::normalizeSlugs(['a', 'b', 'a'])); // تکرار حذف می‌شه
        $this->assertNull(BlogTermRules::normalizeSlugs('a'));
        $this->assertNull(BlogTermRules::normalizeSlugs(['Bad Slug']));
        $this->assertNull(BlogTermRules::normalizeSlugs([5]));
        $this->assertNull(BlogTermRules::normalizeSlugs(['x' => 'a']));
        $this->assertNull(BlogTermRules::normalizeSlugs(array_map(fn ($i) => "tag-$i", range(1, BlogTermRules::TAGS_PER_POST_MAX + 1))));
        $this->assertCount(BlogTermRules::TAGS_PER_POST_MAX, BlogTermRules::normalizeSlugs(array_map(fn ($i) => "tag-$i", range(1, BlogTermRules::TAGS_PER_POST_MAX))));
    }
}
