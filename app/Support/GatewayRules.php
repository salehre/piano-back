<?php

namespace App\Support;

/**
 * قوانین تنظیمات درگاه‌ها (بانکی و پیامکی)؛ وابستگی به لاراول نداره.
 * کلیدها و رمزها این‌جا به‌صورت متن ساده‌ان؛ رمزنگاری موقع ذخیره توی GatewaySettings انجام می‌شه.
 */
final class GatewayRules
{
    public const PAYMENT_PROVIDERS = ['zarinpal', 'idpay'];

    public const SMS_PROVIDERS = ['smsir', 'log'];

    /** مدت اشتراک هر دوره (روز) */
    public const PERIOD_DAYS = ['monthly' => 30, 'yearly' => 365];

    public const PRICE_MIN = 1000;

    public const PRICE_MAX = 100_000_000;

    // قیمت پیش‌فرض (تومان)؛ همون محاسبه‌ی utils/plans.ts سایت: ماهانه ۱۹۹٬۰۰۰ و سالانه ۱۲ ماه با ۱۵٪ تخفیف
    public const DEFAULT_PRICE_MONTHLY = 199_000;

    public const DEFAULT_PRICE_YEARLY = 2_028_000;

    public const DEFAULT_SMS_PARAMETER = 'CODE';

    /** @return array{enabled: bool, provider: string, sandbox: bool, priceMonthly: int, priceYearly: int, zarinpalMerchantId: string, idpayApiKey: string} */
    public static function defaultPayment(): array
    {
        return [
            'enabled' => false,
            'provider' => 'zarinpal',
            'sandbox' => false,
            'priceMonthly' => self::DEFAULT_PRICE_MONTHLY,
            'priceYearly' => self::DEFAULT_PRICE_YEARLY,
            'zarinpalMerchantId' => '',
            'idpayApiKey' => '',
        ];
    }

    /** مقدار ذخیره‌شده → تنظیمات معتبر؛ فیلد خراب یا غایب = پیش‌فرضش */
    public static function normalizePayment(mixed $raw): array
    {
        $out = self::defaultPayment();
        if (! is_array($raw)) {
            return $out;
        }

        if (is_bool($raw['enabled'] ?? null)) {
            $out['enabled'] = $raw['enabled'];
        }
        if (in_array($raw['provider'] ?? null, self::PAYMENT_PROVIDERS, true)) {
            $out['provider'] = $raw['provider'];
        }
        if (is_bool($raw['sandbox'] ?? null)) {
            $out['sandbox'] = $raw['sandbox'];
        }
        foreach (['priceMonthly', 'priceYearly'] as $field) {
            if (self::validPrice($raw[$field] ?? null)) {
                $out[$field] = $raw[$field];
            }
        }
        foreach (['zarinpalMerchantId', 'idpayApiKey'] as $field) {
            if (is_string($raw[$field] ?? null)) {
                $out[$field] = $raw[$field];
            }
        }

        return $out;
    }

    /**
     * اعتبارسنجی ورودی ادمین. رمزها (merchantId و apiKey) اگه خالی یا null باشن مقدار فعلی می‌مونه.
     *
     * @param  array  $current  تنظیمات فعلی (normalizePayment)
     * @return array{0: array|null, 1: array|null} [تنظیمات برای ذخیره، خطا]
     */
    public static function validatePayment(array $input, array $current): array
    {
        $enabled = $input['enabled'] ?? null;
        $sandbox = $input['sandbox'] ?? null;
        $provider = $input['provider'] ?? null;
        if (! is_bool($enabled) || ! is_bool($sandbox) || ! in_array($provider, self::PAYMENT_PROVIDERS, true)) {
            return [null, ['key' => 'admin.errors.gateways.invalid']];
        }

        $monthly = $input['priceMonthly'] ?? null;
        $yearly = $input['priceYearly'] ?? null;
        if (! self::validPrice($monthly) || ! self::validPrice($yearly) || $yearly < $monthly) {
            return [null, ['key' => 'admin.errors.gateways.prices', 'params' => ['min' => self::PRICE_MIN, 'max' => self::PRICE_MAX]]];
        }

        $merchant = self::secretOrKeep($input['zarinpalMerchantId'] ?? null, $current['zarinpalMerchantId']);
        if ($merchant !== '' && ! preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $merchant)) {
            return [null, ['key' => 'admin.errors.gateways.merchant']];
        }
        $apiKey = self::secretOrKeep($input['idpayApiKey'] ?? null, $current['idpayApiKey']);
        if ($apiKey !== '' && ! preg_match('/^[A-Za-z0-9_-]{8,100}$/', $apiKey)) {
            return [null, ['key' => 'admin.errors.gateways.idpayKey']];
        }

