<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/** خوندن/نوشتن متن ایمیل‌ها و صفحه‌های باشگاه (ردیف messages توی جدول settings؛ فقط تغییرها نسبت به پیش‌فرض ذخیره می‌شه) */
final class MessageTemplates
{
    public const NAME = 'messages';

    private const CACHE_KEY = 'settings:messages';

    /** @return array<string, array<string, string>> متن‌های مؤثر (پیش‌فرض + تغییرهای ادمین) */
    public static function get(): array
    {
        return MessageTemplateRules::normalize(Cache::rememberForever(self::CACHE_KEY, fn () => Setting::find(self::NAME)?->value ?? []));
    }

    /** @param  array<string, array<string, string>>  $overrides  خروجی MessageTemplateRules::validate */
    public static function save(array $overrides): void
    {
        Setting::updateOrCreate(['name' => self::NAME], ['value' => $overrides]);
        Cache::forget(self::CACHE_KEY);
    }
}
