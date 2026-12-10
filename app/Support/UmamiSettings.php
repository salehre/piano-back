<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/** خوندن/نوشتن تنظیمات Umami (ردیف umami توی جدول settings). رمز و کلید API رمزنگاری‌شده ذخیره می‌شن. */
final class UmamiSettings
{
    private const SECRETS = ['password', 'apiKey'];

    public static function get(): array
    {
        $data = Cache::rememberForever('settings:umami', fn () => Setting::find('umami')?->value ?? []);
        foreach (self::SECRETS as $field) {
            if (isset($data[$field]) && is_string($data[$field]) && $data[$field] !== '') {
                try {
                    $data[$field] = Crypt::decryptString($data[$field]);
                } catch (Throwable) {
                    $data[$field] = '';
                }
            }
        }

        return UmamiRules::normalize($data);
    }

    public static function save(array $settings): void
    {
        foreach (self::SECRETS as $field) {
            if (($settings[$field] ?? '') !== '') {
                $settings[$field] = Crypt::encryptString($settings[$field]);
            }
        }

        Setting::updateOrCreate(['name' => 'umami'], ['value' => $settings]);
        Cache::forget('settings:umami');
    }
}
