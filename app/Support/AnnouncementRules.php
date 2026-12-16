<?php

namespace App\Support;

/**
 * قوانین بنر اعلان سراسری سایت (مثلاً «فردا ساعت ۲ بروزرسانی داریم») که ادمین از پنل می‌ذاره.
 * متن به هر زبان جدا نوشته می‌شه؛ زبانی که متن نداره از زبان‌های جایگزین (BlogRules::FALLBACK_ORDER) استفاده می‌کنه.
 * وابستگی به لاراول و دیتابیس نداره، تا مستقیم تست‌پذیر باشه.
 */
final class AnnouncementRules
{
    public const KINDS = ['info', 'success', 'warning'];

    public const TEXT_MAX = 300;

    public const LINK_MAX = 200;

    /** @return array{enabled: bool, kind: string, dismissible: bool, startsOn: ?string, endsOn: ?string, link: string, texts: array<string, string>} */
    public static function defaults(): array
    {
        return ['enabled' => false, 'kind' => 'info', 'dismissible' => true, 'startsOn' => null, 'endsOn' => null, 'link' => '', 'texts' => []];
    }

    /** مقدار ذخیره‌شده → تنظیمات معتبر؛ فیلد خراب یا غایب = پیش‌فرضش */
    public static function normalize(mixed $raw): array
    {
        $out = self::defaults();
        if (! is_array($raw)) {
            return $out;
        }

        foreach (['enabled', 'dismissible'] as $flag) {
            if (is_bool($raw[$flag] ?? null)) {
                $out[$flag] = $raw[$flag];
            }
        }
        if (is_string($raw['kind'] ?? null) && in_array($raw['kind'], self::KINDS, true)) {
            $out['kind'] = $raw['kind'];
        }
        foreach (['startsOn', 'endsOn'] as $field) {
            if (is_string($raw[$field] ?? null) && SitePageRules::validDate($raw[$field])) {
                $out[$field] = $raw[$field];
            }
        }
        if (is_string($raw['link'] ?? null) && SiteRules::validUrl($raw['link'])) {
            $out['link'] = $raw['link'];
        }
        $texts = is_array($raw['texts'] ?? null) ? $raw['texts'] : [];
        foreach (BlogRules::LOCALES as $locale) {
            $text = is_string($texts[$locale] ?? null) ? AuthRules::jsTrim($texts[$locale]) : '';
            if ($text !== '' && mb_strlen($text) <= self::TEXT_MAX && ! self::hasLineBreak($text)) {
                $out['texts'][$locale] = $text;
            }
        }

        return $out;
    }

    /**
     * body: {enabled, kind, dismissible, startsOn, endsOn (YYYY-MM-DD یا null)، link (https یا خالی)، texts: {fa: '...', en: '...'}}.
     * متن هر زبان یک خطه (حداکثر ۳۰۰ نویسه)؛ روشن‌کردن بنر بدون هیچ متنی خطاست.
     *
     * @return array{0: array|null, 1: array|null} [تنظیمات برای ذخیره، خطا]
     */
    public static function validate(array $input): array
    {
        $enabled = $input['enabled'] ?? false;
        $dismissible = $input['dismissible'] ?? true;
        if (! is_bool($enabled) || ! is_bool($dismissible)) {
            return [null, AuthRules::ref('admin.errors.invalid')];
        }

        $kind = $input['kind'] ?? 'info';
        if (! is_string($kind) || ! in_array($kind, self::KINDS, true)) {
            return [null, AuthRules::ref('admin.errors.announcement.kind')];
        }

        $dates = [];
        foreach (['startsOn', 'endsOn'] as $field) {
            $value = $input[$field] ?? null; // لاراول '' رو null می‌کنه
            if ($value !== null && (! is_string($value) || ! SitePageRules::validDate($value))) {
                return [null, AuthRules::ref('admin.errors.announcement.dates')];
            }
            $dates[$field] = $value;
        }
        if ($dates['startsOn'] !== null && $dates['endsOn'] !== null && $dates['endsOn'] < $dates['startsOn']) {
            return [null, AuthRules::ref('admin.errors.announcement.dates')];
        }

        $link = $input['link'] ?? '';
        $link = is_string($link) ? AuthRules::jsTrim($link) : null;
        if ($link === null || ! SiteRules::validUrl($link)) {
            return [null, AuthRules::ref('admin.errors.announcement.link', ['max' => self::LINK_MAX])];
        }

        $rawTexts = $input['texts'] ?? [];
        if (! is_array($rawTexts)) {
            return [null, AuthRules::ref('admin.errors.invalid')];
        }
        $texts = [];
        foreach ($rawTexts as $locale => $text) {
            if (! is_string($locale) || ! in_array($locale, BlogRules::LOCALES, true) || ($text !== null && ! is_string($text))) {
                return [null, AuthRules::ref('admin.errors.invalid')];
            }
            $text = AuthRules::jsTrim((string) $text);
            if ($text === '') {
                continue;
            }
            if (mb_strlen($text) > self::TEXT_MAX) {
                return [null, AuthRules::ref('admin.errors.announcement.textTooLong', ['max' => self::TEXT_MAX])];
            }
            if (self::hasLineBreak($text)) {
                return [null, AuthRules::ref('admin.errors.announcement.singleLine')];
            }
            $texts[$locale] = $text;
        }
        if ($enabled && $texts === []) {
            return [null, AuthRules::ref('admin.errors.announcement.noText')];
        }

        return [['enabled' => $enabled, 'kind' => $kind, 'dismissible' => $dismissible, 'startsOn' => $dates['startsOn'], 'endsOn' => $dates['endsOn'], 'link' => $link, 'texts' => $texts], null];
    }

    /**
     * بنری که الان باید توی سایت (به زبان locale) نشون داده بشه، یا null (خاموش، خارج از بازه یا بدون متن).
     * version با عوض‌شدن متن/لینک/نوع عوض می‌شه، تا بنری که کاربر بسته دوباره برای بنر تازه نشون داده بشه.
     *
     * @return array{kind: string, text: string, link: string, dismissible: bool, version: string}|null
     */
    public static function present(array $settings, string $locale, string $today): ?array
    {
        if (! $settings['enabled']) {
            return null;
        }
        if ($settings['startsOn'] !== null && $today < $settings['startsOn']) {
            return null;
        }
        if ($settings['endsOn'] !== null && $today > $settings['endsOn']) {
            return null;
        }

        $text = '';
        foreach ([$locale, ...BlogRules::FALLBACK_ORDER] as $candidate) {
            if (($settings['texts'][$candidate] ?? '') !== '') {
                $text = $settings['texts'][$candidate];
                break;
            }
        }
        if ($text === '') {
            return null;
        }

        return [
            'kind' => $settings['kind'],
            'text' => $text,
            'link' => $settings['link'],
            'dismissible' => $settings['dismissible'],
            'version' => substr(md5(json_encode([$settings['kind'], $text, $settings['link']], JSON_UNESCAPED_UNICODE)), 0, 10),
        ];
    }

    private static function hasLineBreak(string $text): bool
    {
        return preg_match('/[\r\n]/', $text) === 1;
    }
}
