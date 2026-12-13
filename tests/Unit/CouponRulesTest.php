<?php

namespace Tests\Unit;

use App\Support\CouponRules;
use PHPUnit\Framework\TestCase;

class CouponRulesTest extends TestCase
{
    private function input(array $over = []): array
    {
        return $over + [
            'code' => ' spring-20 ',
            'type' => 'percent',
            'value' => 20,
            'period' => 'any',
            'maxUses' => null,
            'perUser' => 1,
            'startsOn' => null,
            'expiresOn' => '2027-01-05',
            'isActive' => true,
            'note' => '  Winter campaign ',
        ];
    }

    private function coupon(array $over = []): array
    {
        return $over + ['is_active' => true, 'starts_on' => null, 'expires_on' => null, 'period' => 'any', 'max_uses' => null, 'per_user' => 1];
    }

    public function test_code_is_normalized(): void
    {
        $this->assertSame('SPRING-20', CouponRules::normalizeCode(' spring-20 '));
        $this->assertSame('OFF20', CouponRules::normalizeCode('off۲۰'));
        $this->assertSame('', CouponRules::normalizeCode(null));
        $this->assertTrue(CouponRules::validCode('A_B-9'));
        foreach (['AB', 'has space', 'کد۱۲۳', str_repeat('A', 31), 'A.B'] as $bad) {
            $this->assertFalse(CouponRules::validCode($bad), $bad);
        }
    }

    public function test_valid_input_maps_to_database_columns(): void
    {
        [$d, $e] = CouponRules::validate($this->input());
        $this->assertNull($e);
        $this->assertSame([
            'code' => 'SPRING-20', 'type' => 'percent', 'value' => 20, 'period' => 'any', 'max_uses' => null, 'per_user' => 1,
            'starts_on' => null, 'expires_on' => '2027-01-05', 'is_active' => true, 'note' => 'Winter campaign',
        ], $d);

        // لاراول '' رو null می‌کنه: یادداشت خالی = null، سقف خالی = نامحدود
        [$d] = CouponRules::validate($this->input(['note' => null, 'maxUses' => null, 'expiresOn' => null]));
        $this->assertNull($d['note']);
        $this->assertNull($d['max_uses']);
    }

    public function test_rejects_bad_input(): void
    {
        $cases = [
            'code short' => [['code' => 'ab'], 'admin.errors.coupons.code'],
            'code chars' => [['code' => 'a b c'], 'admin.errors.coupons.code'],
            'code missing' => [['code' => null], 'admin.errors.coupons.code'],
            'type' => [['type' => 'bogus'], 'admin.errors.coupons.type'],
            'percent 0' => [['value' => 0], 'admin.errors.coupons.valuePercent'],
            'percent 100' => [['value' => 100], 'admin.errors.coupons.valuePercent'],
            'percent string' => [['value' => '20'], 'admin.errors.coupons.valuePercent'],
            'fixed low' => [['type' => 'fixed', 'value' => 500], 'admin.errors.coupons.valueFixed'],
            'fixed high' => [['type' => 'fixed', 'value' => 100_000_001], 'admin.errors.coupons.valueFixed'],
            'period' => [['period' => 'weekly'], 'admin.errors.coupons.period'],
            'maxUses 0' => [['maxUses' => 0], 'admin.errors.coupons.maxUses'],
            'maxUses string' => [['maxUses' => '5'], 'admin.errors.coupons.maxUses'],
            'perUser 0' => [['perUser' => 0], 'admin.errors.coupons.perUser'],
            'perUser high' => [['perUser' => 101], 'admin.errors.coupons.perUser'],
            'bad date' => [['expiresOn' => '2027-13-40'], 'admin.errors.coupons.dates'],
            'date type' => [['startsOn' => 20270101], 'admin.errors.coupons.dates'],
            'ends before start' => [['startsOn' => '2027-02-01', 'expiresOn' => '2027-01-01'], 'admin.errors.coupons.dates'],
            'active type' => [['isActive' => 1], 'admin.errors.coupons.invalid'],
            'note type' => [['note' => 5], 'admin.errors.coupons.invalid'],
            'note long' => [['note' => str_repeat('a', CouponRules::NOTE_MAX + 1)], 'admin.errors.coupons.note'],
        ];
        foreach ($cases as $name => [$over, $key]) {
            [$d, $e] = CouponRules::validate($this->input($over));
            $this->assertNull($d, $name);
            $this->assertSame($key, $e['key'], $name);
        }
    }

