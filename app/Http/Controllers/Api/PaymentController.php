<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\CouponService;
use App\Support\GatewayRules;
use App\Support\GatewaySettings;
use App\Support\Payment\PaymentGateways;
use App\Support\SubscriptionGrant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/** خرید اشتراک: ساخت پرداخت (checkout) و برگشت از درگاه (callback) */
class PaymentController extends Controller
{
    /**
     * body: {"period": "monthly" | "yearly", "returnPath": "/pricing", "coupon": "SPRING" (اختیاری)}
     * پاسخ: {"redirectUrl": "..."}؛ کاربر باید به این آدرس (درگاه بانک) هدایت بشه.
     * اگه کد تخفیف بیاد، همین‌جا دوباره بررسی می‌شه و مبلغ تخفیف‌خورده از بانک خواسته می‌شه؛ مبلغ همیشه سمت سرور حساب می‌شه.
     * خطاها: 422 (دوره نامعتبر یا plan.coupon.*)، 503 plan.paymentUnavailable (درگاه خاموشه)، 502 plan.paymentFailed (بانک نپذیرفت).
     */
    public function checkout(Request $request): JsonResponse
    {
        $period = AuthRules::asString($request->json('period'));
        if (! isset(GatewayRules::PERIOD_DAYS[$period])) {
            return ApiError::response(AuthRules::ref('plan.invalidPeriod'), 422);
        }

        $settings = GatewaySettings::payment();
        $gateway = GatewayRules::paymentUsable($settings) ? PaymentGateways::make($settings['provider'], $settings) : null;
        if ($gateway === null) {
            return ApiError::response(AuthRules::ref('plan.paymentUnavailable'), 503);
        }

        $returnPath = AuthRules::asString($request->json('returnPath'));
        if (! preg_match('~^/[A-Za-z0-9_/-]{0,60}$~', $returnPath) || str_contains($returnPath, '//')) {
            $returnPath = '/pricing';
        }

        $user = $request->user();
        $price = $period === 'yearly' ? $settings['priceYearly'] : $settings['priceMonthly'];
        $couponCode = AuthRules::asString($request->json('coupon'));

        // بررسی کد و ساخت پرداخت توی یک تراکنش با قفل روی ردیف کد، تا دو خرید همزمان از سقف استفاده رد نشن
        [$payment, $couponError] = DB::transaction(function () use ($user, $settings, $period, $price, $couponCode, $returnPath) {
            $applied = null;
            if ($couponCode !== '') {
                [$applied, $error] = CouponService::resolve($couponCode, $period, $price, (int) $user->id, true);
                if ($error !== null) {
                    return [null, $error];
                }
            }

            $payment = new Payment([
                'user_id' => $user->id,
                'provider' => $settings['provider'],
                'period' => $period,
                'amount' => $applied['final'] ?? $price,
                'coupon_id' => $applied['coupon']->id ?? null,
                'coupon_code' => $applied['coupon']->code ?? null,
                'original_amount' => $applied === null ? null : $price,
                'return_path' => $returnPath,
            ]);
            $payment->status = Payment::PENDING;
            $payment->save();

            return [$payment, null];
        });
        if ($couponError !== null) {
            return ApiError::response($couponError, 422);
        }

        try {
            $started = $gateway->start($payment, url('/api/payments/callback/'.$settings['provider']), (string) $user->phone);
        } catch (Throwable $e) {
            report($e);
            $payment->forceFill(['status' => Payment::FAILED, 'error' => mb_substr($e->getMessage(), 0, 250)])->save();

            return ApiError::response(AuthRules::ref('plan.paymentFailed'), 502);
        }

        $payment->forceFill(['authority' => $started['authority']])->save();

        return response()->json(['redirectUrl' => $started['url']]);
    }

    /**
     * برگشت کاربر از بانک (GET یا POST، بدون ورود). پرداخت فقط بعد از تأیید نهایی بانک معتبره
     * و اشتراک همون‌جا فعال می‌شه؛ بعد کاربر به سایت برمی‌گرده (?payment=success|failed).
     */
    public function callback(Request $request, string $provider): RedirectResponse
    {
        $params = array_merge($request->query(), $request->post());
        $settings = GatewaySettings::payment();
        $gateway = PaymentGateways::isProvider($provider) ? PaymentGateways::make($provider, $settings) : null;

        $authority = $gateway?->authorityFrom($params);
        $payment = $authority !== null ? Payment::where('provider', $provider)->where('authority', $authority)->first() : null;
        if ($gateway === null || $payment === null) {
            return $this->back('/pricing', false);
        }

        $paid = DB::transaction(function () use ($payment, $gateway, $params) {
            // قفل ردیف: اگه کاربر صفحه رو دوباره باز کنه، تأیید و فعال‌سازی فقط یک بار انجام می‌شه
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if ($locked->status !== Payment::PENDING) {
                return $locked->status === Payment::PAID;
            }

            if (! $gateway->callbackOk($params)) {
                $locked->forceFill(['status' => Payment::FAILED, 'error' => 'cancelled or failed at the bank'])->save();

                return false;
            }

            $result = $gateway->verify($locked);
            if (! $result['ok']) {
                $locked->forceFill(['status' => Payment::FAILED, 'error' => mb_substr((string) $result['error'], 0, 250)])->save();

                return false;
            }

            $locked->forceFill(['status' => Payment::PAID, 'ref_id' => $result['refId'], 'paid_at' => now(), 'error' => null])->save();
            SubscriptionGrant::extend((int) $locked->user_id, GatewayRules::PERIOD_DAYS[$locked->period]);

            return true;
        });

        if ($paid) {
            Cache::forget('admin:stats');
        }

        return $this->back($payment->return_path, $paid);
    }

    private function back(string $path, bool $success): RedirectResponse
    {
        $base = rtrim((string) config('services.frontend_url'), '/');

        return redirect()->away($base.$path.'?payment='.($success ? 'success' : 'failed'));
    }
}
