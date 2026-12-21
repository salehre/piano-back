<?php

namespace App\Support;

/**
 * اعدادِ قابل‌تنظیمِ تمرین و بازی‌وارسازی که ادمین از پنل عوض می‌کنه: پنجره‌ی زمانی و امتیاز هر ضربه، ستاره‌ها،
 * اندازه‌ی دور تمرین گوش، زمان تمرین و پاداش XP. سایت این اعداد رو از API می‌گیره و به‌جای مقدارهای ثابت کد استفاده می‌کنه.
 * XP و امتیاز سمت مرورگر حساب می‌شن؛ بک‌اند فقط بازه‌ی کلی رو چک می‌کنه (PracticeRules)، پس این اعداد از نظر امنیتی حساس نیستن.
 * وابستگی به لاراول و دیتابیس نداره، تا مستقیم تست‌پذیر باشه.
 *
 * شکل: تو در تو، مثل hitWindows.perfect؛ مسیرهای نقطه‌ای توی SPEC تعریف شدن: [نوع (int|float)، حداقل، حداکثر، تعداد رقم اعشار].
 */
final class GameplayRules
{
    /**
     * مقدار پیش‌فرض = همون عددهای قبلیِ ثابت توی کد فرانت (utils/practice.ts، dailyPractice.ts، earTraining.ts).
     * حدها طوری‌ان که حتی در بدترین حالت XP یک روز زیر سقف PracticeRules::MAX_DAY_XP بمونه.
     *
     * @var array<string, array{0: string, 1: int|float, 2: int|float, 3: int|float}>
     */
    public const SPEC = [
        'hitWindows.perfect' => ['int', 20, 300, 90],
        'hitWindows.good' => ['int', 40, 500, 180],
        'hitWindows.ok' => ['int', 100, 1000, 320],
        'hitPoints.perfect' => ['int', 1, 1000, 100],
        'hitPoints.good' => ['int', 0, 1000, 80],
        'hitPoints.early' => ['int', 0, 1000, 50],
        'hitPoints.late' => ['int', 0, 1000, 50],
        'wrongPenalty' => ['int', 0, 100, 10],
        'waitArmMs' => ['int', 0, 1000, 250],
        'stars.three' => ['float', 0.5, 1.0, 0.9],
        'stars.two' => ['float', 0.3, 0.99, 0.7],
        'stars.one' => ['float', 0.05, 0.98, 0.5],
        'earRoundSize' => ['int', 3, 30, 10],
        'practice.activeDaySeconds' => ['int', 10, 3600, 60],
        'practice.idleGapMs' => ['int', 2000, 60000, 8000],
        'practice.firstNoteMs' => ['int', 200, 10000, 1500],
        'practice.lessonCreditMin' => ['int', 0, 30, 2],
        'practice.earRoundCreditSec' => ['int', 0, 600, 90],
        'xp.perMinute' => ['float', 0, 10, 5.0], // پیش‌فرض فیلد اعشاری همیشه float؛ وگرنه defaults() و validate() دو نوع متفاوت برمی‌گردونن
        'xp.lesson' => ['int', 0, 200, 30],
        'xp.starsBase' => ['int', 0, 100, 10],
        'xp.starsEach' => ['int', 0, 100, 10],
        'xp.earBase' => ['int', 0, 100, 10],
        'xp.earPerCorrect' => ['int', 0, 50, 2],
        'xp.levelBase' => ['int', 10, 500, 50],
    ];

    /** گروه‌هایی که ترتیب مقدارهاشون مهمه: کلید خطا → [مسیرها از کوچک به بزرگ] (حداقل <) */
    private const ORDERS = [
        'windowsOrder' => ['hitWindows.perfect', 'hitWindows.good', 'hitWindows.ok'],
        'starsOrder' => ['stars.one', 'stars.two', 'stars.three'],
    ];

    /** امتیاز ضربه‌ی بهتر کمتر از ضربه‌ی بدتر نباشه: [بزرگ‌تر، کوچک‌تر] (حداقل ≥) */
    private const POINT_ORDERS = [['hitPoints.perfect', 'hitPoints.good'], ['hitPoints.good', 'hitPoints.early'], ['hitPoints.good', 'hitPoints.late']];

