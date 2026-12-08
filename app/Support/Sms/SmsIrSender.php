<?php

namespace App\Support\Sms;

use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** ارسال با «ارسال سریع/الگو» (verify) سرویس sms.ir؛ قالب باید توی پنل sms.ir با یک پارامتر ساخته و تأیید شده باشه */
final class SmsIrSender implements SmsSender
{
    private const BASE = 'https://api.sms.ir/v1';

    public function __construct(
        private readonly string $apiKey,
        private readonly int $templateId,
        private readonly string $parameterName,
    ) {}

    public function sendCode(string $phone, string $code): void
    {
        try {
            $res = Http::timeout(8)->acceptJson()->withHeaders(['x-api-key' => $this->apiKey])->post(self::BASE.'/send/verify', [
                'mobile' => $phone,
                'templateId' => $this->templateId,
                'parameters' => [['name' => $this->parameterName, 'value' => $code]],
            ]);
        } catch (Throwable $e) {
            throw new RuntimeException('SMS provider unreachable: '.$e->getMessage(), 0, $e);
        }

        if (! $res->successful() || (int) $res->json('status') !== 1) {
            throw new RuntimeException('sms.ir rejected the request (HTTP '.$res->status().', status '.$res->json('status').': '.$res->json('message').')');
        }
    }

    /** اعتبار باقی‌مانده‌ی پنل؛ برای تست اتصال و درستی کلید API */
    public function credit(): float
    {
        try {
            $res = Http::timeout(8)->acceptJson()->withHeaders(['x-api-key' => $this->apiKey])->get(self::BASE.'/credit');
        } catch (Throwable $e) {
            throw new RuntimeException('SMS provider unreachable: '.$e->getMessage(), 0, $e);
        }

        if (! $res->successful() || (int) $res->json('status') !== 1) {
            throw new RuntimeException('sms.ir rejected the request (HTTP '.$res->status().', status '.$res->json('status').': '.$res->json('message').')');
        }

        return (float) $res->json('data');
    }
}
