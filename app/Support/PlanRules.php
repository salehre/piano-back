<?php

namespace App\Support;

use DateTimeImmutable;

/**
 * قوانین پلن (رایگان / پریمیوم) و دوره‌ی آزمایشی؛ هم‌قانون با repositories/plan.ts و utils/plans.ts فرانت.
 * محدودیت‌های پلن رایگان (تعداد درس، حالت‌های گوش، سازها، ریورب، ترنسپوز) هم از پنل ادمین عوض می‌شن؛ پلن پریمیوم همه‌چیز رو باز داره.
 * وابستگی به لاراول نداره، تا مستقیم تست‌پذیر باشه.
 *
 * شکل داخلی اشتراک: ['source' => 'trial'|'purchase', 'expiresAt' => DateTimeImmutable, 'trialUsed' => bool]
 * (null یعنی کاربر هیچ‌وقت اشتراکی نداشته).
 */
final class PlanRules
{
    /** همون TRIAL_DAYS فرانت (utils/plans.ts) */
    public const TRIAL_DAYS = 7;

    public const SOURCES = ['trial', 'purchase'];

    /** سقف تعداد ضبط‌های ذخیره‌شده؛ همون limits.recordings توی utils/plans.ts فرانت */
    public const RECORDINGS_FREE = 7;

    public const RECORDINGS_PREMIUM = 30;

    // محدوده‌ی مجاز تنظیمات قابل‌ویرایش از پنل ادمین.
    // RECORDINGS_MAX همون MAX_RECORDINGS توی composables/useRecordings.ts فرانته (بالاتر از اون سایت قبول نمی‌کنه)
    public const TRIAL_DAYS_MIN = 1;

    public const TRIAL_DAYS_MAX = 90;

    public const RECORDINGS_MIN = 1;

    public const RECORDINGS_MAX = 30;

    /** حالت‌های تمرین گوش و سازها؛ همون EAR_MODES (utils/earTraining.ts) و INSTRUMENTS (composables/usePiano.ts) فرانت. ساز یا حالت جدید که به فرانت اضافه شد، این‌جا هم اضافه بشه. */
    public const EAR_MODES = ['interval', 'chord', 'scale', 'note', 'progression'];

    public const INSTRUMENTS = ['grand', 'electric', 'organ', 'pad', 'musicbox'];

    /** سازی که سایت همیشه باهاش شروع می‌کنه؛ برای پلن رایگان همیشه باید باز باشه */
    public const DEFAULT_INSTRUMENT = 'grand';

    /** تعداد درس‌های بازِ پلن رایگان (از اولین درس)؛ سقفش همون CatalogLessonRules::LESSONS_MAX */
    public const FREE_LESSONS_MIN = 0;

    public const FREE_LESSONS_MAX = 200;

    /** @param  array{source: string, expiresAt: DateTimeImmutable, trialUsed: bool}|null  $state */
    public static function isPremium(?array $state, DateTimeImmutable $now): bool
    {
        return $state !== null && $state['expiresAt'] > $now;
    }

    /**
     * شکل PlanData فرانت. وضعیت منقضی‌شده همون رایگانه (expiresAt و source خالی)، ولی trialUsed می‌مونه.
     * زمان انقضا میلی‌ثانیه‌ست (مثل Date.now() جاوااسکریپت).
     *
     * @param  array{source: string, expiresAt: DateTimeImmutable, trialUsed: bool}|null  $state
     * @return array{v: int, plan: string, expiresAt: int|null, source: string|null, trialUsed: bool}
     */
    public static function present(?array $state, DateTimeImmutable $now): array
    {
        $premium = self::isPremium($state, $now);

        return [
            'v' => 1,
            'plan' => $premium ? 'premium' : 'free',
            'expiresAt' => $premium ? (int) $state['expiresAt']->format('Uv') : null,
            'source' => $premium ? $state['source'] : null,
            'trialUsed' => $state['trialUsed'] ?? false,
        ];
    }

    /**
     * @param  array{source: string, expiresAt: DateTimeImmutable, trialUsed: bool}|null  $state
     * @return 'ok'|'used'|'already-premium'
     */
    public static function trialDecision(?array $state, DateTimeImmutable $now): string
    {
        if (self::isPremium($state, $now)) {
            return 'already-premium';
        }

        return $state !== null && $state['trialUsed'] ? 'used' : 'ok';
    }