        if ($enabled && ($provider === 'zarinpal' ? $merchant : $apiKey) === '') {
            return [null, ['key' => 'admin.errors.gateways.needsCredentials']];
        }

        return [[
            'enabled' => $enabled,
            'provider' => $provider,
            'sandbox' => $sandbox,
            'priceMonthly' => $monthly,
            'priceYearly' => $yearly,
            'zarinpalMerchantId' => $merchant,
            'idpayApiKey' => $apiKey,
        ], null];
    }

    /** آیا پرداخت واقعاً قابل‌استفاده‌ست؟ (فعال و رمز ارائه‌دهنده‌ی انتخابی پر باشه) */
    public static function paymentUsable(array $payment): bool
    {
        if (! $payment['enabled']) {
            return false;
        }

        return ($payment['provider'] === 'zarinpal' ? $payment['zarinpalMerchantId'] : $payment['idpayApiKey']) !== '';
    }

    /** @return array{provider: string, apiKey: string, templateId: int, parameterName: string} */
    public static function defaultSms(): array
    {
        return ['provider' => 'smsir', 'apiKey' => '', 'templateId' => 0, 'parameterName' => self::DEFAULT_SMS_PARAMETER];
    }

    public static function normalizeSms(mixed $raw): array
    {
        $out = self::defaultSms();
        if (! is_array($raw)) {
            return $out;
        }

        if (in_array($raw['provider'] ?? null, self::SMS_PROVIDERS, true)) {
            $out['provider'] = $raw['provider'];
        }
        if (is_string($raw['apiKey'] ?? null)) {
            $out['apiKey'] = $raw['apiKey'];
        }
        if (is_int($raw['templateId'] ?? null) && $raw['templateId'] >= 0) {
            $out['templateId'] = $raw['templateId'];
        }
        if (is_string($raw['parameterName'] ?? null) && self::validParameter($raw['parameterName'])) {
            $out['parameterName'] = $raw['parameterName'];
        }

        return $out;
    }

    /**
     * @param  array  $current  تنظیمات فعلی (normalizeSms)
     * @return array{0: array|null, 1: array|null} [تنظیمات برای ذخیره، خطا]
     */
    public static function validateSms(array $input, array $current): array
    {
        $provider = $input['provider'] ?? null;
        if (! in_array($provider, self::SMS_PROVIDERS, true)) {
            return [null, ['key' => 'admin.errors.gateways.invalid']];
        }

        $apiKey = self::secretOrKeep($input['apiKey'] ?? null, $current['apiKey']);
        if ($apiKey !== '' && ! preg_match('~^[A-Za-z0-9_=+/-]{8,300}$~', $apiKey)) {
            return [null, ['key' => 'admin.errors.gateways.smsKey']];
        }

        $templateId = $input['templateId'] ?? null;
        if ($templateId === null) {
            $templateId = $current['templateId'];
        }
        if (! is_int($templateId) || $templateId < 0 || $templateId > 2_000_000_000) {
            return [null, ['key' => 'admin.errors.gateways.smsTemplate']];
        }

        $parameter = is_string($input['parameterName'] ?? null) ? trim($input['parameterName']) : '';
        if (! self::validParameter($parameter)) {
            return [null, ['key' => 'admin.errors.gateways.smsParameter']];
        }

        if ($provider === 'smsir' && ($apiKey === '' || $templateId < 1)) {
            return [null, ['key' => 'admin.errors.gateways.smsNeedsConfig']];
        }

        return [['provider' => $provider, 'apiKey' => $apiKey, 'templateId' => $templateId, 'parameterName' => $parameter], null];
    }

    /** نمایش بخشی از رمز برای پنل (هیچ‌وقت خود رمز برنمی‌گرده): «••••ab12» */
    public static function hint(string $secret): string
    {
        if ($secret === '') {
            return '';
        }

        return '••••'.substr($secret, -4);
    }

    private static function validPrice(mixed $value): bool
    {
        return is_int($value) && $value >= self::PRICE_MIN && $value <= self::PRICE_MAX;
    }

    private static function validParameter(string $value): bool
    {
        return (bool) preg_match('/^[A-Za-z][A-Za-z0-9_]{0,29}$/', $value);
    }

    /** رمز جدید (غیرخالی) جایگزین می‌شه؛ خالی/null یعنی همون قبلی بمونه */
    private static function secretOrKeep(mixed $input, string $current): string
    {
        $value = is_string($input) ? trim($input) : '';

        return $value !== '' ? $value : $current;
    }
}
