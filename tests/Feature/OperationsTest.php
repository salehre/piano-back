<?php

namespace Tests\Feature;

use App\Models\AdminLog;
use App\Models\Recording;
use App\Models\User;
use App\Support\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsAsSpa;
use Tests\TestCase;

class OperationsTest extends TestCase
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

    /**
     * مهمان می‌شه: گاردهای کش‌شده و نشست رو خالی می‌کنه (مثل actAs). فقط logout() گارد کافی نیست، چون هش رمز کاربر قبلی
     * توی نشستِ تست می‌مونه و middleware AuthenticateSession درخواست بعدی رو 401 می‌کنه.
     */
    private function logout(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['session']->driver()->flush();
    }

    public function test_only_admins_reach_the_operations_endpoints(): void
    {
        foreach (['/api/admin/settings/announcement', '/api/admin/settings/maintenance', '/api/admin/logs'] as $url) {
            $this->getJson($url)->assertUnauthorized();
        }

        $this->loginAs('09120000101');
        $this->getJson('/api/admin/settings/announcement')->assertForbidden();
        $this->getJson('/api/admin/logs')->assertForbidden();

        $this->loginAs('09120000102', UserStatus::SUPPORT);
        foreach (['/api/admin/settings/announcement', '/api/admin/settings/maintenance', '/api/admin/logs'] as $url) {
            $this->getJson($url)->assertForbidden();
        }
        $this->putJson('/api/admin/settings/maintenance', ['enabled' => true])->assertForbidden();
    }

    public function test_the_announcement_banner_follows_the_admin_settings(): void
    {
        $this->getJson('/api/site/announcement?locale=en')->assertOk()->assertJsonPath('announcement', null);

        $this->loginAs('09120000103', UserStatus::ADMIN);
        $this->getJson('/api/admin/settings/announcement')->assertOk()->assertJsonPath('settings.enabled', false)->assertJsonPath('limits.text', 300);

        $body = ['enabled' => true, 'kind' => 'warning', 'dismissible' => false, 'startsOn' => null, 'endsOn' => null, 'link' => 'https://example.com/news', 'texts' => ['fa' => 'فردا بروزرسانی داریم', 'en' => 'Update tomorrow']];
        $this->putJson('/api/admin/settings/announcement', $body)->assertOk()->assertJsonPath('settings.kind', 'warning');

        $fa = $this->getJson('/api/site/announcement?locale=fa')->assertOk();
        $fa->assertJsonPath('announcement.text', 'فردا بروزرسانی داریم')->assertJsonPath('announcement.kind', 'warning')->assertJsonPath('announcement.dismissible', false)->assertJsonPath('announcement.link', 'https://example.com/news');
        $this->getJson('/api/site/announcement?locale=tr')->assertJsonPath('announcement.text', 'Update tomorrow'); // ترکی متن نداره: جایگزین
        $version = $fa->json('announcement.version');

        // متن عوض بشه، نسخه هم عوض می‌شه (بنرِ بسته‌شده دوباره نشون داده می‌شه)
        $this->putJson('/api/admin/settings/announcement', ['texts' => ['fa' => 'متن تازه']] + $body)->assertOk();
        $this->assertNotSame($version, $this->getJson('/api/site/announcement?locale=fa')->json('announcement.version'));

        // بازه‌ی آینده: هنوز نشون داده نمی‌شه
        $this->putJson('/api/admin/settings/announcement', ['startsOn' => now()->addDays(2)->toDateString()] + $body)->assertOk();
        $this->getJson('/api/site/announcement?locale=fa')->assertJsonPath('announcement', null);

        // خاموش کردن
        $this->putJson('/api/admin/settings/announcement', ['enabled' => false] + $body)->assertOk();
        $this->getJson('/api/site/announcement?locale=fa')->assertJsonPath('announcement', null);
    }

    public function test_invalid_announcements_are_rejected(): void
    {
        $this->loginAs('09120000104', UserStatus::ADMIN);

        $this->putJson('/api/admin/settings/announcement', ['enabled' => true, 'texts' => []])->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.announcement.noText');
        $this->putJson('/api/admin/settings/announcement', ['enabled' => true, 'kind' => 'bad', 'texts' => ['en' => 'x']])->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.announcement.kind');
        $this->putJson('/api/admin/settings/announcement', ['enabled' => true, 'link' => 'http://x.com', 'texts' => ['en' => 'x']])->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.announcement.link');
    }

    public function test_maintenance_mode_closes_the_api_for_everyone_but_staff(): void
    {
        $user = $this->makeUser('09120000105');
        $this->loginAs('09120000106', UserStatus::ADMIN);

        $this->getJson('/api/site/maintenance?locale=fa')->assertOk()->assertJsonPath('enabled', false);
        $this->putJson('/api/admin/settings/maintenance', ['enabled' => true, 'texts' => ['fa' => 'به‌زودی برمی‌گردیم']])->assertOk()->assertJsonPath('settings.enabled', true);

        // خود ادمین هنوز کار می‌کنه
        $this->getJson('/api/admin/settings/maintenance')->assertOk();
        $this->getJson('/api/plan')->assertOk();

        // مهمان و کاربر عادی: ۵۰۳
        $this->logout();
        $this->getJson('/api/blog')->assertStatus(503)->assertJsonPath('error.key', 'site.maintenance')->assertHeader('Retry-After', '300');
        $this->actAs(User::findOrFail($user->id));
        $this->getJson('/api/plan')->assertStatus(503);

        // مسیرهای ضروری باز می‌مونن
        $this->getJson('/api/site/maintenance?locale=fa')->assertOk()->assertJsonPath('enabled', true)->assertJsonPath('message', 'به‌زودی برمی‌گردیم');
        $this->getJson('/api/site/maintenance?locale=en')->assertJsonPath('message', 'به‌زودی برمی‌گردیم'); // زبان جایگزین
        $this->assertNotSame(503, $this->getJson('/api/auth/me')->status());
        $this->assertNotSame(503, $this->postJson('/api/auth/login', ['phone' => '09120000105', 'password' => 'secret123'])->status());
        $this->assertNotSame(503, $this->get('/api/payments/callback/zarinpal')->status());

        // پشتیبان هم رد می‌شه
        $this->loginAs('09120000107', UserStatus::SUPPORT);
        $this->getJson('/api/plan')->assertOk();

        // ادمین خاموشش می‌کنه و همه برمی‌گردن
        $this->loginAs('09120000108', UserStatus::ADMIN);
        $this->putJson('/api/admin/settings/maintenance', ['enabled' => false])->assertOk();
        $this->logout();
        $this->getJson('/api/blog')->assertOk();
    }

    public function test_admin_actions_are_logged_and_listed(): void
    {
        $target = $this->makeUser('09120000109');
        $admin = $this->loginAs('09120000110', UserStatus::ADMIN);

        $this->getJson('/api/admin/users')->assertOk(); // خواندن لاگ نمی‌شه
        $this->postJson('/api/admin/users/99999/block')->assertNotFound(); // درخواست ناموفق لاگ نمی‌شه
        $this->assertSame(0, AdminLog::count());

        $this->postJson("/api/admin/users/{$target->id}/block", ['reason' => 'secret reason'])->assertOk();
        $this->putJson('/api/admin/settings/plan', $this->getJson('/api/admin/settings/plan')->json('settings'))->assertOk();
        $this->postJson('/api/admin/blog-terms/tag', ['slug' => 'ear', 'names' => ['en' => 'Ear']])->assertCreated();

        $this->assertSame(['post_users_block', 'put_settings_plan', 'post_blog_terms'], AdminLog::orderBy('id')->pluck('action')->all());
        $log = AdminLog::where('action', 'post_users_block')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame(['id' => (string) $target->id], json_decode($log->params, true));
        $this->assertStringNotContainsString('secret reason', json_encode($log->getAttributes())); // بدنه ذخیره نمی‌شه

        $list = $this->getJson('/api/admin/logs')->assertOk();
        $this->assertSame(['post_blog_terms', 'put_settings_plan', 'post_users_block'], array_column($list->json('data'), 'action')); // جدیدترین اول
        $list->assertJsonPath('data.2.method', 'POST')->assertJsonPath('data.2.params.id', (string) $target->id)->assertJsonPath('data.2.admin.phone', '09120000110')->assertJsonPath('retentionDays', 180);

        $this->assertCount(1, $this->getJson('/api/admin/logs?method=PUT')->json('data'));
        $this->assertSame(['post_users_block'], array_column($this->getJson('/api/admin/logs?q=users_block')->json('data'), 'action'));
        $this->assertCount(3, $this->getJson('/api/admin/logs?q=09120000110')->json('data'));
        $this->assertSame([], $this->getJson('/api/admin/logs?q=nothing-matches')->json('data'));
    }

    public function test_listening_to_a_users_recording_is_logged(): void
    {
        Storage::fake('local');
        $target = $this->makeUser('09120000111');
        Storage::disk('local')->put('recordings/a.wav', 'RIFFdata');
        Recording::create(['user_id' => $target->id, 'rec_id' => 'rec-a', 'name' => 'A', 'duration_ms' => 1000, 'note_count' => 1, 'events' => [], 'audio_path' => 'recordings/a.wav']);
        $this->loginAs('09120000112', UserStatus::ADMIN);

        $this->getJson("/api/admin/users/{$target->id}/recordings")->assertOk();
        $this->assertSame(0, AdminLog::count());
        $this->get("/api/admin/users/{$target->id}/recordings/rec-a/audio")->assertOk();
        $this->assertSame(['get_users_recordings_audio'], AdminLog::pluck('action')->all());
    }
}