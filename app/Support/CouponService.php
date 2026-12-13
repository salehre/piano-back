<?php

namespace App\Support;

use App\Models\Coupon;
use App\Models\Payment;

/** پیدا کردن کد تخفیف، شمارش استفاده‌ها از جدول payments و محاسبه‌ی مبلغ (قوانین توی CouponRules) */
final class CouponService
{
    /**
     * کد وارد‌شده رو برای یک کاربر، دوره و قیمت بررسی می‌کنه.
     * خطاها به شکل plan.coupon.<invalid|notYet|expired|period|usedUp|alreadyUsed|noDiscount> برمی‌گردن.
     * lock = true: ردیف کد قفل می‌شه (داخل تراکنش checkout)، تا دو خرید همزمان از سقف استفاده رد نشن.
     *
     * @return array{0: array{coupon: Coupon, original: int, discount: int, final: int}|null, 1: array|null} [نتیجه، خطا]
     */
    public static function resolve(string $rawCode, string $period, int $price, int $userId, bool $lock = false): array
    {
        $code = CouponRules::normalizeCode($rawCode);
        $coupon = null;
        if (CouponRules::validCode($code)) {
            $query = Coupon::where('code', $code);
            $coupon = ($lock ? $query->lockForUpdate() : $query)->first();
        }
        if ($coupon === null) {
            return [null, AuthRules::ref('plan.coupon.invalid')];
        }

        [$total, $mine] = self::usage((int) $coupon->id, $userId);
        $reason = CouponRules::availability(self::asRule($coupon), $period, now()->toDateString(), $total, $mine);
        if ($reason !== null) {
            return [null, AuthRules::ref('plan.coupon.'.$reason)];
        }

        $calc = CouponRules::evaluate($coupon->type, (int) $coupon->value, $price);
        if ($calc['discount'] <= 0) {
            return [null, AuthRules::ref('plan.coupon.noDiscount')];
        }

        return [['coupon' => $coupon, 'original' => $price, 'discount' => $calc['discount'], 'final' => $calc['final']], null];
    }

    /**
     * تعداد استفاده‌ی یک کد: پرداخت‌های موفق + پرداخت‌های «در انتظارِ» تازه (CouponRules::PENDING_MINUTES).
     *
     * @return array{0: int, 1: int} [کل، همین کاربر]
     */
    public static function usage(int $couponId, int $userId): array
    {
        $base = Payment::where('coupon_id', $couponId)->where(function ($q) {
            $q->where('status', Payment::PAID)->orWhere(function ($w) {
                $w->where('status', Payment::PENDING)->where('created_at', '>', now()->subMinutes(CouponRules::PENDING_MINUTES));
            });
        });

        return [(clone $base)->count(), (clone $base)->where('user_id', $userId)->count()];
    }

    /** @return array{is_active: bool, starts_on: ?string, expires_on: ?string, period: string, max_uses: ?int, per_user: int} */
    public static function asRule(Coupon $coupon): array
    {
        return [
            'is_active' => (bool) $coupon->is_active,
            'starts_on' => $coupon->starts_on?->toDateString(),
            'expires_on' => $coupon->expires_on?->toDateString(),
            'period' => (string) $coupon->period,
            'max_uses' => $coupon->max_uses === null ? null : (int) $coupon->max_uses,
            'per_user' => (int) $coupon->per_user,
        ];
    }
}
