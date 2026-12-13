<?php

namespace App\Support;

/**
 * قوانین متن صفحه‌های «قوانین و مقررات»، «حریم خصوصی» و «درباره‌ی ما» که ادمین از پنل ویرایش می‌کنه.
 * هر صفحه برای هر زبان (BlogRules::LOCALES) یک متن مستقل داره؛ زبانِ خالی یعنی «متن پیش‌فرض خود سایت».
 * وابستگی به لاراول نداره، تا مستقیم تست‌پذیر باشه.
 *
 * شکل متن صفحه‌های حقوقی (terms, privacy): {title, intro, sections: [{title, text, items: [string]}]}
 * شکل متن «درباره‌ی ما»: {title, subtitle, story: {title, p1, p2}, features: {title, items: {piano|learn|practice|yours: {title, text}}},
 *   values: {title, items: {simple|privacy|better: {title, text}}}, creator: {title, text}, cta: {title, text}}
 */
final class SitePageRules
{
    public const PAGES = ['terms', 'privacy', 'about'];

    /** صفحه‌هایی که بخش‌های متغیر (عنوان + متن + لیست) دارن و تاریخ «آخرین به‌روزرسانی» نشون می‌دن */
    public const LEGAL = ['terms', 'privacy'];

    public const ABOUT_FEATURES = ['piano', 'learn', 'practice', 'yours'];

    public const ABOUT_VALUES = ['simple', 'privacy', 'better'];

    public const TITLE_MAX = 200;

    public const INTRO_MAX = 1500;

    public const SECTION_TEXT_MAX = 4000;

    public const ITEM_MAX = 1000;

    public const SECTIONS_MAX = 30;

    public const ITEMS_MAX = 20;

    /** هر متن «درباره‌ی ما» (به‌جز عنوان‌ها که TITLE_MAX دارن) */
    public const ABOUT_TEXT_MAX = 1500;

    public static function isPage(mixed $page): bool
    {
        return is_string($page) && in_array($page, self::PAGES, true);
    }

    public static function isLegal(string $page): bool
    {
        return in_array($page, self::LEGAL, true);
    }

    /** @return list<string> مسیرهای نقطه‌ای همه‌ی متن‌های «درباره‌ی ما»، مثلاً features.items.piano.title */
    public static function aboutPaths(): array
    {
        $paths = ['title', 'subtitle', 'story.title', 'story.p1', 'story.p2', 'features.title'];
        foreach (self::ABOUT_FEATURES as $id) {
            $paths[] = "features.items.$id.title";
            $paths[] = "features.items.$id.text";
        }
        $paths[] = 'values.title';
        foreach (self::ABOUT_VALUES as $id) {
            $paths[] = "values.items.$id.title";
            $paths[] = "values.items.$id.text";
        }
        array_push($paths, 'creator.title', 'creator.text', 'cta.title', 'cta.text');

        return $paths;
    }

    /** مقدار ذخیره‌شده‌ی یک صفحه → شکل معتبر {updatedAt, locales}؛ زبان یا فیلد خراب نادیده گرفته می‌شه */
    public static function normalize(string $page, mixed $raw): array
    {
        $raw = is_array($raw) ? $raw : [];
        $updatedAt = is_string($raw['updatedAt'] ?? null) && self::validDate($raw['updatedAt']) ? $raw['updatedAt'] : null;

        $locales = [];
        $stored = is_array($raw['locales'] ?? null) ? $raw['locales'] : [];
        foreach (BlogRules::LOCALES as $locale) {
            $content = self::cleanLocale($page, $stored[$locale] ?? null);
            if ($content !== null && self::localeError($page, $content) === null) {
                $locales[$locale] = $content;
            }
        }

        return ['updatedAt' => self::isLegal($page) ? $updatedAt : null, 'locales' => $locales];
    }

