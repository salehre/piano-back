<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Payment;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\CouponRules;
use App\Support\CouponService;
use App\Support\GatewayRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** کدهای تخفیف خرید اشتراک (فقط ادمین): فهرست، ساخت، ویرایش و حذف */
class CouponController extends Controller
{
    public function index(): JsonResponse
    {
        $stats = $this->stats();

        return response()->json([
            'data' => Coupon::orderByDesc('id')->get()->map(fn (Coupon $c) => $this->row($c, $stats))->all(),
            'limits' => $this->limits(),
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $coupon = Coupon::find($id);
        if ($coupon === null) {
            return ApiError::response(AuthRules::ref('admin.errors.coupons.notFound'), 404);
        }

        return response()->json(['item' => $this->row($coupon, $this->stats()), 'limits' => $this->limits()]);
    }

    /**
     * body: {"code": "SPRING", "type": "percent"|"fixed", "value": 20, "period": "any"|"monthly"|"yearly",
     *        "maxUses": 100|null, "perUser": 1, "startsOn": "2026-12-20"|null, "expiresOn": "2027-01-05"|null, "isActive": true, "note": "..."}
     * درصد ۱ تا ۹۹ یا مبلغ ثابت به تومان؛ کد همیشه با حروف بزرگ ذخیره می‌شه.
     */
    public function store(Request $request): JsonResponse
    {
        [$data, $error] = CouponRules::validate($request->json()->all());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }
        if (Coupon::where('code', $data['code'])->exists()) {
            return ApiError::response(AuthRules::ref('admin.errors.coupons.codeTaken'), 422);
        }

        $coupon = Coupon::create($data);

        return response()->json(['item' => $this->row($coupon, $this->stats())], 201);
    }

    /** بدنه مثل store. کدی که یک بار توی پرداختی استفاده شده دیگه تغییر نمی‌کنه (بقیه‌ی فیلدها می‌شه). */
    public function update(Request $request, int $id): JsonResponse
    {
        $coupon = Coupon::find($id);
        if ($coupon === null) {
            return ApiError::response(AuthRules::ref('admin.errors.coupons.notFound'), 404);
        }

        [$data, $error] = CouponRules::validate($request->json()->all());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        if ($data['code'] !== $coupon->code) {
            if (Coupon::where('code', $data['code'])->where('id', '!=', $coupon->id)->exists()) {
                return ApiError::response(AuthRules::ref('admin.errors.coupons.codeTaken'), 422);
            }
            if (Payment::where('coupon_id', $coupon->id)->exists()) {
                return ApiError::response(AuthRules::ref('admin.errors.coupons.codeLocked'), 422);
            }
        }

        $coupon->update($data);

        return response()->json(['item' => $this->row($coupon->refresh(), $this->stats())]);
    }

    /** حذف کد؛ پرداخت‌های قبلی می‌مونن و کد توشون ثبت‌شده باقی می‌مونه */
    public function destroy(int $id): JsonResponse
    {
        $coupon = Coupon::find($id);
        if ($coupon === null) {
            return ApiError::response(AuthRules::ref('admin.errors.coupons.notFound'), 404);
        }
        $coupon->delete();

        return response()->json(null, 204);
    }

    /**
     * تعداد پرداخت‌های موفق و مجموع تخفیف‌های داده‌شده برای هر کد.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function stats()
    {
        return Payment::where('status', Payment::PAID)
            ->whereNotNull('coupon_id')
            ->groupBy('coupon_id')
            ->selectRaw('coupon_id, count(*) as used, coalesce(sum(original_amount - amount), 0) as saved')
            ->get()
            ->keyBy('coupon_id');
    }

    /** @return array<string, mixed> */
    private function row(Coupon $c, $stats): array
    {
        $used = (int) ($stats[$c->id]->used ?? 0);

        return [
            'id' => (int) $c->id,
            'code' => $c->code,
            'type' => $c->type,
            'value' => (int) $c->value,
            'period' => $c->period,
            'maxUses' => $c->max_uses === null ? null : (int) $c->max_uses,
            'perUser' => (int) $c->per_user,
            'startsOn' => $c->starts_on?->toDateString(),
            'expiresOn' => $c->expires_on?->toDateString(),
            'isActive' => (bool) $c->is_active,
            'note' => $c->note,
            'usedCount' => $used,
            'savedTotal' => (int) ($stats[$c->id]->saved ?? 0),
            'status' => CouponRules::status(CouponService::asRule($c), now()->toDateString(), $used),
            'createdAt' => $c->created_at?->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    private function limits(): array
    {
        return [
            'code' => ['min' => CouponRules::CODE_MIN, 'max' => CouponRules::CODE_MAX],
            'percent' => ['min' => CouponRules::PERCENT_MIN, 'max' => CouponRules::PERCENT_MAX],
            'fixed' => ['min' => GatewayRules::PRICE_MIN, 'max' => GatewayRules::PRICE_MAX],
            'maxUses' => CouponRules::USES_MAX,
            'perUser' => CouponRules::PER_USER_MAX,
            'note' => CouponRules::NOTE_MAX,
        ];
    }
}
