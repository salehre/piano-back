<?php

namespace App\Support;

/**
 * قوانین آهنگ‌های تمرین (کاتالوگ)؛ وابستگی به لاراول نداره.
 * نوشتار نت‌ها دقیقاً همون چیزیه که سایت (utils/songDefine.ts) می‌خونه:
 * توکن‌هایی با فاصله از هم، «نت:ضرب» (مثل C4:1)، آکورد با + (C4+E4+G4:2)، سکوت با r (r:1) و | فقط برای خوانایی.
 */
final class CatalogSongRules
{
    public const LOCALES = ['fa', 'en', 'ar', 'tr'];

    public const CATEGORIES = ['kids', 'classical', 'holiday'];

    public const TITLE_MAX = 100;

    public const COMPOSER_MAX = 100;

    public const BPM_MIN = 30;

    public const BPM_MAX = 300;

    public const BEATS_PER_BAR_MAX = 12;

    public const PICKUP_MAX = 12;

    /** حداکثر طول هر توکن بر حسب ضرب */
    public const TOKEN_BEATS_MAX = 16;

    public const TRACK_MAX_CHARS = 20000;

    public const NOTES_MAX = 3000;

    public const SONGS_MAX = 500;

    private const NOTE_RE = '/^[A-G]#?-?\d$/';

    /**
     * @param  array<string, mixed>  $input  {titles, composer, level, category, bpm, beatsPerBar, pickup, right, left, isPublished}
     * @return array{0: ?array<string, mixed>, 1: ?array<string, mixed>} [ستون‌های تمیز، پیام خطا]
     */
    public static function validate(array $input): array
    {
        $str = static fn (mixed $v): string => is_string($v) ? trim($v) : '';
        $fail = static fn (string $key, array $params = []): array => [null, ['key' => $key] + ($params === [] ? [] : ['params' => $params])];

        $isPublished = $input['isPublished'] ?? null;
        if (! is_bool($isPublished)) {
            return $fail('admin.errors.invalid');
        }

        $rawTitles = $input['titles'] ?? [];
        if (! is_array($rawTitles)) {
            return $fail('admin.errors.invalid');
        }
        $titles = [];
        foreach ($rawTitles as $locale => $title) {
            if (! is_string($locale) || ! in_array($locale, self::LOCALES, true)) {
                return $fail('admin.errors.invalid');
            }
            $title = $str($title);
            if ($title === '') {
                continue;
            }
            if (mb_strlen($title) > self::TITLE_MAX) {
                return $fail('admin.errors.songs.title', ['max' => self::TITLE_MAX]);
            }
            $titles[$locale] = $title;
        }
        if ($titles === []) {
            return $fail('admin.errors.songs.noTitle');
        }

        $composer = $str($input['composer'] ?? null);
        if (mb_strlen($composer) > self::COMPOSER_MAX) {
            return $fail('admin.errors.songs.composer', ['max' => self::COMPOSER_MAX]);
        }

        $level = $input['level'] ?? null;
        if (! is_int($level) || $level < 1 || $level > 3) {
            return $fail('admin.errors.songs.level');
        }
        $category = $input['category'] ?? null;
        if (! is_string($category) || ! in_array($category, self::CATEGORIES, true)) {
            return $fail('admin.errors.songs.category');
        }

        $bpm = $input['bpm'] ?? null;
        if (! is_int($bpm) || $bpm < self::BPM_MIN || $bpm > self::BPM_MAX) {
            return $fail('admin.errors.songs.bpm', ['min' => self::BPM_MIN, 'max' => self::BPM_MAX]);
        }
        $beatsPerBar = $input['beatsPerBar'] ?? null;
        if (! is_int($beatsPerBar) || $beatsPerBar < 1 || $beatsPerBar > self::BEATS_PER_BAR_MAX) {
            return $fail('admin.errors.songs.beatsPerBar', ['max' => self::BEATS_PER_BAR_MAX]);
        }
        $pickup = $input['pickup'] ?? 0;
        if ((! is_int($pickup) && ! is_float($pickup)) || $pickup < 0 || $pickup > self::PICKUP_MAX) {
            return $fail('admin.errors.songs.pickup', ['max' => self::PICKUP_MAX]);
        }

        $total = 0;
        $tracks = [];
        foreach (['right' => 'right_track', 'left' => 'left_track'] as $field => $column) {
            $src = $str($input[$field] ?? null);
            if (mb_strlen($src) > self::TRACK_MAX_CHARS) {
                return $fail('admin.errors.songs.trackLong', ['max' => self::TRACK_MAX_CHARS]);
            }
            $count = self::countNotes($src);
            if ($count === null) {
                return $fail('admin.errors.songs.track');
            }
            $total += $count;
            $tracks[$column] = $src === '' ? null : $src;
        }
        if ($total === 0) {
            return $fail('admin.errors.songs.noNotes');
        }
        if ($total > self::NOTES_MAX) {
            return $fail('admin.errors.songs.tooManyNotes', ['max' => self::NOTES_MAX]);
        }

        return [[
            'titles' => $titles,
            'composer' => $composer,
            'level' => $level,
            'category' => $category,
            'bpm' => $bpm,
            'beats_per_bar' => $beatsPerBar,
            'pickup' => (float) $pickup,
            'is_published' => $isPublished,
        ] + $tracks, null];
    }

    /** تعداد نت‌های یک دست، یا null اگه نوشتار نامعتبر باشه (سکوت نت حساب نمی‌شه) */
    public static function countNotes(string $src): ?int
    {
        $count = 0;
        foreach (preg_split('/\s+/', trim($src)) ?: [] as $token) {
            if ($token === '' || $token === '|') {
                continue;
            }
            $parts = explode(':', $token);
            if (count($parts) !== 2) {
                return null;
            }
            [$names, $len] = $parts;
            if (! is_numeric($len) || (float) $len <= 0 || (float) $len > self::TOKEN_BEATS_MAX) {
                return null;
            }
            if ($names === 'r') {
                continue;
            }
            foreach (explode('+', $names) as $note) {
                if (! preg_match(self::NOTE_RE, $note)) {
                    return null;
                }
                $count++;
            }
        }

        return $count;
    }
}