    /** $days از تنظیمات پنل میاد؛ بدون اون همون TRIAL_DAYS پیش‌فرضه */
    public static function trialExpiry(DateTimeImmutable $now, ?int $days = null): DateTimeImmutable
    {
        return $now->modify('+'.($days ?? self::TRIAL_DAYS).' days');
    }

    /** @param  array{trialDays: int, recordingsFree: int, recordingsPremium: int}|null  $settings  بدون اون، پیش‌فرض‌ها */
    public static function recordingLimit(bool $premium, ?array $settings = null): int
    {
        $settings ??= self::defaultSettings();

        return $premium ? $settings['recordingsPremium'] : $settings['recordingsFree'];
    }

    /** @return array{lessons: int, earModes: list<string>, instruments: list<string>, reverb: bool, transpose: bool} */
    public static function defaultFree(): array
    {
        return [
            'lessons' => 3,
            'earModes' => ['interval'],
            'instruments' => [self::DEFAULT_INSTRUMENT],
            'reverb' => false,
            'transpose' => false,
        ];
    }

    /** @return array{trialDays: int, recordingsFree: int, recordingsPremium: int, free: array} */
    public static function defaultSettings(): array
    {
        return [
            'trialDays' => self::TRIAL_DAYS,
            'recordingsFree' => self::RECORDINGS_FREE,
            'recordingsPremium' => self::RECORDINGS_PREMIUM,
            'free' => self::defaultFree(),
        ];
    }

    /**
     * مقدار ذخیره‌شده توی دیتابیس → تنظیمات معتبر. فیلدی که نباشه یا خارج از محدوده باشه، پیش‌فرضش جایگزین می‌شه
     * (تا یه رکورد خراب هیچ‌وقت سایت رو از کار نندازه).
     *
     * @return array{trialDays: int, recordingsFree: int, recordingsPremium: int, free: array}
     */
    public static function normalizeSettings(mixed $raw): array
    {
        $out = self::defaultSettings();
        if (! is_array($raw)) {
            return $out;
        }

        if (self::inRange($raw['trialDays'] ?? null, self::TRIAL_DAYS_MIN, self::TRIAL_DAYS_MAX)) {
            $out['trialDays'] = $raw['trialDays'];
        }
        foreach (['recordingsFree', 'recordingsPremium'] as $field) {
            if (self::inRange($raw[$field] ?? null, self::RECORDINGS_MIN, self::RECORDINGS_MAX)) {
                $out[$field] = $raw[$field];
            }
        }
        $out['free'] = self::normalizeFree($raw['free'] ?? null);

        return $out;
    }

    /** ویژگی‌های پلن رایگان از مقدار ذخیره‌شده؛ فیلد خراب یا غایب = پیش‌فرضش */
    public static function normalizeFree(mixed $raw): array
    {
        $out = self::defaultFree();
        if (! is_array($raw)) {
            return $out;
        }

        if (self::inRange($raw['lessons'] ?? null, self::FREE_LESSONS_MIN, self::FREE_LESSONS_MAX)) {
            $out['lessons'] = $raw['lessons'];
        }
        $modes = self::pick($raw['earModes'] ?? null, self::EAR_MODES);
        if ($modes !== null) {
            $out['earModes'] = $modes;
        }
        $instruments = self::pick($raw['instruments'] ?? null, self::INSTRUMENTS);
        if ($instruments !== null && in_array(self::DEFAULT_INSTRUMENT, $instruments, true)) {
            $out['instruments'] = $instruments;
        }
        foreach (['reverb', 'transpose'] as $flag) {
            if (is_bool($raw[$flag] ?? null)) {
                $out[$flag] = $raw[$flag];
            }
        }

        return $out;
    }

