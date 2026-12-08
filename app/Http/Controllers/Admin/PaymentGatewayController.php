<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiError;
use App\Support\GatewayRules;
use App\Support\GatewaySettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** تنظیمات درگاه بانکی (فقط ادمین). رمزها هیچ‌وقت برنمی‌گردن؛ فقط «تنظیم شده؟» و چهار حرف آخر */
class PaymentGatewayController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json($this->payload(GatewaySettings::payment()));
    }

    /**
     * body: {enabled, provider, sandbox, priceMonthly, priceYearly, zarinpalMerchantId?, idpayApiKey?}
     * رمز خالی/نبودنش یعنی همون قبلی بمونه.
     */
    public function update(Request $request): JsonResponse
    {
        [$settings, $error] = GatewayRules::validatePayment($request->json()->all(), GatewaySettings::payment());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        GatewaySettings::savePayment($settings);

        return response()->json($this->payload($settings));
    }

    private function payload(array $s): array
    {
        return [
            'settings' => [
                'enabled' => $s['enabled'],
                'provider' => $s['provider'],
                'sandbox' => $s['sandbox'],
                'priceMonthly' => $s['priceMonthly'],
                'priceYearly' => $s['priceYearly'],
                'zarinpal' => ['configured' => $s['zarinpalMerchantId'] !== '', 'hint' => GatewayRules::hint($s['zarinpalMerchantId'])],
                'idpay' => ['configured' => $s['idpayApiKey'] !== '', 'hint' => GatewayRules::hint($s['idpayApiKey'])],
            ],
            'defaults' => ['priceMonthly' => GatewayRules::DEFAULT_PRICE_MONTHLY, 'priceYearly' => GatewayRules::DEFAULT_PRICE_YEARLY],
            'limits' => ['price' => ['min' => GatewayRules::PRICE_MIN, 'max' => GatewayRules::PRICE_MAX]],
            // آدرسی که باید توی پنل خود درگاه به‌عنوان «آدرس بازگشت / callback» ثبت بشه
            'callbackUrls' => [
                'zarinpal' => url('/api/payments/callback/zarinpal'),
                'idpay' => url('/api/payments/callback/idpay'),
            ],
        ];
    }
}
