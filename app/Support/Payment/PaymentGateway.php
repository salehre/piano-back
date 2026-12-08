<?php

namespace App\Support\Payment;

use App\Models\Payment;

interface PaymentGateway
{
    /**
     * ساخت تراکنش نزد بانک.
     *
     * @return array{authority: string, url: string} شناسه‌ی تراکنش و آدرسی که کاربر باید بهش بره
     *
     * @throws \RuntimeException اگه بانک نپذیرفت یا در دسترس نبود
     */
    public function start(Payment $payment, string $callbackUrl, string $phone): array;

    /** شناسه‌ی تراکنش از پارامترهای برگشت از بانک (query/body) */
    public function authorityFrom(array $params): ?string;

    /** آیا بانک می‌گه کاربر پرداخت رو انجام داده؟ (هنوز تأیید نهایی نشده) */
    public function callbackOk(array $params): bool;

    /**
     * تأیید نهایی؛ فقط بعد از این پرداخت معتبره.
     *
     * @return array{ok: bool, refId: ?string, error: ?string}
     */
    public function verify(Payment $payment): array;
}