    public function test_same_start_and_end_day_is_allowed(): void
    {
        [$d, $e] = CouponRules::validate($this->input(['startsOn' => '2027-01-05', 'expiresOn' => '2027-01-05']));
        $this->assertNull($e);
        $this->assertSame('2027-01-05', $d['starts_on']);
    }

    public function test_evaluate_percent_and_fixed(): void
    {
        $this->assertSame(['discount' => 39800, 'final' => 159200], CouponRules::evaluate('percent', 20, 199000));
        $this->assertSame(['discount' => 50000, 'final' => 149000], CouponRules::evaluate('fixed', 50000, 199000));
    }

    public function test_final_amount_never_drops_below_the_gateway_minimum(): void
    {
        $this->assertSame(['discount' => 198000, 'final' => 1000], CouponRules::evaluate('fixed', 500000, 199000));
        $this->assertSame(['discount' => 197010, 'final' => 1990], CouponRules::evaluate('percent', 99, 199000));
        // قیمتی که از قبل در حداقله تخفیفی نمی‌گیره
        $this->assertSame(['discount' => 0, 'final' => 1000], CouponRules::evaluate('percent', 99, 1000));
    }

    public function test_availability_reasons(): void
    {
        $today = '2027-01-05';
        $this->assertNull(CouponRules::availability($this->coupon(), 'monthly', $today, 0, 0));
        $this->assertSame('invalid', CouponRules::availability($this->coupon(['is_active' => false]), 'monthly', $today, 0, 0));
        $this->assertSame('notYet', CouponRules::availability($this->coupon(['starts_on' => '2027-01-06']), 'monthly', $today, 0, 0));
        $this->assertNull(CouponRules::availability($this->coupon(['starts_on' => '2027-01-05', 'expires_on' => '2027-01-05']), 'monthly', $today, 0, 0));
        $this->assertSame('expired', CouponRules::availability($this->coupon(['expires_on' => '2027-01-04']), 'monthly', $today, 0, 0));
        $this->assertSame('period', CouponRules::availability($this->coupon(['period' => 'yearly']), 'monthly', $today, 0, 0));
        $this->assertNull(CouponRules::availability($this->coupon(['period' => 'yearly']), 'yearly', $today, 0, 0));
        $this->assertSame('usedUp', CouponRules::availability($this->coupon(['max_uses' => 5]), 'monthly', $today, 5, 0));
        $this->assertNull(CouponRules::availability($this->coupon(['max_uses' => 5]), 'monthly', $today, 4, 0));
        $this->assertSame('alreadyUsed', CouponRules::availability($this->coupon(['per_user' => 2]), 'monthly', $today, 3, 2));
        $this->assertNull(CouponRules::availability($this->coupon(['per_user' => 2]), 'monthly', $today, 3, 1));
    }

    public function test_status_for_the_admin_list(): void
    {
        $today = '2027-01-05';
        $this->assertSame('active', CouponRules::status($this->coupon(), $today, 0));
        $this->assertSame('inactive', CouponRules::status($this->coupon(['is_active' => false]), $today, 0));
        $this->assertSame('scheduled', CouponRules::status($this->coupon(['starts_on' => '2027-02-01']), $today, 0));
        $this->assertSame('expired', CouponRules::status($this->coupon(['expires_on' => '2027-01-01']), $today, 0));
        $this->assertSame('exhausted', CouponRules::status($this->coupon(['max_uses' => 3]), $today, 3));
        $this->assertSame('active', CouponRules::status($this->coupon(['max_uses' => 3]), $today, 2));
    }
}
