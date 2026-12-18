<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsAsSpa;
use Tests\TestCase;

class StaffAndSystemTest extends TestCase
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

    private function failJob(string $uuid, string $name = 'App\\Jobs\\SendClubCampaign'): void
    {
        DB::table('failed_jobs')->insert([
            'uuid' => $uuid, 'connection' => 'database', 'queue' => 'default',
            'payload' => json_encode(['displayName' => $name, 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call']),
            'exception' => "RuntimeException: SMTP connection failed\n#0 stack line", 'failed_at' => now(),
        ]);
    }

    public function test_only_admins_reach_staff_and_system_endpoints(): void
    {
        $uuid = '11111111-1111-1111-1111-111111111111';
        foreach (['/api/admin/staff', '/api/admin/system', '/api/admin/system/failed-jobs'] as $url) {
            $this->getJson($url)->assertUnauthorized();
        }

        foreach ([UserStatus::USER, UserStatus::SUPPORT] as $i => $status) {
            $this->loginAs('0912000012'.$i, $status);
            foreach (['/api/admin/staff', '/api/admin/system', '/api/admin/system/failed-jobs'] as $url) {
                $this->getJson($url)->assertForbidden();
            }
            $this->postJson('/api/admin/staff', ['phone' => '09120000199', 'status' => 'admin'])->assertForbidden();
            $this->postJson('/api/admin/system/clear-cache')->assertForbidden();
            $this->deleteJson("/api/admin/system/failed-jobs/$uuid")->assertForbidden();
        }
    }

    public function test_staff_list_shows_admins_and_support_only(): void
    {
        $this->makeUser('09120000131'); // کاربر عادی: توی فهرست نیست
        $support = $this->makeUser('09120000132');
        $support->status = UserStatus::SUPPORT;
        $support->display_name = 'Sara';
        $support->save();
        $admin = $this->loginAs('09120000133', UserStatus::ADMIN);

        $res = $this->getJson('/api/admin/staff')->assertOk();
        $this->assertSame(['09120000133', '09120000132'], array_column($res->json('data'), 'phone')); // ادمین‌ها اول
        $res->assertJsonPath('data.0.isSelf', true)->assertJsonPath('data.1.displayName', 'Sara')->assertJsonPath('data.1.status', 'support')->assertJsonPath('data.1.actions30d', 0);
        $this->assertSame($admin->id, $res->json('data.0.id'));
    }

    public function test_admin_gives_changes_and_removes_roles(): void
    {
        $target = $this->makeUser('09120000134');
        $this->loginAs('09120000135', UserStatus::ADMIN);

        $this->postJson('/api/admin/staff', ['phone' => '۰۹۱۲۰۰۰۰۱۳۴', 'status' => 'support'])->assertOk()->assertJsonPath('item.status', 'support')->assertJsonPath('item.phone', '09120000134');
        $this->assertSame('support', User::findOrFail($target->id)->status);

        $this->postJson('/api/admin/staff', ['phone' => '09120000134', 'status' => 'admin'])->assertOk()->assertJsonPath('item.status', 'admin');
        $this->assertCount(2, $this->getJson('/api/admin/staff')->json('data'));

        $this->deleteJson("/api/admin/staff/{$target->id}")->assertNoContent();
        $this->assertSame('user', User::findOrFail($target->id)->status);
        $this->deleteJson("/api/admin/staff/{$target->id}")->assertNotFound(); // دیگه کارمند نیست
        $this->assertCount(1, $this->getJson('/api/admin/staff')->json('data'));
    }

    public function test_staff_validations(): void
    {
        $self = $this->loginAs('09120000136', UserStatus::ADMIN);
        $blocked = $this->makeUser('09120000137');
        $blocked->forceFill(['blocked_at' => now()])->save();

        $this->postJson('/api/admin/staff', ['phone' => '09120000199', 'status' => 'support'])->assertStatus(404)->assertJsonPath('error.key', 'admin.errors.staff.userNotFound');
        $this->postJson('/api/admin/staff', ['phone' => 'abc', 'status' => 'support'])->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.staff.phone');
        $this->postJson('/api/admin/staff', ['phone' => '09120000137', 'status' => 'owner'])->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.staff.role');
        $this->postJson('/api/admin/staff', ['phone' => '09120000137', 'status' => 'support'])->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.staff.blocked');
        // نقش خودت رو نمی‌تونی عوض یا برداری
        $this->postJson('/api/admin/staff', ['phone' => '09120000136', 'status' => 'support'])->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.cannotChangeOwnStatus');
        $this->deleteJson("/api/admin/staff/{$self->id}")->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.cannotChangeOwnStatus');
        $this->assertSame('admin', User::findOrFail($self->id)->status);
    }

    public function test_system_info_has_no_secrets(): void
    {
        $this->loginAs('09120000138', UserStatus::ADMIN);

        $res = $this->getJson('/api/admin/system')->assertOk();
        $res->assertJsonStructure(['app' => ['env', 'debug', 'timezone', 'url'], 'versions' => ['php', 'laravel'], 'drivers' => ['cache', 'queue', 'session', 'mail', 'database'], 'storage' => ['freeBytes', 'totalBytes'], 'queue' => ['pending', 'failed']]);
        $res->assertJsonPath('versions.php', PHP_VERSION)->assertJsonPath('queue.failed', 0);
        $this->assertStringNotContainsString((string) config('app.key'), $res->getContent());
    }

    public function test_clear_cache_empties_the_application_cache(): void
    {
        $this->loginAs('09120000139', UserStatus::ADMIN);
        Cache::put('some-key', 'value', 600);
        $this->assertSame('value', Cache::get('some-key'));

        $this->postJson('/api/admin/system/clear-cache')->assertOk()->assertJsonPath('cleared', true);
        $this->assertNull(Cache::get('some-key'));
    }

    public function test_failed_jobs_can_be_listed_and_removed(): void
    {
        $a = '11111111-1111-1111-1111-111111111111';
        $b = '22222222-2222-2222-2222-222222222222';
        $this->failJob($a);
        $this->failJob($b, 'App\\Jobs\\Other');
        $this->loginAs('09120000140', UserStatus::ADMIN);

        $list = $this->getJson('/api/admin/system/failed-jobs')->assertOk();
        $list->assertJsonPath('available', true)->assertJsonPath('total', 2);
        $this->assertSame([$b, $a], array_column($list->json('data'), 'uuid')); // جدیدترین اول
        $list->assertJsonPath('data.1.name', 'App\\Jobs\\SendClubCampaign')->assertJsonPath('data.1.error', 'RuntimeException: SMTP connection failed')->assertJsonPath('data.1.queue', 'default');
        $this->getJson('/api/admin/system')->assertJsonPath('queue.failed', 2);

        $this->deleteJson("/api/admin/system/failed-jobs/$a")->assertOk()->assertJsonPath('queue.failed', 1);
        $this->deleteJson("/api/admin/system/failed-jobs/$a")->assertNotFound()->assertJsonPath('error.key', 'admin.errors.system.jobNotFound');
        $this->postJson("/api/admin/system/failed-jobs/$a/retry")->assertNotFound();
        $this->deleteJson('/api/admin/system/failed-jobs/not-a-uuid')->assertNotFound(); // شکل شناسه با مسیر نمی‌خونه

        $this->deleteJson('/api/admin/system/failed-jobs')->assertOk()->assertJsonPath('queue.failed', 0);
        $this->assertSame([], $this->getJson('/api/admin/system/failed-jobs')->json('data'));
    }
}