    /** @return array<string, mixed> مقدارهای پیش‌فرض به شکل تو در تو */
    public static function defaults(): array
    {
        $out = [];
        foreach (self::SPEC as $path => $spec) {
            self::set($out, $path, $spec[3]);
        }

        return $out;
    }

    /** مقدار ذخیره‌شده → تنظیمات معتبر: فیلد خراب = پیش‌فرضش؛ گروهی که ترتیبش به‌هم خورده کامل برمی‌گرده به پیش‌فرض */
    public static function normalize(mixed $raw): array
    {
        $raw = is_array($raw) ? $raw : [];
        $out = self::defaults();
        foreach (self::SPEC as $path => $spec) {
            $value = self::clean(self::get($raw, $path), $spec);
            if ($value !== null) {
                self::set($out, $path, $value);
            }
        }

        $defaults = self::defaults();
        foreach (self::brokenGroups($out) as $paths) {
            foreach ($paths as $path) {
                self::set($out, $path, self::get($defaults, $path));
            }
        }

        return $out;
    }

    /**
     * body: همون شکل تو در تو (hitWindows: {perfect, good, ok}، ...). فیلد نیامده = پیش‌فرض.
     * هر عدد باید توی بازه‌ی SPEC باشه و ترتیب‌ها (پنجره‌ها، ستاره‌ها، امتیازها) درست.
     *
     * @return array{0: array|null, 1: array|null} [تنظیمات برای ذخیره، خطا]
     */
    public static function validate(array $input): array
    {
        $out = self::defaults();
        foreach (self::SPEC as $path => $spec) {
            $raw = self::get($input, $path);
            if ($raw === null) {
                continue; // لاراول '' رو null می‌کنه؛ نیامده = پیش‌فرض
            }
            $value = self::clean($raw, $spec);
            if ($value === null) {
                return [null, AuthRules::ref('admin.errors.gameplay.range', ['field' => $path, 'min' => $spec[1], 'max' => $spec[2]])];
            }
            self::set($out, $path, $value);
        }

        $broken = array_key_first(self::brokenGroups($out));
        if ($broken !== null) {
            return [null, AuthRules::ref('admin.errors.gameplay.'.$broken)];
        }

        return [$out, null];
    }

    /**
     * گروه‌هایی که ترتیبشون درست نیست: کلید خطا → مسیرها.
     *
     * @return array<string, list<string>>
     */
    private static function brokenGroups(array $s): array
    {
        $broken = [];
        foreach (self::ORDERS as $key => $paths) {
            for ($i = 1; $i < count($paths); $i++) {
                if (! (self::get($s, $paths[$i - 1]) < self::get($s, $paths[$i]))) {
                    $broken[$key] = $paths;
                    break;
                }
            }
        }
        $points = [];
        foreach (self::POINT_ORDERS as [$high, $low]) {
            if (self::get($s, $high) < self::get($s, $low)) {
                $points = ['hitPoints.perfect', 'hitPoints.good', 'hitPoints.early', 'hitPoints.late'];
            }
        }
        if ($points !== []) {
            $broken['pointsOrder'] = $points;
        }

        return $broken;
    }

    /** مقدار خام → مقدار تمیز با نوع و بازه‌ی SPEC، یا null اگه نامعتبره (غیرعدد، بیرون از بازه، اعشار برای فیلد صحیح) */
    private static function clean(mixed $value, array $spec): int|float|null
    {
        [$type, $min, $max] = $spec;
        if ($type === 'int') {
            if (! is_int($value)) {
                return null;
            }
        } elseif (! is_int($value) && ! is_float($value)) {
            return null;
        }
        if (! is_finite((float) $value) || $value < $min || $value > $max) {
            return null;
        }

        return $type === 'int' ? $value : round((float) $value, 2);
    }

    private static function get(array $data, string $path): mixed
    {
        $node = $data;
        foreach (explode('.', $path) as $key) {
            if (! is_array($node) || ! array_key_exists($key, $node)) {
                return null;
            }
            $node = $node[$key];
        }

        return $node;
    }

    private static function set(array &$data, string $path, mixed $value): void
    {
        $node = &$data;
        foreach (explode('.', $path) as $key) {
            if (! isset($node[$key]) || ! is_array($node[$key])) {
                $node[$key] = [];
            }
            $node = &$node[$key];
        }
        $node = $value;
    }
}