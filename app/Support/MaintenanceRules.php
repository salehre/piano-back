<?php

namespace App\Support;

/**
 * قوانین حالت تعمیر سایت: وقتی روشنه، API برای همه به‌جز ادمین/پشتیبان ۵۰۳ می‌ده و سایت صفحه‌ی تعمیر نشون می‌ده.
 * پیام به هر زبان اختیاریه؛ بدون پیام، سایت متن پیش‌فرض خودش رو نشون می‌ده. وابستگی به لاراول و دیتابیس نداره.
 */
final class MaintenanceRules
{
    public const TEXT_MAX = 500;

    /** مسیرهایی که حتی توی حالت تعمیر بازن: ورود (برای ادمین)، وضعیت تعمیر، و برگشت از درگاه بانک (پرداخت‌های درحال انجام نباید خراب بشن) */
    public const ALWAYS_OPEN = ['api/auth/login', 'api/auth/me', 'api/auth/logout', 'api/site/maintenance', 'api/payments/callback/*'];

    /** @return array{enabled: bool, texts: array<string, string>} */
    public static function defaults(): array
    {
        return ['enabled' => false, 'texts' => []];
    }

    public static function normalize(mixed $raw): array
    {
        $out = self::defaults();
        if (! is_array($raw)) {
            return $out;
        }
        if (is_bool($raw['enabled'] ?? null)) {
            $out['enabled'] = $raw['enabled'];
        }
        $texts = is_array($raw['texts'] ?? null) ? $raw['texts'] : [];
        foreach (BlogRules::LOCALES as $locale) {
            $text = is_string($texts[$locale] ?? null) ? AuthRules::jsTrim($texts[$locale]) : '';
            if ($text !== '' && mb_strlen($text) <= self::TEXT_MAX) {
                $out['texts'][$locale] = $text;
            }
        }

        return $out;
    }

    /**
     * body: {enabled, texts: {fa: '...', en: '...'}}. زبانِ خالی نادیده گرفته می‌شه.
     *
     * @return array{0: array|null, 1: array|null} [تنظیمات برای ذخیره، خطا]
     */
    public static function validate(array $input): array
    {
        $enabled = $input['enabled'] ?? false;
        if (! is_bool($enabled)) {
            return [null, AuthRules::ref('admin.errors.invalid')];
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
                return [null, AuthRules::ref('admin.errors.maintenance.textTooLong', ['max' => self::TEXT_MAX])];
            }
            $texts[$locale] = $text;
        }

        return [['enabled' => $enabled, 'texts' => $texts], null];
    }

    /**
     * وضعیت عمومی برای سایت: {enabled, message}؛ message به زبان خواسته‌شده (با زبان‌های جایگزین) یا '' (سایت متن پیش‌فرض می‌ذاره).
     *
     * @return array{enabled: bool, message: string}
     */
    public static function present(array $settings, string $locale): array
    {
        $message = '';
        foreach ([$locale, ...BlogRules::FALLBACK_ORDER] as $candidate) {
            if (($settings['texts'][$candidate] ?? '') !== '') {
                $message = $settings['texts'][$candidate];
                break;
            }
        }

        return ['enabled' => (bool) $settings['enabled'], 'message' => $settings['enabled'] ? $message : ''];
    }
}