    /**
     * body: {updatedAt: 'YYYY-MM-DD' (فقط صفحه‌های حقوقی), locales: {fa: {...}, en: {...}}}.
     * زبانی که همه‌ی فیلدهاش خالیه ذخیره نمی‌شه (یعنی سایت متن پیش‌فرضش رو نشون می‌ده)؛ زبانِ نیمه‌پر خطاست.
     *
     * @return array{0: array|null, 1: array|null} [مقدار برای ذخیره، خطا]
     */
    public static function validate(string $page, array $input): array
    {
        $invalid = AuthRules::ref('admin.errors.pages.invalid');
        if (! self::isPage($page) || ! is_array($input['locales'] ?? null)) {
            return [null, $invalid];
        }

        $updatedAt = null;
        if (self::isLegal($page)) {
            $updatedAt = $input['updatedAt'] ?? null;
            if (! is_string($updatedAt) || ! self::validDate($updatedAt)) {
                return [null, AuthRules::ref('admin.errors.pages.date')];
            }
        }

        $locales = [];
        foreach ($input['locales'] as $locale => $raw) {
            if (! is_string($locale) || ! in_array($locale, BlogRules::LOCALES, true) || ! is_array($raw)) {
                return [null, $invalid];
            }

            $tooLong = self::tooLong($page, $raw);
            if ($tooLong !== null) {
                return [null, AuthRules::ref('admin.errors.pages.tooLong', ['locale' => $locale, 'max' => $tooLong])];
            }
            if (self::isLegal($page)) {
                $sections = is_array($raw['sections'] ?? null) ? $raw['sections'] : [];
                if (count($sections) > self::SECTIONS_MAX) {
                    return [null, AuthRules::ref('admin.errors.pages.tooManySections', ['max' => self::SECTIONS_MAX])];
                }
                foreach ($sections as $s) {
                    if (is_array($s) && is_array($s['items'] ?? null) && count($s['items']) > self::ITEMS_MAX) {
                        return [null, AuthRules::ref('admin.errors.pages.tooManyItems', ['max' => self::ITEMS_MAX])];
                    }
                }
            }

            $content = self::cleanLocale($page, $raw);
            if ($content === null) {
                continue; // همه‌ی فیلدها خالی: این زبان ذخیره نمی‌شه
            }
            if (self::localeError($page, $content) !== null) {
                return [null, AuthRules::ref('admin.errors.pages.localeIncomplete', ['locale' => $locale])];
            }
            $locales[$locale] = $content;
        }

        return [['updatedAt' => $updatedAt, 'locales' => $locales], null];
    }

    /**
     * شکل عمومی (بدون ورود) برای یک زبان؛ content = null یعنی برای این زبان متنی ذخیره نشده و سایت متن پیش‌فرضش رو نشون می‌ده.
     *
     * @return array{page: string, locale: string, updatedAt: ?string, content: ?array}
     */
    public static function present(string $page, string $locale, array $stored): array
    {
        return [
            'page' => $page,
            'locale' => $locale,
            'updatedAt' => $stored['updatedAt'] ?? null,
            'content' => $stored['locales'][$locale] ?? null,
        ];
    }

