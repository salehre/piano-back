<?php

namespace App\Support\Payment;

use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** آی‌دی‌پی نسخه‌ی v1.1. مبلغ‌ها به ریال فرستاده می‌شن (تومان × ۱۰) */
final class IdpayGateway implements PaymentGateway
{
    private const BASE = 'https://api.idpay.ir/v1.1/payment';

    public function __construct(private readonly string $apiKey, private readonly bool $sandbox) {}

    private function post(string $path, array $body): \Illuminate\Http\Client\Response
    {
        try {
            return Http::timeout(10)->acceptJson()->withHeaders([
                'X-API-KEY' => $this->apiKey,
                'X-SANDBOX' => $this->sandbox ? '1' : '0',
            ])->post(self::BASE.$path, $body);
        } catch (Throwable $e) {
            throw new RuntimeException('IDPay unreachable: '.$e->getMessage(), 0, $e);
        }
    }

    public function start(Payment $payment, string $callbackUrl, string $phone): array
    {
        $res = $this->post('', [
            'order_id' => (string) $payment->id,
            'amount' => $payment->amount * 10,
            'phone' => $phone,
            'desc' => 'Web Piano premium #'.$payment->id,
            'callback' => $callbackUrl,
        ]);

        $id = $res->json('id');
        $link = $res->json('link');
        if (! $res->successful() || ! is_string($id) || ! is_string($link)) {
            throw new RuntimeException('IDPay rejected the request (HTTP '.$res->status().'): '.json_encode($res->json('error_message') ?? $res->json(), JSON_UNESCAPED_UNICODE));
        }

        return ['authority' => $id, 'url' => $link];
    }

    public function authorityFrom(array $params): ?string
    {
        $id = $params['id'] ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }

    /** status = 10 یعنی «در انتظار تأیید پذیرنده» (کاربر پرداخت کرده) */
    public function callbackOk(array $params): bool
    {
        return (int) ($params['status'] ?? 0) === 10;
    }

    public function verify(Payment $payment): array
    {
        try {
            $res = $this->post('/verify', ['id' => (string) $payment->authority, 'order_id' => (string) $payment->id]);
        } catch (RuntimeException $e) {
            return ['ok' => false, 'refId' => null, 'error' => $e->getMessage()];
        }

        $status = (int) $res->json('status');
        if ($res->successful() && ($status === 100 || $status === 101)) {
            $track = $res->json('track_id');

            return ['ok' => true, 'refId' => $track !== null ? (string) $track : null, 'error' => null];
        }

        return ['ok' => false, 'refId' => null, 'error' => 'verify failed (HTTP '.$res->status().', status '.$status.')'];
    }
}
