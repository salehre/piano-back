<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\CouponService;
use App\Support\GatewayRules;
use App\Support\GatewaySettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** بررسی کد تخفیف قبل از پرداخت (کاربر وارد‌شده) */
class CouponController extends Controller
{
    /**
     * body: {"code": "SPRING", "period": "monthly" | "yearly"}
     * پاسخ: {"code", "period", "originalAmount", "discount", "finalAmount"} (تومان)؛ فقط نمایشه و چیزی ذخیره نمی‌شه.
     * خطاها: 422 با کلید plan.invalidPeriod یا plan.coupon.<invalid|notYet|expired|period|usedUp|alreadyUsed|noDiscount>.
     */
    public function check(Request $request): JsonResponse
    {
        $period = AuthRules::asString($request->json('period'));
        if (! isset(GatewayRules::PERIOD_DAYS[$period])) {
            return ApiError::response(AuthRules::ref('plan.invalidPeriod'), 422);
        }

        $settings = GatewaySettings::payment();
        $price = $period === 'yearly' ? $settings['priceYearly'] : $settings['priceMonthly'];

        [$applied, $error] = CouponService::resolve(AuthRules::asString($request->json('code')), $period, $price, (int) $request->user()->id);
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        return response()->json([
            'code' => $applied['coupon']->code,
            'period' => $period,
            'originalAmount' => $applied['original'],
            'discount' => $applied['discount'],
            'finalAmount' => $applied['final'],
        ]);
    }
}
