<?php

namespace Tests\Unit;

use App\Support\PlanRules;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\TestCase;

class PlanRulesTest extends TestCase
{
    private function at(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('UTC'));
    }

    private function state(string $source, string $expiresAt, bool $trialUsed): array
    {
        return ['source' => $source, 'expiresAt' => $this->at($expiresAt), 'trialUsed' => $trialUsed];
    }

    public function test_no_subscription_is_free_with_trial_available(): void
    {
        $this->assertSame(
            ['v' => 1, 'plan' => 'free', 'expiresAt' => null, 'source' => null, 'trialUsed' => false],
            PlanRules::present(null, $this->at('2026-11-21 12:00:00')),
        );
        $this->assertSame('ok', PlanRules::trialDecision(null, $this->at('2026-11-21 12:00:00')));
    }

    public function test_active_subscription_is_premium_with_millisecond_expiry(): void
    {
        $state = $this->state('trial', '2026-11-28 12:00:00', true);
        $plan = PlanRules::present($state, $this->at('2026-11-21 12:00:00'));

        $this->assertSame('premium', $plan['plan']);
        $this->assertSame('trial', $plan['source']);
        $this->assertTrue($plan['trialUsed']);
        $this->assertSame($this->at('2026-11-28 12:00:00')->getTimestamp() * 1000, $plan['expiresAt']);
    }

    public function test_expired_subscription_is_free_but_remembers_the_trial(): void
    {
        $state = $this->state('trial', '2026-11-28 12:00:00', true);
        $now = $this->at('2026-11-28 12:00:00'); // لحظه‌ی انقضا دیگه پریمیوم نیست

        $this->assertSame(
            ['v' => 1, 'plan' => 'free', 'expiresAt' => null, 'source' => null, 'trialUsed' => true],
            PlanRules::present($state, $now),
        );
        $this->assertSame('used', PlanRules::trialDecision($state, $now));
    }

    public function test_trial_decision(): void
    {
        $now = $this->at('2026-11-21 12:00:00');

        $this->assertSame('already-premium', PlanRules::trialDecision($this->state('trial', '2026-11-25 00:00:00', true), $now));
        $this->assertSame('already-premium', PlanRules::trialDecision($this->state('purchase', '2027-01-01 00:00:00', false), $now));
        // خرید منقضی‌شده‌ای که دوره‌ی آزمایشی نداشته، هنوز حق دوره‌ی آزمایشی داره
        $this->assertSame('ok', PlanRules::trialDecision($this->state('purchase', '2026-10-01 00:00:00', false), $now));
        $this->assertSame('used', PlanRules::trialDecision($this->state('purchase', '2026-10-01 00:00:00', true), $now));
    }

    public function test_trial_expiry_is_seven_days_later(): void
    {
        $this->assertSame(7, PlanRules::TRIAL_DAYS);
        $this->assertEquals($this->at('2026-11-28 12:00:00'), PlanRules::trialExpiry($this->at('2026-11-21 12:00:00')));
    }

    public function test_trial_expiry_and_recording_limit_follow_settings(): void
    {
        $this->assertEquals($this->at('2026-12-05 12:00:00'), PlanRules::trialExpiry($this->at('2026-11-21 12:00:00'), 14));

        $settings = ['trialDays' => 14, 'recordingsFree' => 3, 'recordingsPremium' => 12];
        $this->assertSame(3, PlanRules::recordingLimit(false, $settings));
        $this->assertSame(12, PlanRules::recordingLimit(true, $settings));
        // بدون تنظیمات همون پیش‌فرض‌ها
        $this->assertSame(PlanRules::RECORDINGS_FREE, PlanRules::recordingLimit(false));
        $this->assertSame(PlanRules::RECORDINGS_PREMIUM, PlanRules::recordingLimit(true));
    }

    public function test_normalize_settings_falls_back_to_defaults_per_field(): void
    {
        $this->assertSame(PlanRules::defaultSettings(), PlanRules::normalizeSettings(null));
        $this->assertSame(PlanRules::defaultSettings(), PlanRules::normalizeSettings('junk'));
        $this->assertSame(
            ['trialDays' => 14, 'recordingsFree' => PlanRules::RECORDINGS_FREE, 'recordingsPremium' => 20, 'free' => PlanRules::defaultFree()],
            PlanRules::normalizeSettings(['trialDays' => 14, 'recordingsFree' => 999, 'recordingsPremium' => 20]),
        );
        $this->assertSame(PlanRules::TRIAL_DAYS, PlanRules::normalizeSettings(['trialDays' => '14'])['trialDays']);
    }

    public function test_validate_settings(): void
    {
        $ok = ['trialDays' => 14, 'recordingsFree' => 5, 'recordingsPremium' => 30];
        // free نیاد = ویژگی‌های پلن رایگان همون پیش‌فرض (یا مقدار فعلی) می‌مونه
        $expected = $ok + ['free' => PlanRules::defaultFree()];
        $this->assertSame([$expected, null], PlanRules::validateSettings($ok));
        $this->assertSame([$expected, null], PlanRules::validateSettings($ok + ['extra' => 1]));

        $this->assertSame('admin.errors.settings.trialDays', PlanRules::validateSettings(['trialDays' => 0] + $ok)[1]['key']);
        $this->assertSame('admin.errors.settings.trialDays', PlanRules::validateSettings(['trialDays' => 91] + $ok)[1]['key']);
        $this->assertSame('admin.errors.settings.trialDays', PlanRules::validateSettings(['trialDays' => '7'] + $ok)[1]['key']);
        $this->assertSame('admin.errors.settings.recordings', PlanRules::validateSettings(['recordingsFree' => 0] + $ok)[1]['key']);
        $this->assertSame('admin.errors.settings.recordings', PlanRules::validateSettings(['recordingsPremium' => 31] + $ok)[1]['key']);
        $this->assertSame('admin.errors.settings.recordings', PlanRules::validateSettings(['trialDays' => 7])[1]['key']);
        $this->assertSame('admin.errors.settings.recordingsOrder', PlanRules::validateSettings(['recordingsFree' => 10, 'recordingsPremium' => 9] + $ok)[1]['key']);
    }

    private function free(array $over = []): array
    {
        return $over + ['lessons' => 5, 'earModes' => ['note', 'interval'], 'instruments' => ['organ', 'grand'], 'reverb' => true, 'transpose' => false];
    }

    public function test_default_free_features_match_the_old_hardcoded_limits(): void
    {
        $this->assertSame(
            ['lessons' => 3, 'earModes' => ['interval'], 'instruments' => ['grand'], 'reverb' => false, 'transpose' => false],
            PlanRules::defaultFree(),
        );
    }

    public function test_validate_free_features_are_cleaned_and_ordered(): void
    {
        [$free, $e] = PlanRules::validateFree($this->free());
        $this->assertNull($e);
        // به ترتیب فهرست رسمی (نه ترتیب ورودی)
        $this->assertSame(['interval', 'note'], $free['earModes']);
        $this->assertSame(['grand', 'organ'], $free['instruments']);
        $this->assertSame(5, $free['lessons']);
        $this->assertTrue($free['reverb']);
        $this->assertFalse($free['transpose']);

        // هیچ حالت گوشی هم مجازه (تمرین گوش فقط پریمیوم)
        $this->assertSame([], PlanRules::validateFree($this->free(['earModes' => [], 'lessons' => 0]))[0]['earModes']);
    }

    public function test_validate_free_features_rejects_bad_input(): void
    {
        $cases = [
            'lessons low' => [['lessons' => -1], 'admin.errors.settings.freeLessons'],
            'lessons high' => [['lessons' => PlanRules::FREE_LESSONS_MAX + 1], 'admin.errors.settings.freeLessons'],
            'lessons string' => [['lessons' => '3'], 'admin.errors.settings.freeLessons'],
            'unknown mode' => [['earModes' => ['interval', 'rhythm']], 'admin.errors.settings.freeEarModes'],
            'duplicate mode' => [['earModes' => ['interval', 'interval']], 'admin.errors.settings.freeEarModes'],
            'modes not a list' => [['earModes' => ['a' => 'interval']], 'admin.errors.settings.freeEarModes'],
            'unknown instrument' => [['instruments' => ['grand', 'banjo']], 'admin.errors.settings.freeInstruments'],
            'no default instrument' => [['instruments' => ['organ']], 'admin.errors.settings.freeInstruments'],
            'empty instruments' => [['instruments' => []], 'admin.errors.settings.freeInstruments'],
            'reverb not bool' => [['reverb' => 1], 'admin.errors.settings.freeInvalid'],
            'transpose missing' => [['transpose' => null], 'admin.errors.settings.freeInvalid'],
        ];
        foreach ($cases as $name => [$over, $key]) {
            [$free, $e] = PlanRules::validateFree($this->free($over));
            $this->assertNull($free, $name);
            $this->assertSame($key, $e['key'], $name);
        }
        $this->assertSame('admin.errors.settings.freeInvalid', PlanRules::validateFree('x')[1]['key']);
    }

    public function test_validate_settings_includes_free_and_keeps_current_when_absent(): void
    {
        $base = ['trialDays' => 7, 'recordingsFree' => 7, 'recordingsPremium' => 30];

        [$out, $e] = PlanRules::validateSettings($base + ['free' => $this->free()]);
        $this->assertNull($e);
        $this->assertSame(5, $out['free']['lessons']);

        $current = PlanRules::normalizeSettings(['free' => $this->free(['lessons' => 9])]);
        [$kept] = PlanRules::validateSettings($base, $current);
        $this->assertSame(9, $kept['free']['lessons']);

        $this->assertSame('admin.errors.settings.freeLessons', PlanRules::validateSettings($base + ['free' => $this->free(['lessons' => 999])])[1]['key']);
        // خطای بخش‌های قدیمی همچنان اول چک می‌شه
        $this->assertSame('admin.errors.settings.trialDays', PlanRules::validateSettings(['trialDays' => 0] + $base + ['free' => $this->free()])[1]['key']);
    }

    public function test_normalize_free_falls_back_per_field(): void
    {
        $n = PlanRules::normalizeFree(['lessons' => 12, 'earModes' => ['chord', 'nope'], 'instruments' => ['organ'], 'reverb' => 'yes', 'transpose' => true]);
        $this->assertSame(12, $n['lessons']);
        $this->assertSame(['interval'], $n['earModes']); // مقدار خراب: پیش‌فرض
        $this->assertSame(['grand'], $n['instruments']); // grand نداره: پیش‌فرض
        $this->assertFalse($n['reverb']);
        $this->assertTrue($n['transpose']);
        $this->assertSame(PlanRules::defaultFree(), PlanRules::normalizeFree('junk'));
        // کشِ قدیمی بدون free
        $this->assertSame(PlanRules::defaultFree(), PlanRules::normalizeSettings(['trialDays' => 7, 'recordingsFree' => 7, 'recordingsPremium' => 30])['free']);
    }
}