    /**
     * اعتبارسنجی ورودی ادمین. هر سه عدد صحیح و توی محدوده‌ی مجاز باشن و سقف پریمیوم کمتر از رایگان نباشه.
     * ویژگی‌های پلن رایگان توی کلید free میان؛ اگه نباشه همون مقدار فعلی ($current، یا پیش‌فرض) می‌مونه.
     *
     * @param  array|null  $current  تنظیمات فعلی (normalizeSettings)
     * @return array{0: array{trialDays: int, recordingsFree: int, recordingsPremium: int, free: array}|null, 1: array{key: string, params?: array<string, mixed>}|null}  [تنظیمات، خطا]
     */
    public static function validateSettings(array $input, ?array $current = null): array
    {
        $trialDays = $input['trialDays'] ?? null;
        $free = $input['recordingsFree'] ?? null;
        $premium = $input['recordingsPremium'] ?? null;

        $daysError = ['key' => 'admin.errors.settings.trialDays', 'params' => ['min' => self::TRIAL_DAYS_MIN, 'max' => self::TRIAL_DAYS_MAX]];
        $recordingsError = ['key' => 'admin.errors.settings.recordings', 'params' => ['min' => self::RECORDINGS_MIN, 'max' => self::RECORDINGS_MAX]];

        if (! self::inRange($trialDays, self::TRIAL_DAYS_MIN, self::TRIAL_DAYS_MAX)) {
            return [null, $daysError];
        }
        if (! self::inRange($free, self::RECORDINGS_MIN, self::RECORDINGS_MAX) || ! self::inRange($premium, self::RECORDINGS_MIN, self::RECORDINGS_MAX)) {
            return [null, $recordingsError];
        }
        if ($premium < $free) {
            return [null, ['key' => 'admin.errors.settings.recordingsOrder']];
        }

        if (array_key_exists('free', $input) && $input['free'] !== null) {
            [$freeFeatures, $freeError] = self::validateFree($input['free']);
            if ($freeError !== null) {
                return [null, $freeError];
            }
        } else {
            $freeFeatures = $current['free'] ?? self::defaultFree();
        }

        return [['trialDays' => $trialDays, 'recordingsFree' => $free, 'recordingsPremium' => $premium, 'free' => $freeFeatures], null];
    }

    /**
     * ویژگی‌های پلن رایگان: {lessons, earModes: [...], instruments: [...], reverb, transpose}.
     * حالت‌ها و سازها باید از فهرست شناخته‌شده باشن؛ سازِ پیش‌فرض (grand) همیشه باز می‌مونه.
     *
     * @return array{0: array|null, 1: array{key: string, params?: array<string, mixed>}|null}
     */
    public static function validateFree(mixed $input): array
    {
        if (! is_array($input)) {
            return [null, ['key' => 'admin.errors.settings.freeInvalid']];
        }

        if (! self::inRange($input['lessons'] ?? null, self::FREE_LESSONS_MIN, self::FREE_LESSONS_MAX)) {
            return [null, ['key' => 'admin.errors.settings.freeLessons', 'params' => ['min' => self::FREE_LESSONS_MIN, 'max' => self::FREE_LESSONS_MAX]]];
        }
        $modes = self::pick($input['earModes'] ?? null, self::EAR_MODES);
        if ($modes === null) {
            return [null, ['key' => 'admin.errors.settings.freeEarModes']];
        }
        $instruments = self::pick($input['instruments'] ?? null, self::INSTRUMENTS);
        if ($instruments === null || ! in_array(self::DEFAULT_INSTRUMENT, $instruments, true)) {
            return [null, ['key' => 'admin.errors.settings.freeInstruments']];
        }
        if (! is_bool($input['reverb'] ?? null) || ! is_bool($input['transpose'] ?? null)) {
            return [null, ['key' => 'admin.errors.settings.freeInvalid']];
        }

        return [[
            'lessons' => $input['lessons'],
            'earModes' => $modes,
            'instruments' => $instruments,
            'reverb' => $input['reverb'],
            'transpose' => $input['transpose'],
        ], null];
    }

    /**
     * فهرستی از مقدارهای مجاز (بدون تکرار) → همون‌ها به ترتیب فهرست مجاز؛ null اگه شکلش یا یکی از مقدارهاش نامعتبره.
     *
     * @param  list<string>  $allowed
     * @return list<string>|null
     */
    private static function pick(mixed $value, array $allowed): ?array
    {
        if (! is_array($value) || ! array_is_list($value) || count($value) > count($allowed)) {
            return null;
        }
        foreach ($value as $item) {
            if (! is_string($item) || ! in_array($item, $allowed, true)) {
                return null;
            }
        }
        if (count(array_unique($value)) !== count($value)) {
            return null;
        }

        return array_values(array_intersect($allowed, $value));
    }

    private static function inRange(mixed $value, int $min, int $max): bool
    {
        return is_int($value) && $value >= $min && $value <= $max;
    }
}
