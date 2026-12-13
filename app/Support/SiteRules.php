<?php

namespace App\Support;

/**
 * قوانین «اطلاعات تماس و شبکه‌های اجتماعی» سایت (قابل‌ویرایش از پنل ادمین؛ ردیف site توی جدول settings).
 * وابستگی به لاراول نداره، تا مستقیم تست‌پذیر باشه.
 */
final class SiteRules
{
    /** شبکه‌های اجتماعی پشتیبانی‌شده؛ ترتیب همین ترتیب نمایش توی فوتر سایته. هر کدوم آیکون خودش رو توی فرانت داره. */
    public const SOCIALS = ['telegram', 'instagram', 'github', 'reddit', 'x', 'youtube', 'linkedin'];

    public const EMAIL_MAX = 120;

    public const URL_MAX = 200;

    /** @return array{email: string, phone: string, mapLat: float, mapLng: float, socials: array<string, string>} */
    public static function defaults(): array
    {
        return [
            'email' => '',
            'phone' => '',
            'mapLat' => 0.0,
            'mapLng' => 0.0,
            'socials' => array_fill_keys(self::SOCIALS, ''),
        ];
    }

    /** مقدار ذخیره‌شده → تنظیمات معتبر؛ فیلد خراب یا غایب = پیش‌فرضش */
    public static function normalize(mixed $raw): array
    {
        $out = self::defaults();
        if (! is_array($raw)) {
            return $out;
        }

        if (is_string($raw['email'] ?? null) && self::validEmail($raw['email'])) {
            $out['email'] = $raw['email'];
        }
        if (is_string($raw['phone'] ?? null) && self::validPhone($raw['phone'])) {
            $out['phone'] = $raw['phone'];
        }
        if (self::validCoordinate($raw['mapLat'] ?? null, 90) && self::validCoordinate($raw['mapLng'] ?? null, 180)) {
            $out['mapLat'] = (float) $raw['mapLat'];
            $out['mapLng'] = (float) $raw['mapLng'];
        }
        $socials = is_array($raw['socials'] ?? null) ? $raw['socials'] : [];
        foreach (self::SOCIALS as $id) {
            if (is_string($socials[$id] ?? null) && self::validUrl($socials[$id])) {
                $out['socials'][$id] = $socials[$id];
            }
        }

        return $out;
    }

    /**
     * body: {email, phone, mapLat, mapLng, socials: {telegram: url, ...}}. ایمیل، تلفن و هر لینک خالی یعنی «نمایش نده».
     *
     * @return array{0: array|null, 1: array|null} [تنظیمات برای ذخیره، خطا]
     */
    public static function validate(array $input): array
    {
        // لاراول رشته‌ی خالی توی بدنه‌ی JSON رو null می‌کنه (ConvertEmptyStringsToNull)؛ null یعنی همون «خالی»
        $rawEmail = $input['email'] ?? '';
        $email = is_string($rawEmail) ? AuthRules::jsTrim($rawEmail) : null;
        if ($email === null || ! self::validEmail($email)) {
            return [null, AuthRules::ref('admin.errors.site.email', ['max' => self::EMAIL_MAX])];
        }

        $rawPhone = $input['phone'] ?? '';
        $phone = is_string($rawPhone) ? AuthRules::jsTrim(AuthRules::normalizeDigits($rawPhone)) : null;
        if ($phone === null || ! self::validPhone($phone)) {
            return [null, AuthRules::ref('admin.errors.site.phone')];
        }

        $lat = $input['mapLat'] ?? null;
        $lng = $input['mapLng'] ?? null;
        if (! self::validCoordinate($lat, 90) || ! self::validCoordinate($lng, 180)) {
            return [null, AuthRules::ref('admin.errors.site.map')];
        }

        $rawSocials = is_array($input['socials'] ?? null) ? $input['socials'] : [];
        $socials = [];
        foreach (self::SOCIALS as $id) {
            $url = is_string($rawSocials[$id] ?? null) ? AuthRules::jsTrim($rawSocials[$id]) : '';
            if (! self::validUrl($url)) {
                return [null, AuthRules::ref('admin.errors.site.socialUrl', ['name' => $id, 'max' => self::URL_MAX])];
            }
            $socials[$id] = $url;
        }

        return [[
            'email' => $email,
            'phone' => $phone,
            'mapLat' => round((float) $lat, 6),
            'mapLng' => round((float) $lng, 6),
            'socials' => $socials,
        ], null];
    }

    /**
     * شکل عمومی (بدون ورود) برای سایت: لینک خالی حذف می‌شه، ولی ایمیل و تلفن خالی هم خالی می‌رن تا فرانت کانال رو پنهان کنه.
     *
     * @return array{email: string, phone: string, map: array{lat: float, lng: float}, socials: list<array{id: string, url: string}>}
     */
    public static function present(array $settings): array
    {
        $socials = [];
        foreach (self::SOCIALS as $id) {
            $url = $settings['socials'][$id] ?? '';
            if ($url !== '') {
                $socials[] = ['id' => $id, 'url' => $url];
            }
        }

        return [
            'email' => $settings['email'],
            'phone' => $settings['phone'],
            'map' => ['lat' => $settings['mapLat'], 'lng' => $settings['mapLng']],
            'socials' => $socials,
        ];
    }

    /** خالی مجازه (یعنی نمایش داده نشه) */
    public static function validEmail(string $value): bool
    {
        if ($value === '') {
            return true;
        }

        return mb_strlen($value) <= self::EMAIL_MAX && filter_var($value, FILTER_VALIDATE_EMAIL) !== false;
    }

    /** خالی مجازه. فقط ارقام، فاصله، خط تیره، پرانتز و + اولش (مثل ‎+98 993 007 8591‎) */
    public static function validPhone(string $value): bool
    {
        if ($value === '') {
            return true;
        }

        return preg_match('/^\+?[0-9][0-9 ()\-]{3,22}[0-9]$/D', $value) === 1;
    }

    /** خالی مجازه. فقط https (جلوی javascript: و آدرس‌های ناامن رو می‌گیره) */
    public static function validUrl(string $value): bool
    {
        if ($value === '') {
            return true;
        }

        return mb_strlen($value) <= self::URL_MAX
            && preg_match('#^https://[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)+(:[0-9]{1,5})?(/[^\s<>"\'\\\\]*)?$#D', $value) === 1;
    }

    /** عدد (نه رشته) توی بازه‌ی [-max, max] */
    public static function validCoordinate(mixed $value, int $max): bool
    {
        return (is_int($value) || is_float($value)) && is_finite((float) $value) && abs((float) $value) <= $max;
    }
}
