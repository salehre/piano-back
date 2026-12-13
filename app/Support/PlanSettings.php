<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * تنظیمات پلن که ادمین از پنل عوض می‌کنه: روزهای دوره‌ی آزمایشی، سقف ضبط‌ها (رایگان / پریمیوم) و ویژگی‌های بازِ پلن رایگان.
 * قوانین و محدوده‌ها توی PlanRules هستن؛ این کلاس فقط خوندن/نوشتن (دیتابیس + کش) رو انجام می‌ده.
 */
final class PlanSettings
{
    private const NAME = 'plan';

    private const CACHE_KEY = 'settings:plan';

    /** @return array{trialDays: int, recordingsFree: int, recordingsPremium: int, free: array} */
    public static function get(): array
    {
        // نتیجه‌ی نرمال‌شده کش می‌شه (حتی وقتی ردیفی نیست و پیش‌فرض‌ها برمی‌گردن)، پس بدون ردیف هم هر بار به دیتابیس نمی‌خوریم
        // نرمال‌سازی دوباره بعد از کش: کشِ ساخته‌شده با نسخه‌ی قدیمی کد (بدون free) هم بدون خطا به پیش‌فرضِ فیلدهای تازه می‌رسه
        return PlanRules::normalizeSettings(
            Cache::rememberForever(self::CACHE_KEY, fn () => PlanRules::normalizeSettings(Setting::find(self::NAME)?->value)),
        );
    }

    /** @param  array{trialDays: int, recordingsFree: int, recordingsPremium: int, free: array}  $settings  باید قبلاً با PlanRules::validateSettings تأیید شده باشه */
    public static function save(array $settings): void
    {
        Setting::updateOrCreate(['name' => self::NAME], ['value' => $settings]);
        Cache::forget(self::CACHE_KEY);
    }
}
