<?php

namespace Tests\Unit;

use App\Support\StaffRules;
use PHPUnit\Framework\TestCase;

class StaffRulesTest extends TestCase
{
    public function test_valid_input_is_normalized(): void
    {
        $this->assertSame([['phone' => '09123456789', 'status' => 'support'], null], StaffRules::validate(['phone' => '09123456789', 'status' => 'support']));
        // ارقام فارسی و فاصله‌ی اضافه
        [$d, $e] = StaffRules::validate(['phone' => ' ۰۹۱۲۳۴۵۶۷۸۹ ', 'status' => 'admin']);
        $this->assertNull($e);
        $this->assertSame(['phone' => '09123456789', 'status' => 'admin'], $d);
    }

    public function test_rejects_bad_input(): void
    {
        foreach ([['phone' => 'abc', 'status' => 'support'], ['phone' => '123', 'status' => 'support'], ['phone' => null, 'status' => 'support'], ['phone' => 9123456789, 'status' => 'support'], ['status' => 'support']] as $bad) {
            $this->assertSame('admin.errors.staff.phone', StaffRules::validate($bad)[1]['key'], json_encode($bad));
        }
        foreach (['user', 'owner', '', null, 5] as $role) {
            $this->assertSame('admin.errors.staff.role', StaffRules::validate(['phone' => '09123456789', 'status' => $role])[1]['key'], json_encode($role));
        }
    }
}
