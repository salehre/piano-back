<?php

namespace Tests\Unit;

use App\Support\GameplayRules;
use PHPUnit\Framework\TestCase;

class GameplayRulesTest extends TestCase
{
    public function test_defaults_match_the_previous_hardcoded_values(): void
    {
        $d = GameplayRules::defaults();
        $this->assertSame(['perfect' => 90, 'good' => 180, 'ok' => 320], $d['hitWindows']);
        $this->assertSame(['perfect' => 100, 'good' => 80, 'early' => 50, 'late' => 50], $d['hitPoints']);
        $this->assertSame(10, $d['wrongPenalty']);
        $this->assertSame(250, $d['waitArmMs']);
        $this->assertSame(['three' => 0.9, 'two' => 0.7, 'one' => 0.5], $d['stars']);
        $this->assertSame(10, $d['earRoundSize']);
        $this->assertSame(['activeDaySeconds' => 60, 'idleGapMs' => 8000, 'firstNoteMs' => 1500, 'lessonCreditMin' => 2, 'earRoundCreditSec' => 90], $d['practice']);
        $this->assertSame(['perMinute' => 5.0, 'lesson' => 30, 'starsBase' => 10, 'starsEach' => 10, 'earBase' => 10, 'earPerCorrect' => 2, 'levelBase' => 50], $d['xp']);
    }

    public function test_every_default_is_inside_its_own_bounds_and_the_defaults_validate(): void
    {
        foreach (GameplayRules::SPEC as $path => [$type, $min, $max, $default]) {
            $this->assertGreaterThanOrEqual($min, $default, $path);
            $this->assertLessThanOrEqual($max, $default, $path);
        }
        $this->assertSame([GameplayRules::defaults(), null], GameplayRules::validate(GameplayRules::defaults()));
        $this->assertSame([GameplayRules::defaults(), null], GameplayRules::validate([]));
    }

    public function test_the_worst_case_daily_xp_stays_under_the_server_cap(): void
    {
        // ۲۴ ساعت تمرین با بیشینه‌ی XP در دقیقه باید زیر سقف یک روز PracticeRules بمونه
        $perMinuteMax = GameplayRules::SPEC['xp.perMinute'][2];
        $this->assertLessThan(\App\Support\PracticeRules::MAX_DAY_XP, 24 * 60 * $perMinuteMax);
    }

    public function test_normalize_keeps_valid_fields_and_resets_bad_ones(): void
    {
        $n = GameplayRules::normalize(['hitWindows' => ['perfect' => 100, 'good' => 'x', 'ok' => 9999], 'wrongPenalty' => 20, 'earRoundSize' => 12.5, 'xp' => ['perMinute' => 2.5, 'lesson' => -1]]);
        $this->assertSame(100, $n['hitWindows']['perfect']);
        $this->assertSame(180, $n['hitWindows']['good']); // خراب: پیش‌فرض
        $this->assertSame(320, $n['hitWindows']['ok']);   // بیرون از بازه: پیش‌فرض
        $this->assertSame(20, $n['wrongPenalty']);
        $this->assertSame(10, $n['earRoundSize']);        // اعشار برای فیلد صحیح: پیش‌فرض
        $this->assertSame(2.5, $n['xp']['perMinute']);
        $this->assertSame(30, $n['xp']['lesson']);
        $this->assertSame(GameplayRules::defaults(), GameplayRules::normalize('junk'));
    }

    public function test_normalize_resets_a_group_whose_order_is_broken(): void
    {
        $n = GameplayRules::normalize(['hitWindows' => ['perfect' => 250, 'good' => 100, 'ok' => 150], 'stars' => ['three' => 0.6, 'two' => 0.7, 'one' => 0.5], 'wrongPenalty' => 30]);
        $this->assertSame(GameplayRules::defaults()['hitWindows'], $n['hitWindows']);
        $this->assertSame(GameplayRules::defaults()['stars'], $n['stars']);
        $this->assertSame(30, $n['wrongPenalty']); // گروه‌های دیگه دست‌نخورده
    }

    public function test_validate_accepts_changes_and_rounds_floats(): void
    {
        [$s, $e] = GameplayRules::validate(['hitWindows' => ['perfect' => 60, 'good' => 140, 'ok' => 250], 'stars' => ['three' => 0.957, 'two' => 0.75, 'one' => 0.4], 'xp' => ['perMinute' => 7, 'levelBase' => 80], 'earRoundSize' => 15]);
        $this->assertNull($e);
        $this->assertSame(60, $s['hitWindows']['perfect']);
        $this->assertSame(0.96, $s['stars']['three']); // دو رقم اعشار
        $this->assertSame(7.0, (float) $s['xp']['perMinute']);
        $this->assertSame(80, $s['xp']['levelBase']);
        $this->assertSame(15, $s['earRoundSize']);
        $this->assertSame(30, $s['xp']['lesson']); // فیلد نیامده = پیش‌فرض
    }

    public function test_validate_rejects_out_of_range_and_wrong_types(): void
    {
        $cases = [
            'too small' => [['hitWindows' => ['perfect' => 5]], 'hitWindows.perfect'],
            'too big' => [['xp' => ['perMinute' => 11]], 'xp.perMinute'],
            'float for int' => [['earRoundSize' => 10.5], 'earRoundSize'],
            'string' => [['wrongPenalty' => '10'], 'wrongPenalty'],
            'bool' => [['waitArmMs' => true], 'waitArmMs'],
            'stars range' => [['stars' => ['three' => 1.5]], 'stars.three'],
            'ear size low' => [['earRoundSize' => 2], 'earRoundSize'],
        ];
        foreach ($cases as $name => [$input, $field]) {
            [$s, $e] = GameplayRules::validate($input);
            $this->assertNull($s, $name);
            $this->assertSame('admin.errors.gameplay.range', $e['key'], $name);
            $this->assertSame($field, $e['params']['field'], $name);
        }
    }

    public function test_validate_rejects_a_bad_order(): void
    {
        $this->assertSame('admin.errors.gameplay.windowsOrder', GameplayRules::validate(['hitWindows' => ['perfect' => 200, 'good' => 150, 'ok' => 300]])[1]['key']);
        $this->assertSame('admin.errors.gameplay.windowsOrder', GameplayRules::validate(['hitWindows' => ['perfect' => 100, 'good' => 100, 'ok' => 300]])[1]['key']);
        $this->assertSame('admin.errors.gameplay.starsOrder', GameplayRules::validate(['stars' => ['three' => 0.6, 'two' => 0.7, 'one' => 0.5]])[1]['key']);
        $this->assertSame('admin.errors.gameplay.pointsOrder', GameplayRules::validate(['hitPoints' => ['perfect' => 50, 'good' => 80, 'early' => 40, 'late' => 40]])[1]['key']);
        $this->assertSame('admin.errors.gameplay.pointsOrder', GameplayRules::validate(['hitPoints' => ['perfect' => 100, 'good' => 60, 'early' => 70, 'late' => 50]])[1]['key']);
        // امتیاز برابر مجازه
        $this->assertNull(GameplayRules::validate(['hitPoints' => ['perfect' => 100, 'good' => 100, 'early' => 100, 'late' => 100]])[1]);
    }
}