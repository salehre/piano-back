<?php

namespace App\Support;

/**
 * قوانین درس‌های مسیر یادگیری؛ وابستگی به لاراول نداره.
 *
 * هر مرحله: {kind, text{fa,en,ar,tr}, notes[], staff|null, quiz|null}
 *  - info:  فقط متن (اختیاری: حامل)
 *  - seq:   نت‌ها یکی‌یکی به ترتیب
 *  - chord: همه‌ی نت‌ها با هم
 *  - read:  نت‌خوانی (حامل با کلید لازمه؛ کلیدهای روشن نمی‌شن)
 *  - pedal: مثل seq ولی با پدال سوستین
 *  - quiz:  پرسش چندگزینه‌ای؛ گزینه‌ی اول همیشه جواب درسته (موقع نمایش قاطی می‌شه)
 */
final class CatalogLessonRules
{
    public const LOCALES = ['fa', 'en', 'ar', 'tr'];

    public const KINDS = ['info', 'seq', 'chord', 'read', 'pedal', 'quiz'];

    public const CLEFS = ['treble', 'bass'];

    public const TITLE_MAX = 100;

    public const DESC_MAX = 200;

    public const TEXT_MAX = 1000;

    public const OPTION_MAX = 80;

    public const STEPS_MAX = 40;

    public const LESSONS_MAX = 200;

    public const OPTIONS_MIN = 2;

    public const OPTIONS_MAX = 6;

    public const BEATS_MAX = 16;

    /** حداقل/حداکثر تعداد نت هر نوع مرحله‌ی نواختنی */
    public const NOTE_COUNTS = ['seq' => [1, 32], 'chord' => [2, 8], 'read' => [1, 16], 'pedal' => [1, 16]];

    /** نت‌هایی که کاربر باید بزنه بین C3 و C5 باشن تا روی کوچک‌ترین پیانوی سایت (۲۵ کلید) هم جواب بدن */
    public const PLAY_MIDI_MIN = 48;

    public const PLAY_MIDI_MAX = 72;

    private const SEMITONES = ['C' => 0, 'D' => 2, 'E' => 4, 'F' => 5, 'G' => 7, 'A' => 9, 'B' => 11];

    /** شماره‌ی MIDI یک نت مثل C#4، یا null اگه نامعتبر باشه */
    public static function midi(mixed $note): ?int
    {
        if (! is_string($note) || ! preg_match('/^([A-G])(#?)(-?\d)$/', $note, $m)) {
            return null;
        }

        return self::SEMITONES[$m[1]] + ($m[2] === '#' ? 1 : 0) + ((int) $m[3] + 1) * 12;
    }

    /**
     * @param  array<string, mixed>  $input  {isPublished, titles, descs, steps}
     * @return array{0: ?array<string, mixed>, 1: ?array<string, mixed>} [ستون‌های تمیز، پیام خطا]
     */
    public static function validate(array $input): array
    {
        $isPublished = $input['isPublished'] ?? null;
        if (! is_bool($isPublished)) {
            return [null, self::err('admin.errors.invalid')];
        }

        [$titles, $e] = self::texts($input['titles'] ?? [], self::TITLE_MAX, 'admin.errors.lessons.title');
        if ($e !== null) {
            return [null, $e];
        }
        if ($titles === []) {
            return [null, self::err('admin.errors.lessons.noTitle')];
        }
        [$descs, $e] = self::texts($input['descs'] ?? [], self::DESC_MAX, 'admin.errors.lessons.desc');
        if ($e !== null) {
            return [null, $e];
        }

        $rawSteps = $input['steps'] ?? null;
        if (! is_array($rawSteps) || ! array_is_list($rawSteps) || $rawSteps === []) {
            return [null, self::err('admin.errors.lessons.noSteps')];
        }
        if (count($rawSteps) > self::STEPS_MAX) {
            return [null, self::err('admin.errors.lessons.tooManySteps', ['max' => self::STEPS_MAX])];
        }

        $steps = [];
        foreach ($rawSteps as $i => $raw) {
            [$step, $e] = self::step($raw, $i + 1);
            if ($e !== null) {
                return [null, $e];
            }
            $steps[] = $step;
        }

        return [['titles' => $titles, 'descs' => $descs, 'steps' => $steps, 'is_published' => $isPublished], null];
    }

