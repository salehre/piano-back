<?php

namespace App\Support\Payment;

use App\Support\GatewayRules;

final class PaymentGateways
{
    /** درگاه ارائه‌دهنده‌ی داده‌شده با کلیدهای ذخیره‌شده؛ null اگه ارائه‌دهنده ناشناس یا کلیدش خالی باشه */
    public static function make(string $provider, array $settings): ?PaymentGateway
    {
        return match (true) {
            $provider === 'zarinpal' && $settings['zarinpalMerchantId'] !== '' => new ZarinpalGateway($settings['zarinpalMerchantId'], $settings['sandbox']),
            $provider === 'idpay' && $settings['idpayApiKey'] !== '' => new IdpayGateway($settings['idpayApiKey'], $settings['sandbox']),
            default => null,
        };
    }

    public static function isProvider(string $provider): bool
    {
        return in_array($provider, GatewayRules::PAYMENT_PROVIDERS, true);
    }
}
