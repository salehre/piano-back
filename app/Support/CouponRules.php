<?php

namespace App\Support;

/**
 * قوانین کد تخفیف خرید اشتراک: اعتبارسنجی فرم ادمین، محاسبه‌ی مبلغ تخفیف و اینکه کد الان قابل استفاده‌ست یا نه.
 * وابستگی به لاراول و دیتابیس نداره (شمارش استفاده‌ها رو CouponService می‌ده)، تا مستقیم تست‌پذیر باشه.
 *
 * مبلغ‌ها به تومان‌اند. تخفیف هیچ‌وقت مبلغ نهایی رو از حداقل درگاه (GatewayRules::PRICE_MIN) پایین‌تر نمی‌بره،
 * چون درگاه بانکی مبلغ کمتر یا صفر رو نمی‌پذیره؛ برای همین درصد تخفیف حداکثر ۹۹ هست.
 */
final class CouponRules
{
    public const TYPES = ['percent', 'fixed'];

    /** any = هم ماهانه هم سالانه */
    public const PERIODS = ['any', 'monthly', 'yearly'];

    public const CODE_MIN = 3;

    public const CODE_MAX = 30;

    public const PERCENT_MIN = 1;

    public const PERCENT_MAX = 99;

    public const USES_MAX = 1_000_000;

    public const PER_USER_MAX = 100;

    public const NOTE_MAX = 200;

    /** پرداخت «در انتظار» تا این‌قدر دقیقه بعد از ساخته‌شدنش هنوز یک استفاده حساب می‌شه (جلوی عبور همزمان از سقف رو می‌گیره) */
    public const PENDING_MINUTES = 30;

    /** کد وارد‌شده → حروف بزرگ، ارقام لاتین، بدون فاصله‌ی اول و آخر؛ ورودی غیررشته '' می‌شه */
    public static function normalizeCode(mixed $raw): string
    {
        if (! is_string($raw)) {
            return '';
        }

        return mb_strtoupper(AuthRules::jsTrim(AuthRules::normalizeDigits($raw)));
    }

    /** فقط A-Z 0-9 _ - (۳ تا ۳۰ نویسه) */
    public static function validCode(string $code): bool
    {
        return preg_match('/^[A-Z0-9_-]{'.self::CODE_MIN.','.self::CODE_MAX.'}$/D', $code) === 1;
    }

    /**
     * body: {code, type: percent|fixed, value, period, maxUses (null = نامحدود), perUser, startsOn, expiresOn (YYYY-MM-DD یا null), isActive, note}.
     * خروجی با نام ستون‌های دیتابیس.
     *
     * @return array{0: array|null, 1: array|null} [مقدار برای ذخیره، خطا]
     */
    public static function validate(array $input): array
    {
        $code = self::normalizeCode($input['code'] ?? null);
        if (! self::validCode($code)) {
            return [null, AuthRules::ref('admin.errors.coupons.code', ['min' => self::CODE_MIN, 'max' => self::CODE_MAX])];
        }

        $type = $input['type'] ?? null;
        if (! is_string($type) || ! in_array($type, self::TYPES, true)) {
            return [null, AuthRules::ref('admin.errors.coupons.type')];
        }

        $value = $input['value'] ?? null;
        if ($type === 'percent' && ! self::intBetween($value, self::PERCENT_MIN, self::PERCENT_MAX)) {
            return [null, AuthRules::ref('admin.errors.coupons.valuePercent', ['min' => self::PERCENT_MIN, 'max' => self::PERCENT_MAX])];
        }
        if ($type === 'fixed' && ! self::intBetween($value, GatewayRules::PRICE_MIN, GatewayRules::PRICE_MAX)) {
            return [null, AuthRules::ref('admin.errors.coupons.valueFixed', ['min' => GatewayRules::PRICE_MIN, 'max' => GatewayRules::PRICE_MAX])];
        }

        $period = $input['period'] ?? 'any';
        if (! is_string($period) || ! in_array($period, self::PERIODS, true)) {
            return [null, AuthRules::ref('admin.errors.coupons.period')];
        }

        $maxUses = $input['maxUses'] ?? null; // لاراول '' رو null می‌کنه؛ null = نامحدود
        if ($maxUses !== null && ! self::intBetween($maxUses, 1, self::USES_MAX)) {
            return [null, AuthRules::ref('admin.errors.coupons.maxUses', ['max' => self::USES_MAX])];
        }

        $perUser = $input['perUser'] ?? 1;
        if (! self::intBetween($perUser, 1, self::PER_USER_MAX)) {
            return [null, AuthRules::ref('admin.errors.coupons.perUser', ['max' => self::PER_USER_MAX])];
        }

        $startsOn = $input['startsOn'] ?? null;
        $expiresOn = $input['expiresOn'] ?? null;
        foreach ([$startsOn, $expiresOn] as $date) {
            if ($date !== null && (! is_string($date) || ! SitePageRules::validDate($date))) {
                return [null, AuthRules::ref('admin.errors.coupons.dates')];
            }
        }
        if ($startsOn !== null && $expiresOn !== null && $expiresOn < $startsOn) {
            return [null, AuthRules::ref('admin.errors.coupons.dates')];
        }

        $isActive = $input['isActive'] ?? true;
        if (! is_bool($isActive)) {
            return [null, AuthRules::ref('admin.errors.coupons.invalid')];
        }

        $note = $input['note'] ?? null;
        if ($note !== null && ! is_string($note)) {
            return [null, AuthRules::ref('admin.errors.coupons.invalid')];
        }
        $note = $note === null ? '' : AuthRules::jsTrim($note);
        if (mb_strlen($note) > self::NOTE_MAX) {
            return [null, AuthRules::ref('admin.errors.coupons.note', ['max' => self::NOTE_MAX])];
        }

        return [[
            'code' => $code,
            'type' => $type,
            'value' => $value,
            'period' => $period,
            'max_uses' => $maxUses,
            'per_user' => $perUser,
            'starts_on' => $startsOn,
            'expires_on' => $expiresOn,
            'is_active' => $isActive,
            'note' => $note === '' ? null : $note,
        ], null];
    }

