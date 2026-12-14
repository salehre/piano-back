<?php

namespace App\Support;

/**
 * قوانین دسته‌بندی و برچسب‌های بلاگ که ادمین از پنل مدیریت می‌کنه. هر کدوم یک اسلاگ (برای آدرس و ذخیره) و
 * نام به هر زبان داره. وابستگی به لاراول و دیتابیس نداره، تا مستقیم تست‌پذیر باشه.
 */
final class BlogTermRules
{
    public const CATEGORY = 'category';

    public const TAG = 'tag';

    public const KINDS = [self::CATEGORY, self::TAG];

    /** اسلاگ دسته‌بندی توی ستون blog_posts.tag (۲۰ نویسه) ذخیره می‌شه، برای همین کوتاه‌تره */
    public const SLUG_MAX = [self::CATEGORY => 20, self::TAG => 40];

    public const NAME_MAX = 60;

    public const ORDER_MAX = 1000;

    /** حداکثر برچسب یک مقاله */
    public const TAGS_PER_POST_MAX = 8;

    public static function isKind(mixed $kind): bool
    {
        return is_string($kind) && in_array($kind, self::KINDS, true);
    }

    public static function validSlug(string $kind, string $slug): bool
    {
        return isset(self::SLUG_MAX[$kind]) && mb_strlen($slug) <= self::SLUG_MAX[$kind] && preg_match(BlogRules::SLUG_PATTERN, $slug) === 1;
    }

    /**
     * body: {slug, sortOrder, names: {fa: '...', en: '...'}}. نام زبانِ خالی نادیده گرفته می‌شه ولی حداقل یک نام لازمه.
     *
     * @return array{0: array{slug: string, sort_order: int, names: array<string, string>}|null, 1: array|null} [مقدار تمیز، خطا]
     */
    public static function validate(string $kind, array $input): array
    {
        $slug = is_string($input['slug'] ?? null) ? AuthRules::jsTrim($input['slug']) : '';
        if (! self::validSlug($kind, $slug)) {
            return [null, AuthRules::ref('admin.errors.blogTerms.slug', ['max' => self::SLUG_MAX[$kind] ?? self::SLUG_MAX[self::TAG]])];
        }

        $order = $input['sortOrder'] ?? 0; // لاراول '' رو null می‌کنه
        $order = $order ?? 0;
        if (! is_int($order) || $order < 0 || $order > self::ORDER_MAX) {
            return [null, AuthRules::ref('admin.errors.blogTerms.order', ['max' => self::ORDER_MAX])];
        }

        $rawNames = $input['names'] ?? [];
        if (! is_array($rawNames)) {
            return [null, AuthRules::ref('admin.errors.invalid')];
        }
        $names = [];
        foreach ($rawNames as $locale => $name) {
            if (! is_string($locale) || ! in_array($locale, BlogRules::LOCALES, true) || ($name !== null && ! is_string($name))) {
                return [null, AuthRules::ref('admin.errors.invalid')];
            }
            $name = AuthRules::jsTrim((string) $name);
            if ($name === '') {
                continue;
            }
            if (mb_strlen($name) > self::NAME_MAX) {
                return [null, AuthRules::ref('admin.errors.blogTerms.nameTooLong', ['max' => self::NAME_MAX])];
            }
            $names[$locale] = $name;
        }
        if ($names === []) {
            return [null, AuthRules::ref('admin.errors.blogTerms.noName')];
        }

        return [['slug' => $slug, 'sort_order' => $order, 'names' => $names], null];
    }

    /**
     * نام نمایشی به زبان خواسته‌شده؛ اگه نبود به ترتیب زبان‌های جایگزین (en، fa، ar، tr) و در نهایت خود اسلاگ.
     *
     * @param  array<string, string>  $names  locale → name
     */
    public static function label(array $names, string $locale, string $slug): string
    {
        foreach ([$locale, ...BlogRules::FALLBACK_ORDER] as $candidate) {
            if (is_string($names[$candidate] ?? null) && $names[$candidate] !== '') {
                return $names[$candidate];
            }
        }

        return $slug;
    }

    /**
     * فهرست اسلاگ برچسب‌های یک مقاله: آرایه‌ی بدون تکرار از اسلاگ‌های معتبر، حداکثر TAGS_PER_POST_MAX. null اگه نامعتبره.
     * وجود داشتن اسلاگ‌ها توی دیتابیس جدا (توی کنترلر) چک می‌شه.
     *
     * @return list<string>|null
     */
    public static function normalizeSlugs(mixed $value): ?array
    {
        $value = $value ?? [];
        if (! is_array($value) || ! array_is_list($value) || count($value) > self::TAGS_PER_POST_MAX) {
            return null;
        }
        $slugs = [];
        foreach ($value as $slug) {
            if (! is_string($slug) || ! self::validSlug(self::TAG, $slug)) {
                return null;
            }
            $slugs[$slug] = true;
        }

        return array_keys($slugs);
    }
}
