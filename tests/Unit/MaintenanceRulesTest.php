<?php

namespace Tests\Unit;

use App\Support\MaintenanceRules;
use PHPUnit\Framework\TestCase;

class MaintenanceRulesTest extends TestCase
{
    public function test_validate_cleans_texts(): void
    {
        [$s, $e] = MaintenanceRules::validate(['enabled' => true, 'texts' => ['fa' => '  به‌زودی برمی‌گردیم  ', 'en' => '', 'ar' => null]]);
        $this->assertNull($e);
        $this->assertSame(['enabled' => true, 'texts' => ['fa' => 'به‌زودی برمی‌گردیم']], $s);

        // متن اختیاریه
        $this->assertSame([['enabled' => true, 'texts' => []], null], MaintenanceRules::validate(['enabled' => true]));
        $this->assertSame([['enabled' => false, 'texts' => []], null], MaintenanceRules::validate([]));
    }

    public function test_validate_rejects_bad_input(): void
    {
        $this->assertSame('admin.errors.invalid', MaintenanceRules::validate(['enabled' => 1])[1]['key']);
        $this->assertSame('admin.errors.invalid', MaintenanceRules::validate(['texts' => 'x'])[1]['key']);
        $this->assertSame('admin.errors.invalid', MaintenanceRules::validate(['texts' => ['de' => 'x']])[1]['key']);
        $e = MaintenanceRules::validate(['texts' => ['en' => str_repeat('a', MaintenanceRules::TEXT_MAX + 1)]])[1];
        $this->assertSame(['admin.errors.maintenance.textTooLong', ['max' => MaintenanceRules::TEXT_MAX]], [$e['key'], $e['params']]);
    }

    public function test_normalize_and_present(): void
    {
        $this->assertSame(MaintenanceRules::defaults(), MaintenanceRules::normalize('junk'));
        $n = MaintenanceRules::normalize(['enabled' => true, 'texts' => ['fa' => 'پیام', 'en' => 5]]);
        $this->assertSame(['fa' => 'پیام'], $n['texts']);

        $this->assertSame(['enabled' => true, 'message' => 'پیام'], MaintenanceRules::present($n, 'fa'));
        $this->assertSame(['enabled' => true, 'message' => 'پیام'], MaintenanceRules::present($n, 'tr')); // زبان جایگزین
        $this->assertSame(['enabled' => true, 'message' => ''], MaintenanceRules::present(['enabled' => true, 'texts' => []], 'fa')); // سایت متن پیش‌فرض می‌ذاره
        $this->assertSame(['enabled' => false, 'message' => ''], MaintenanceRules::present(['enabled' => false] + $n, 'fa'));
    }

    public function test_the_login_and_status_routes_stay_open(): void
    {
        foreach (['api/auth/login', 'api/auth/me', 'api/site/maintenance', 'api/payments/callback/*'] as $path) {
            $this->assertContains($path, MaintenanceRules::ALWAYS_OPEN);
        }
    }
}
