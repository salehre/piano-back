<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * خوندن/نوشتن تنظیمات درگاه‌ها (جدول settings، ردیف‌های payment و sms). قوانین توی GatewayRules هستن.
 * رمزها (merchantId، apiKey) رمزنگاری‌شده ذخیره می‌شن و کش هم همون نسخه‌ی رمزنگاری‌شده رو نگه می‌داره.
 */
final class GatewaySettings
{
    private const SECRETS = [
        'payment' => ['zarinpalMerchantId', 'idpayApiKey'],
        'sms' => ['apiKey'],
    ];

    public static function payment(): array
    {
        return GatewayRules::normalizePayment(self::read('payment'));
    }

    public static function savePayment(array $settings): void
    {
        self::write('payment', $settings);
    }

    public static function sms(): array
    {
        return GatewayRules::normalizeSms(self::read('sms'));
    }

    public static function saveSms(array $settings): void
    {
        self::write('sms', $settings);
    }

    /** آیا تنظیمات پیامک تا حالا از پنل ذخیره شده؟ (نه: ارسال طبق SMS_DRIVER فایل .env ادامه پیدا می‌کنه) */
    public static function smsSavedFromPanel(): bool
    {
        return self::raw('sms') !== [];
    }

    private static function raw(string $name): array
    {
        return Cache::rememberForever("settings:$name", fn () => Setting::find($name)?->value ?? []);
    }

    /** مقدار با رمزهای رمزگشایی‌شده؛ رمزی که خراب باشه خالی حساب می‌شه */
    private static function read(string $name): array
    {
        $data = self::raw($name);
        foreach (self::SECRETS[$name] as $field) {
            if (isset($data[$field]) && is_string($data[$field]) && $data[$field] !== '') {
                try {
                    $data[$field] = Crypt::decryptString($data[$field]);
                } catch (Throwable) {
                    $data[$field] = '';
                }
            }
        }

        return $data;
    }

    private static function write(string $name, array $settings): void
    {
        foreach (self::SECRETS[$name] as $field) {
            if (($settings[$field] ?? '') !== '') {
                $settings[$field] = Crypt::encryptString($settings[$field]);
            }
        }

        Setting::updateOrCreate(['name' => $name], ['value' => $settings]);
        Cache::forget("settings:$name");
    }
}
