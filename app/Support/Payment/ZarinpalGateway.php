<?php

namespace App\Support\Payment;

use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/** زرین‌پال نسخه‌ی v4. مبلغ‌ها به ریال فرستاده می‌شن (تومان × ۱۰) */
final class ZarinpalGateway implements PaymentGateway
{
    public function __construct(private readonly string $merchantId, private readonly bool $sandbox) {}

    private function host(): string
    {
        return $this->sandbox ? 'https://sandbox.zarinpal.com' : 'https://payment.zarinpal.com';
    }

    private function post(string $path, array $body): array
    {
        try {
            $res = Http::timeout(10)->acceptJson()->post($this->host().'/pg/v4/payment/'.$path, $body + ['merchant_id' => $this->merchantId]);
        } catch (Throwable $e) {
            throw new RuntimeException('Zarinpal unreachable: '.$e->getMessage(), 0, $e);
        }

        return (array) $res->json();
    }

    public function start(Payment $payment, string $callbackUrl, string $phone): array
    {
        $json = $this->post('request.json', [
            'amount' => $payment->amount * 10,
            'callback_url' => $callbackUrl,
            'description' => 'Web Piano premium #'.$payment->id,
            'metadata' => ['mobile' => $phone],
        ]);

        $authority = $json['data']['authority'] ?? null;
        if (($json['data']['code'] ?? null) !== 100 || ! is_string($authority) || $authority === '') {
            throw new RuntimeException('Zarinpal rejected the request: '.json_encode($json['errors'] ?? $json, JSON_UNESCAPED_UNICODE));
        }

        return ['authority' => $authority, 'url' => $this->host().'/pg/StartPay/'.$authority];
    }

    public function authorityFrom(array $params): ?string
    {
        $authority = $params['Authority'] ?? null;

        return is_string($authority) && $authority !== '' ? $authority : null;
    }

    public function callbackOk(array $params): bool
    {
        return ($params['Status'] ?? null) === 'OK';
    }

    public function verify(Payment $payment): array
    {
        try {
            $json = $this->post('verify.json', ['amount' => $payment->amount * 10, 'authority' => (string) $payment->authority]);
        } catch (RuntimeException $e) {
            return ['ok' => false, 'refId' => null, 'error' => $e->getMessage()];
        }

        $code = $json['data']['code'] ?? null;
        if ($code === 100 || $code === 101) {
            $ref = $json['data']['ref_id'] ?? null;

            return ['ok' => true, 'refId' => $ref !== null ? (string) $ref : null, 'error' => null];
        }

        return ['ok' => false, 'refId' => null, 'error' => 'verify failed: '.json_encode($json['errors'] ?? $json, JSON_UNESCAPED_UNICODE)];
    }
}