    public static function validDate(string $value): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $m) !== 1) {
            return false;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
    }

    /**
     * ورودی خام یک زبان → شکل تمیز (trim، حذف ردیف‌های کاملاً خالی)، یا null اگه همه‌چیزش خالیه.
     * کامل‌بودن اینجا بررسی نمی‌شه (localeError).
     */
    private static function cleanLocale(string $page, mixed $raw): ?array
    {
        if (! is_array($raw)) {
            return null;
        }

        return self::isLegal($page) ? self::cleanLegal($raw) : self::cleanAbout($raw);
    }

    private static function cleanLegal(array $raw): ?array
    {
        $title = self::str($raw['title'] ?? null);
        $intro = self::str($raw['intro'] ?? null);

        $sections = [];
        foreach (is_array($raw['sections'] ?? null) ? array_values($raw['sections']) : [] as $s) {
            if (! is_array($s)) {
                continue;
            }
            $items = [];
            foreach (is_array($s['items'] ?? null) ? array_values($s['items']) : [] as $item) {
                $item = self::str($item);
                if ($item !== '') {
                    $items[] = $item;
                }
            }
            $section = ['title' => self::str($s['title'] ?? null), 'text' => self::str($s['text'] ?? null), 'items' => $items];
            if ($section['title'] !== '' || $section['text'] !== '' || $items !== []) {
                $sections[] = $section;
            }
        }

        if ($title === '' && $intro === '' && $sections === []) {
            return null;
        }

        return ['title' => $title, 'intro' => $intro, 'sections' => $sections];
    }

    private static function cleanAbout(array $raw): ?array
    {
        $out = [];
        $any = false;
        foreach (self::aboutPaths() as $path) {
            $value = self::str(self::get($raw, $path));
            $any = $any || $value !== '';
            self::set($out, $path, $value);
        }

        return $any ? $out : null;
    }

    /** null اگه زبان کامله، وگرنه کد مشکل */
    private static function localeError(string $page, array $content): ?string
    {
        if (self::isLegal($page)) {
            if ($content['title'] === '' || $content['intro'] === '' || $content['sections'] === []) {
                return 'incomplete';
            }
            foreach ($content['sections'] as $s) {
                if ($s['title'] === '' || $s['text'] === '') {
                    return 'incomplete';
                }
            }

            return null;
        }

        foreach (self::aboutPaths() as $path) {
            if (self::get($content, $path) === '') {
                return 'incomplete';
            }
        }

        return null;
    }

    /** اگه فیلدی از سقفش بلندتره همون سقف، وگرنه null (روی ورودی خام، قبل از trim) */
    private static function tooLong(string $page, array $raw): ?int
    {
        if (self::isLegal($page)) {
            $limits = [['title', self::TITLE_MAX], ['intro', self::INTRO_MAX]];
            foreach ($limits as [$field, $max]) {
                if (is_string($raw[$field] ?? null) && mb_strlen($raw[$field]) > $max) {
                    return $max;
                }
            }
            foreach (is_array($raw['sections'] ?? null) ? $raw['sections'] : [] as $s) {
                if (! is_array($s)) {
                    continue;
                }
                if (is_string($s['title'] ?? null) && mb_strlen($s['title']) > self::TITLE_MAX) {
                    return self::TITLE_MAX;
                }
                if (is_string($s['text'] ?? null) && mb_strlen($s['text']) > self::SECTION_TEXT_MAX) {
                    return self::SECTION_TEXT_MAX;
                }
                foreach (is_array($s['items'] ?? null) ? $s['items'] : [] as $item) {
                    if (is_string($item) && mb_strlen($item) > self::ITEM_MAX) {
                        return self::ITEM_MAX;
                    }
                }
            }

            return null;
        }

        foreach (self::aboutPaths() as $path) {
            $value = self::get($raw, $path);
            $max = ($path === 'title' || str_ends_with($path, '.title')) ? self::TITLE_MAX : self::ABOUT_TEXT_MAX;
            if (is_string($value) && mb_strlen($value) > $max) {
                return $max;
            }
        }

        return null;
    }

    private static function str(mixed $value): string
    {
        return is_string($value) ? AuthRules::jsTrim($value) : '';
    }

    private static function get(array $data, string $path): mixed
    {
        $node = $data;
        foreach (explode('.', $path) as $key) {
            if (! is_array($node) || ! array_key_exists($key, $node)) {
                return null;
            }
            $node = $node[$key];
        }

        return $node;
    }

    private static function set(array &$data, string $path, string $value): void
    {
        $node = &$data;
        foreach (explode('.', $path) as $key) {
            if (! isset($node[$key]) || ! is_array($node[$key])) {
                $node[$key] = [];
            }
            $node = &$node[$key];
        }
        $node = $value;
    }
}
