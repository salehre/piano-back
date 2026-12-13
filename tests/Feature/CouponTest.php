<?php

namespace Tests\Feature;

use App\Models\Coupon;
use App\Models\Payment;
use App\Models\User;
use App\Support\GatewaySettings;
use App\Support\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\ActsAsSpa;
use Tests\TestCase;

class CouponTest extends TestCase
{
    use ActsAsSpa, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSpa();
    }

    private function loginAs(string $phone, string $status = UserStatus::USER): User
    {
        $user = $this->makeUser($phone);
        $user->status = $status;
        $user->save();
        $this->actAs($user);

        return $user;
    }

    private function couponBody(array $over = []): array
    {
        return $over + ['code' => 'spring', 'type' => 'percent', 'value' => 20, 'period' => 'any', 'maxUses' => null, 'perUser' => 1, 'startsOn' => null, 'expiresOn' => null, 'isActive' => true, 'note' => null];
    }

    /** درگاه زرین‌پال فعال با قیمت‌های پیش‌فرض (ماهانه ۱۹۹٬۰۰۰ تومان) و پاسخ ساختگی بانک */
    private function enableGateway(): void
    {
        GatewaySettings::savePayment(['enabled' => true, 'provider' => 'zarinpal', 'sandbox' => false, 'priceMonthly' => 199000, 'priceYearly' => 2028000, 'zarinpalMerchantId' => 'merchant-test', 'idpayApiKey' => '']);
        Http::fake(['*zarinpal.com/*' => Http::response(['data' => ['code' => 100, 'authority' => 'A00000000000000000000000000000000001']])]);
    }

    private function makeCoupon(array $over = []): Coupon
    {
        return Coupon::create($over + ['code' => 'SPRING', 'type' => 'percent', 'value' => 20, 'period' => 'any', 'per_user' => 1, 'is_active' => true]);
    }

    public function test_only_admins_reach_the_admin_endpoints(): void
    {
        $this->getJson('/api/admin/coupons')->assertUnauthorized();

        $this->loginAs('09120000021');
        $this->getJson('/api/admin/coupons')->assertForbidden();

        $this->loginAs('09120000022', UserStatus::SUPPORT);
        $this->getJson('/api/admin/coupons')->assertForbidden();
        $this->postJson('/api/admin/coupons', $this->couponBody())->assertForbidden();
    }

    public function test_admin_creates_lists_updates_and_deletes_coupons(): void
    {
        $this->loginAs('09120000023', UserStatus::ADMIN);

        $id = $this->postJson('/api/admin/coupons', $this->couponBody(['note' => 'Winter']))->assertCreated()
            ->assertJsonPath('item.code', 'SPRING') // همیشه حروف بزرگ
            ->assertJsonPath('item.status', 'active')
            ->assertJsonPath('item.usedCount', 0)
            ->json('item.id');

        $this->getJson('/api/admin/coupons')->assertOk()
            ->assertJsonPath('data.0.code', 'SPRING')
            ->assertJsonPath('limits.percent.max', 99);

        // کد تکراری (حتی با حروف کوچک)
        $this->postJson('/api/admin/coupons', $this->couponBody(['code' => 'Spring']))
            ->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.coupons.codeTaken');
        $this->postJson('/api/admin/coupons', $this->couponBody(['code' => 'x', 'value' => 100]))
            ->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.coupons.code');

        $this->putJson("/api/admin/coupons/$id", $this->couponBody(['code' => 'SPRING', 'value' => 30, 'isActive' => false]))
            ->assertOk()->assertJsonPath('item.value', 30)->assertJsonPath('item.status', 'inactive');
        $this->putJson('/api/admin/coupons/9999', $this->couponBody())->assertNotFound();

        $this->deleteJson("/api/admin/coupons/$id")->assertNoContent();
        $this->getJson("/api/admin/coupons/$id")->assertNotFound();
    }

    public function test_a_used_coupon_code_cannot_be_renamed(): void
    {
        $admin = $this->loginAs('09120000024', UserStatus::ADMIN);
        $coupon = $this->makeCoupon();
        $payment = new Payment(['user_id' => $admin->id, 'provider' => 'zarinpal', 'period' => 'monthly', 'amount' => 159200, 'coupon_id' => $coupon->id, 'coupon_code' => 'SPRING', 'original_amount' => 199000, 'return_path' => '/pricing']);
        $payment->status = Payment::PAID;
        $payment->save();

        $this->putJson("/api/admin/coupons/{$coupon->id}", $this->couponBody(['code' => 'OTHER']))
            ->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.coupons.codeLocked');
        $this->putJson("/api/admin/coupons/{$coupon->id}", $this->couponBody(['value' => 25]))->assertOk()->assertJsonPath('item.usedCount', 1)->assertJsonPath('item.savedTotal', 39800);

        // با حذف کد، پرداخت می‌مونه و کدش ثبت‌شده باقی می‌مونه
        $this->deleteJson("/api/admin/coupons/{$coupon->id}")->assertNoContent();
        $this->assertSame('SPRING', $payment->fresh()->coupon_code);
        $this->assertNull($payment->fresh()->coupon_id);
    }

    public function test_user_can_check_a_code_before_paying(): void
    {
        $this->postJson('/api/plan/coupon', ['code' => 'SPRING', 'period' => 'monthly'])->assertUnauthorized();

        $this->loginAs('09120000025');
        $this->makeCoupon(['period' => 'monthly']);

        $this->postJson('/api/plan/coupon', ['code' => ' spring ', 'period' => 'monthly'])->assertOk()
            ->assertJsonPath('code', 'SPRING')
            ->assertJsonPath('originalAmount', 199000)
            ->assertJsonPath('discount', 39800)
            ->assertJsonPath('finalAmount', 159200);

        $this->postJson('/api/plan/coupon', ['code' => 'SPRING', 'period' => 'yearly'])->assertStatus(422)->assertJsonPath('error.key', 'plan.coupon.period');
        $this->postJson('/api/plan/coupon', ['code' => 'NOPE', 'period' => 'monthly'])->assertStatus(422)->assertJsonPath('error.key', 'plan.coupon.invalid');
        $this->postJson('/api/plan/coupon', ['code' => '', 'period' => 'monthly'])->assertStatus(422)->assertJsonPath('error.key', 'plan.coupon.invalid');
        $this->postJson('/api/plan/coupon', ['code' => 'SPRING', 'period' => 'weekly'])->assertStatus(422)->assertJsonPath('error.key', 'plan.invalidPeriod');
    }

    public function test_inactive_expired_and_scheduled_codes_are_refused(): void
    {
        $this->loginAs('09120000026');
        $this->makeCoupon(['code' => 'OFF', 'is_active' => false]);
        $this->makeCoupon(['code' => 'OLD', 'expires_on' => now()->subDay()->toDateString()]);
        $this->makeCoupon(['code' => 'SOON', 'starts_on' => now()->addDay()->toDateString()]);
        $this->makeCoupon(['code' => 'TODAY', 'starts_on' => now()->toDateString(), 'expires_on' => now()->toDateString()]);

        foreach (['OFF' => 'invalid', 'OLD' => 'expired', 'SOON' => 'notYet'] as $code => $reason) {
            $this->postJson('/api/plan/coupon', ['code' => $code, 'period' => 'monthly'])->assertStatus(422)->assertJsonPath('error.key', "plan.coupon.$reason");
        }
        $this->postJson('/api/plan/coupon', ['code' => 'TODAY', 'period' => 'monthly'])->assertOk();
    }

    public function test_checkout_charges_the_discounted_amount_and_records_the_coupon(): void
    {
        $user = $this->loginAs('09120000027');
        $this->enableGateway();
        $coupon = $this->makeCoupon();

        $this->postJson('/api/plan/checkout', ['period' => 'monthly', 'coupon' => 'spring'])->assertOk()->assertJsonStructure(['redirectUrl']);

        $payment = Payment::firstOrFail();
        $this->assertSame(159200, $payment->amount);
        $this->assertSame(199000, $payment->original_amount);
        $this->assertSame($coupon->id, $payment->coupon_id);
        $this->assertSame('SPRING', $payment->coupon_code);
        $this->assertSame($user->id, (int) $payment->user_id);
        // به بانک ریال می‌ره (تومان × ۱۰)
        Http::assertSent(fn ($request) => ($request['amount'] ?? null) === 1592000);

        // پرداخت در انتظار هم یک استفاده حساب می‌شه: همین کاربر با همین کد دوباره نمی‌تونه
        $this->postJson('/api/plan/checkout', ['period' => 'monthly', 'coupon' => 'SPRING'])->assertStatus(422)->assertJsonPath('error.key', 'plan.coupon.alreadyUsed');
        $this->assertSame(1, Payment::count());
    }

    public function test_checkout_without_or_with_a_bad_coupon(): void
    {
        $this->loginAs('09120000028');
        $this->enableGateway();

        $this->postJson('/api/plan/checkout', ['period' => 'monthly'])->assertOk();
        $this->assertSame(199000, Payment::firstOrFail()->amount);
        $this->assertNull(Payment::firstOrFail()->coupon_code);
        $this->assertNull(Payment::firstOrFail()->original_amount);

        // کد اشتباه: خرید انجام نمی‌شه (کاربر باید اول کد رو درست کنه یا بردارش)
        $this->postJson('/api/plan/checkout', ['period' => 'monthly', 'coupon' => 'NOPE'])->assertStatus(422)->assertJsonPath('error.key', 'plan.coupon.invalid');
        $this->assertSame(1, Payment::count());
    }

    public function test_total_usage_cap_applies_to_paid_payments_across_users(): void
    {
        $first = $this->loginAs('09120000029');
        $this->enableGateway();
        $coupon = $this->makeCoupon(['max_uses' => 1]);

        $payment = new Payment(['user_id' => $first->id, 'provider' => 'zarinpal', 'period' => 'monthly', 'amount' => 159200, 'coupon_id' => $coupon->id, 'coupon_code' => 'SPRING', 'original_amount' => 199000, 'return_path' => '/pricing']);
        $payment->status = Payment::PAID;
        $payment->save();

        $this->loginAs('09120000030');
        $this->postJson('/api/plan/coupon', ['code' => 'SPRING', 'period' => 'monthly'])->assertStatus(422)->assertJsonPath('error.key', 'plan.coupon.usedUp');
        $this->postJson('/api/plan/checkout', ['period' => 'monthly', 'coupon' => 'SPRING'])->assertStatus(422)->assertJsonPath('error.key', 'plan.coupon.usedUp');

        $this->loginAs('09120000031', UserStatus::ADMIN);
        $this->getJson('/api/admin/coupons')->assertOk()->assertJsonPath('data.0.status', 'exhausted')->assertJsonPath('data.0.usedCount', 1);
    }

    public function test_admin_orders_list_shows_the_coupon(): void
    {
        $this->loginAs('09120000032');
        $this->enableGateway();
        $this->makeCoupon();
        $this->postJson('/api/plan/checkout', ['period' => 'monthly', 'coupon' => 'SPRING'])->assertOk();

        $this->loginAs('09120000033', UserStatus::ADMIN);
        $this->getJson('/api/admin/payments')->assertOk()
            ->assertJsonPath('data.0.couponCode', 'SPRING')
            ->assertJsonPath('data.0.originalAmount', 199000)
            ->assertJsonPath('data.0.amount', 159200);
    }
}
