<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\GatewayRules;
use App\Support\GatewaySettings;
use App\Support\Sms\SmsIrSender;
use App\Support\Sms\SmsSender;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

/** تنظیمات درگاه پیامکی (فقط ادمین): sms.ir یا حالت تست (فقط لاگ) */
class SmsGatewayController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json($this->payload(GatewaySettings::sms()));
    }

    /** body: {provider: smsir|log, apiKey?, templateId, parameterName}. کلید خالی/نبودنش یعنی همون قبلی بمونه. */
    public function update(Request $request): JsonResponse
    {
        [$settings, $error] = GatewayRules::validateSms($request->json()->all(), GatewaySettings::sms());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        GatewaySettings::saveSms($settings);

        return response()->json($this->payload($settings));
    }

    /** اعتبار باقی‌مانده‌ی پنل sms.ir با تنظیمات ذخیره‌شده؛ تست درستی کلید */
    public function credit(): JsonResponse
    {
        $s = GatewaySettings::sms();
        if ($s['provider'] !== 'smsir' || $s['apiKey'] === '') {
            return ApiError::response(AuthRules::ref('admin.errors.gateways.smsNotConfigured'), 422);
        }

        try {
            $credit = (new SmsIrSender($s['apiKey'], $s['templateId'], $s['parameterName']))->credit();
        } catch (Throwable $e) {
            report($e);

            return ApiError::response(AuthRules::ref('admin.errors.gateways.smsCreditFailed'), 502);
        }

        return response()->json(['credit' => $credit]);
    }

    /** ارسال یک کد آزمایشی به شماره‌ی داده‌شده با همون فرستنده‌ای که سایت استفاده می‌کنه. body: {"phone": "09..."} */
    public function test(Request $request, SmsSender $sms): JsonResponse
    {
        $phone = AuthRules::normalizePhone(AuthRules::asString($request->json('phone')));
        if (AuthRules::validatePhone($phone) !== null) {
            return ApiError::response(AuthRules::ref('admin.errors.gateways.smsPhone'), 422);
        }

        try {
            $sms->sendCode($phone, (string) random_int(100000, 999999));
        } catch (Throwable $e) {
            report($e);

            return ApiError::response(AuthRules::ref('admin.errors.gateways.smsFailed'), 502);
        }

        return response()->json(['sentTo' => $phone]);
    }

    private function payload(array $s): array
    {
        return [
            'settings' => [
                'provider' => $s['provider'],
                'templateId' => $s['templateId'],
                'parameterName' => $s['parameterName'],
                'apiKey' => ['configured' => $s['apiKey'] !== '', 'hint' => GatewayRules::hint($s['apiKey'])],
            ],
            // false: هنوز از پنل ذخیره نشده و ارسال طبق SMS_DRIVER فایل .env انجام می‌شه
            'savedFromPanel' => GatewaySettings::smsSavedFromPanel(),
            'envDriver' => (string) config('services.sms.driver'),
            'defaults' => ['parameterName' => GatewayRules::DEFAULT_SMS_PARAMETER],
        ];
    }
}