    /**
     * تخفیفِ یک کد روی یک قیمت. مبلغ نهایی کمتر از حداقل درگاه نمی‌شه (تخفیف به همون اندازه کم می‌شه).
     *
     * @return array{discount: int, final: int}
     */
    public static function evaluate(string $type, int $value, int $price): array
    {
        $discount = $type === 'percent' ? intdiv($price * $value, 100) : min($value, $price);
        $final = max($price - $discount, min($price, GatewayRules::PRICE_MIN));

        return ['discount' => $price - $final, 'final' => $final];
    }

    /**
     * null اگه کد الان برای این دوره قابل استفاده‌ست، وگرنه دلیلش:
     * invalid (غیرفعال) | notYet | expired | period | usedUp (سقف کل) | alreadyUsed (سقف همین کاربر).
     *
     * @param  array{is_active: bool, starts_on: ?string, expires_on: ?string, period: string, max_uses: ?int, per_user: int}  $coupon  تاریخ‌ها YYYY-MM-DD
     */
    public static function availability(array $coupon, string $period, string $today, int $usedTotal, int $usedByUser): ?string
    {
        if (! $coupon['is_active']) {
            return 'invalid';
        }
        if ($coupon['starts_on'] !== null && $today < $coupon['starts_on']) {
            return 'notYet';
        }
        if ($coupon['expires_on'] !== null && $today > $coupon['expires_on']) {
            return 'expired';
        }
        if ($coupon['period'] !== 'any' && $coupon['period'] !== $period) {
            return 'period';
        }
        if ($coupon['max_uses'] !== null && $usedTotal >= $coupon['max_uses']) {
            return 'usedUp';
        }
        if ($usedByUser >= $coupon['per_user']) {
            return 'alreadyUsed';
        }

        return null;
    }

    /** وضعیت کد برای فهرست ادمین: active | inactive | scheduled | expired | exhausted (usedPaid = تعداد پرداخت‌های موفق) */
    public static function status(array $coupon, string $today, int $usedPaid): string
    {
        return match (true) {
            ! $coupon['is_active'] => 'inactive',
            $coupon['starts_on'] !== null && $today < $coupon['starts_on'] => 'scheduled',
            $coupon['expires_on'] !== null && $today > $coupon['expires_on'] => 'expired',
            $coupon['max_uses'] !== null && $usedPaid >= $coupon['max_uses'] => 'exhausted',
            default => 'active',
        };
    }

    private static function intBetween(mixed $value, int $min, int $max): bool
    {
        return is_int($value) && $value >= $min && $value <= $max;
    }
}
