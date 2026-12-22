<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\ClubConfirmMail;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\ClubLinks;
use App\Support\MessageTemplateRules;
use App\Support\MessageTemplates;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** متن ایمیل‌ها و صفحه‌های باشگاه (فقط ادمین): ایمیل تأیید عضویت، پایین ایمیل کمپین و پیام‌های صفحه‌ی نتیجه */
class MessageTemplateController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json($this->payload());
    }

    /**
     * body: {"clubConfirm": {"subject": "...", ...}, "clubCampaign": {...}, "clubResult": {...}}
     * فیلدِ خالی یا برابر پیش‌فرض یعنی همون متن پیش‌فرض سایت.
     */
    public function update(Request $request): JsonResponse
    {
        [$overrides, $error] = MessageTemplateRules::validate($request->json()->all());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        MessageTemplates::save($overrides);

        return response()->json($this->payload());
    }

    /** ارسال آزمایشی ایمیل تأیید (با متن‌های فعلی) فقط به ایمیل خود ادمین؛ لینک‌های داخلش واقعی نیستن */
    public function test(Request $request): JsonResponse
    {
        $email = trim((string) $request->user()->email);
        if ($email === '') {
            return ApiError::response(AuthRules::ref('admin.errors.campaign.noAdminEmail'), 422);
        }

        $base = (string) config('app.url');
        $secret = (string) config('app.key');

        try {
            Mail::to($email)->send(new ClubConfirmMail(
                ClubLinks::url($base, ClubLinks::CONFIRM, 0, $email, $secret),
                ClubLinks::url($base, ClubLinks::UNSUBSCRIBE, 0, $email, $secret),
            ));
        } catch (Throwable $e) {
            report($e);

            return ApiError::response(AuthRules::ref('admin.errors.campaign.sendFailed'), 502);
        }

        return response()->json(['sentTo' => $email]);
    }

    private function payload(): array
    {
        return [
            'values' => MessageTemplates::get(),
            'defaults' => MessageTemplateRules::defaults(),
            'limits' => ['subject' => MessageTemplateRules::SUBJECT_MAX, 'text' => MessageTemplateRules::TEXT_MAX],
        ];
    }
}