    /**
     * @return array{0: ?array<string, mixed>, 1: ?array<string, mixed>}
     */
    private static function step(mixed $raw, int $n): array
    {
        $at = ['step' => $n];
        if (! is_array($raw)) {
            return [null, self::err('admin.errors.invalid')];
        }
        $kind = $raw['kind'] ?? null;
        if (! is_string($kind) || ! in_array($kind, self::KINDS, true)) {
            return [null, self::err('admin.errors.lessons.kind', $at)];
        }

        [$text, $e] = self::texts($raw['text'] ?? [], self::TEXT_MAX, 'admin.errors.lessons.text', $at);
        if ($e !== null) {
            return [null, $e];
        }
        if ($text === []) {
            return [null, self::err('admin.errors.lessons.noText', $at)];
        }

        // نت‌ها فقط برای مرحله‌های نواختنی
        $notes = [];
        if (isset(self::NOTE_COUNTS[$kind])) {
            [$min, $max] = self::NOTE_COUNTS[$kind];
            $notes = $raw['notes'] ?? null;
            if (! is_array($notes) || ! array_is_list($notes) || count($notes) < $min || count($notes) > $max) {
                return [null, self::err('admin.errors.lessons.noteCount', $at + ['min' => $min, 'max' => $max])];
            }
            foreach ($notes as $note) {
                $midi = self::midi($note);
                if ($midi === null) {
                    return [null, self::err('admin.errors.lessons.note', $at)];
                }
                if ($midi < self::PLAY_MIDI_MIN || $midi > self::PLAY_MIDI_MAX) {
                    return [null, self::err('admin.errors.lessons.noteRange', $at)];
                }
            }
        }

        // حامل (اختیاری؛ برای نت‌خوانی لازمه)
        $staff = null;
        $rawStaff = $raw['staff'] ?? null;
        if ($rawStaff !== null || $kind === 'read') {
            [$staff, $e] = self::staff($rawStaff, $notes, $at);
            if ($e !== null) {
                return [null, $e];
            }
        }

        $quiz = null;
        if ($kind === 'quiz') {
            [$quiz, $e] = self::quiz($raw['quiz'] ?? null, $at);
            if ($e !== null) {
                return [null, $e];
            }
        }

        return [['kind' => $kind, 'text' => $text, 'notes' => array_values($notes), 'staff' => $staff, 'quiz' => $quiz], null];
    }

    /**
     * @param  array<int, string>  $stepNotes
     * @param  array<string, int>  $at
     * @return array{0: ?array<string, mixed>, 1: ?array<string, mixed>}
     */
    private static function staff(mixed $raw, array $stepNotes, array $at): array
    {
        if (! is_array($raw) || ! in_array($raw['clef'] ?? null, self::CLEFS, true)) {
            return [null, self::err('admin.errors.lessons.clef', $at)];
        }
        $staff = ['clef' => $raw['clef']];

        $notes = $raw['notes'] ?? null;
        if ($notes !== null) {
            if (! is_array($notes) || ! array_is_list($notes) || $notes === [] || count($notes) > 32) {
                return [null, self::err('admin.errors.lessons.staffNotes', $at)];
            }
            foreach ($notes as $note) {
                if (self::midi($note) === null) {
                    return [null, self::err('admin.errors.lessons.note', $at)];
                }
            }
            $staff['notes'] = $notes;
        }

        $beats = $raw['beats'] ?? null;
        if ($beats !== null) {
            $expected = count($staff['notes'] ?? $stepNotes);
            if (! is_array($beats) || ! array_is_list($beats) || count($beats) !== $expected || $expected === 0) {
                return [null, self::err('admin.errors.lessons.beats', $at)];
            }
            foreach ($beats as $b) {
                if ((! is_int($b) && ! is_float($b)) || $b <= 0 || $b > self::BEATS_MAX) {
                    return [null, self::err('admin.errors.lessons.beats', $at)];
                }
            }
            $staff['beats'] = $beats;
        }

        return [$staff, null];
    }

    /**
     * @param  array<string, int>  $at
     * @return array{0: ?array<string, mixed>, 1: ?array<string, mixed>}
     */
    private static function quiz(mixed $raw, array $at): array
    {
        $options = is_array($raw) ? ($raw['options'] ?? null) : null;
        if (! is_array($options) || ! array_is_list($options) || count($options) < self::OPTIONS_MIN || count($options) > self::OPTIONS_MAX) {
            return [null, self::err('admin.errors.lessons.optionCount', $at + ['min' => self::OPTIONS_MIN, 'max' => self::OPTIONS_MAX])];
        }
        $clean = [];
        foreach ($options as $option) {
            [$texts, $e] = self::texts($option, self::OPTION_MAX, 'admin.errors.lessons.option', $at + ['max' => self::OPTION_MAX]);
            if ($e !== null) {
                return [null, $e];
            }
            if ($texts === []) {
                return [null, self::err('admin.errors.lessons.emptyOption', $at)];
            }
            $clean[] = $texts;
        }

        return [['options' => $clean], null];
    }

    /**
     * نگاشت زبان→متن؛ خالی‌ها حذف می‌شن.
     *
     * @param  array<string, int>  $params
     * @return array{0: array<string, string>, 1: ?array<string, mixed>}
     */
    private static function texts(mixed $raw, int $max, string $errorKey, array $params = []): array
    {
        if (! is_array($raw)) {
            return [[], self::err('admin.errors.invalid')];
        }
        $out = [];
        foreach ($raw as $locale => $value) {
            if (! is_string($locale) || ! in_array($locale, self::LOCALES, true)) {
                return [[], self::err('admin.errors.invalid')];
            }
            $value = is_string($value) ? trim($value) : '';
            if ($value === '') {
                continue;
            }
            if (mb_strlen($value) > $max) {
                return [[], self::err($errorKey, $params + ['max' => $max])];
            }
            $out[$locale] = $value;
        }

        return [$out, null];
    }

    /** @param array<string, mixed> $params @return array<string, mixed> */
    private static function err(string $key, array $params = []): array
    {
        return ['key' => $key] + ($params === [] ? [] : ['params' => $params]);
    }
}
