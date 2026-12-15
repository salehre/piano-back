<?php

namespace Tests\Feature;

use App\Models\Recording;
use App\Models\User;
use App\Support\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\ActsAsSpa;
use Tests\TestCase;

class UserModerationTest extends TestCase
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

    /** برای یک کاربر مقداری داده‌ی تمرین، پیشرفت و آهنگ می‌سازه */
    private function seedActivity(int $userId): void
    {
        DB::table('practice_days')->insert([
            ['user_id' => $userId, 'day' => '2026-12-01', 'ms' => 120000, 'xp' => 5],
            ['user_id' => $userId, 'day' => '2026-12-02', 'ms' => 180000, 'xp' => 7.5],
        ]);
        DB::table('practice_profiles')->insert(['user_id' => $userId, 'xp' => 12.5]);
        DB::table('lesson_progress')->insert(['user_id' => $userId, 'lesson_id' => 'l1', 'stars' => 3, 'completed_at' => now()]);
        DB::table('ear_stats')->insert(['user_id' => $userId, 'mode' => 'interval', 'rounds' => 4, 'answered' => 20, 'correct' => 15, 'best_round' => 5]);
        DB::table('song_scores')->insert(['user_id' => $userId, 'score_key' => 'twinkle', 'stars' => 2, 'accuracy' => 0.8, 'plays' => 3, 'played_at' => now()]);
        DB::table('favorite_songs')->insert([['user_id' => $userId, 'song_id' => 'a'], ['user_id' => $userId, 'song_id' => 'b']]);
        Recording::create(['user_id' => $userId, 'rec_id' => 'rec-1', 'name' => 'First', 'duration_ms' => 1000, 'note_count' => 2, 'events' => [], 'audio_path' => null]);
    }

    public function test_only_admins_reach_the_moderation_endpoints(): void
    {
        $target = $this->makeUser('09120000071');

        $this->postJson("/api/admin/users/{$target->id}/block")->assertUnauthorized();
        $this->getJson("/api/admin/users/{$target->id}/activity")->assertUnauthorized();

        $this->loginAs('09120000072');
        $this->postJson("/api/admin/users/{$target->id}/block")->assertForbidden();
        $this->getJson("/api/admin/users/{$target->id}/activity")->assertForbidden();

        // پشتیبان فقط خلاصه‌ی فعالیت رو می‌بینه
        $this->loginAs('09120000073', UserStatus::SUPPORT);
        $this->getJson("/api/admin/users/{$target->id}/activity")->assertOk();
        $this->postJson("/api/admin/users/{$target->id}/block")->assertForbidden();
        $this->postJson("/api/admin/users/{$target->id}/unblock")->assertForbidden();
        $this->postJson("/api/admin/users/{$target->id}/logout")->assertForbidden();
        $this->postJson("/api/admin/users/{$target->id}/reset-progress", ['scopes' => ['scores']])->assertForbidden();
        $this->getJson("/api/admin/users/{$target->id}/recordings")->assertForbidden();
        $this->deleteJson("/api/admin/users/{$target->id}/recordings/rec-1")->assertForbidden();
    }

    public function test_admin_blocks_and_unblocks_a_user(): void
    {
        $target = $this->makeUser('09120000074');
        $this->loginAs('09120000075', UserStatus::ADMIN);

        $this->postJson("/api/admin/users/{$target->id}/block", ['reason' => '  spam in comments  '])->assertOk()
            ->assertJsonPath('user.blocked', true)->assertJsonPath('user.blockedReason', 'spam in comments');

        $this->getJson("/api/admin/users/{$target->id}")->assertOk()->assertJsonPath('user.blocked', true)->assertJsonPath('user.blockedReason', 'spam in comments');
        $list = $this->getJson('/api/admin/users?blocked=1')->assertOk();
        $this->assertSame([$target->id], array_column($list->json('data'), 'id'));
        $list->assertJsonPath('data.0.blocked', true);
        // فیلتر بدون blocked همه رو برمی‌گردونه
        $this->assertCount(2, $this->getJson('/api/admin/users')->json('data'));

        $this->postJson("/api/admin/users/{$target->id}/unblock")->assertOk()->assertJsonPath('user.blocked', false)->assertJsonPath('user.blockedReason', null);
        $this->assertSame([], $this->getJson('/api/admin/users?blocked=1')->json('data'));
    }

    public function test_blocking_validations(): void
    {
        $admin = $this->loginAs('09120000076', UserStatus::ADMIN);
        $otherAdmin = $this->makeUser('09120000077');
        $otherAdmin->status = UserStatus::ADMIN;
        $otherAdmin->save();
        $support = $this->makeUser('09120000078');
        $support->status = UserStatus::SUPPORT;
        $support->save();

        $this->postJson("/api/admin/users/{$admin->id}/block")->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.moderation.cannotBlockSelf');
        $this->postJson("/api/admin/users/{$otherAdmin->id}/block")->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.moderation.cannotBlockAdmin');
        $this->postJson("/api/admin/users/{$support->id}/block", ['reason' => str_repeat('a', 201)])->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.moderation.reasonTooLong');
        $this->postJson('/api/admin/users/99999/block')->assertNotFound();
        $this->postJson('/api/admin/users/99999/unblock')->assertNotFound();

        // بدون دلیل هم مسدود می‌شه؛ پشتیبان هم قابل مسدود شدنه
        $this->postJson("/api/admin/users/{$support->id}/block")->assertOk()->assertJsonPath('user.blocked', true)->assertJsonPath('user.blockedReason', null);
    }

    public function test_a_blocked_user_is_locked_out_and_can_return_after_unblock(): void
    {
        $target = $this->makeUser('09120000079');
        $this->loginAs('09120000080', UserStatus::ADMIN);
        $this->postJson("/api/admin/users/{$target->id}/block")->assertOk();

        // کاربر مسدودشده‌ای که هنوز نشست بازی داره: هر درخواستی 403 می‌گیره و بیرون انداخته می‌شه
        $this->actAs(User::findOrFail($target->id));
        $this->getJson('/api/auth/me')->assertForbidden()->assertJsonPath('error.key', 'auth.errors.blocked');
        $this->actAs(User::findOrFail($target->id)); // اولین درخواست نشست رو بست؛ دوباره مثل یک نشست باز دیگه
        $this->getJson('/api/plan')->assertForbidden()->assertJsonPath('error.key', 'auth.errors.blocked');

        $this->loginAs('09120000081', UserStatus::ADMIN);
        $this->postJson("/api/admin/users/{$target->id}/unblock")->assertOk();

        $this->actAs(User::findOrFail($target->id));
        $this->getJson('/api/auth/me')->assertOk()->assertJsonPath('user.phone', '09120000079');
    }

    public function test_a_blocked_user_cannot_log_in(): void
    {
        $target = $this->makeUser('09120000082');
        $target->forceFill(['blocked_at' => now(), 'blocked_reason' => 'x'])->save();

        $this->postJson('/api/auth/login', ['phone' => '09120000082', 'password' => 'secret123'])->assertForbidden()->assertJsonPath('error.key', 'auth.errors.blocked');
        // رمز اشتباه همچنان همون پیام قبلی رو می‌گیره (وجود حساب مسدودشده لو نمی‌ره)
        $this->postJson('/api/auth/login', ['phone' => '09120000082', 'password' => 'wrong-password'])->assertStatus(401);

        $target->forceFill(['blocked_at' => null])->save();
        $this->postJson('/api/auth/login', ['phone' => '09120000082', 'password' => 'secret123'])->assertOk();
    }

    public function test_blocking_and_force_logout_close_database_sessions(): void
    {
        $target = $this->makeUser('09120000083');
        $other = $this->makeUser('09120000084');
        $this->loginAs('09120000085', UserStatus::ADMIN);
        config(['session.driver' => 'database']);

        $now = time();
        DB::table('sessions')->insert([
            ['id' => 'aaa', 'user_id' => $target->id, 'payload' => 'x', 'last_activity' => $now - 100],
            ['id' => 'bbb', 'user_id' => $target->id, 'payload' => 'x', 'last_activity' => $now - 10],
            ['id' => 'ccc', 'user_id' => $other->id, 'payload' => 'x', 'last_activity' => $now],
        ]);

        $this->getJson("/api/admin/users/{$target->id}/activity")->assertOk()->assertJsonPath('activity.sessions.active', 2);

        $this->postJson("/api/admin/users/{$target->id}/logout")->assertOk()->assertJsonPath('sessionsRemoved', 2);
        $this->assertSame(0, DB::table('sessions')->where('user_id', $target->id)->count());
        $this->assertSame(1, DB::table('sessions')->where('user_id', $other->id)->count()); // کاربر دیگه دست‌نخورده

        DB::table('sessions')->insert(['id' => 'ddd', 'user_id' => $target->id, 'payload' => 'x', 'last_activity' => $now]);
        $this->postJson("/api/admin/users/{$target->id}/block")->assertOk();
        $this->assertSame(0, DB::table('sessions')->where('user_id', $target->id)->count());

        $this->postJson('/api/admin/users/99999/logout')->assertNotFound();
    }

    public function test_activity_summary(): void
    {
        $target = $this->makeUser('09120000086');
        $this->seedActivity($target->id);
        $this->loginAs('09120000087', UserStatus::ADMIN);
        config(['session.driver' => 'array']); // با درایور غیر database، آمار نشست null می‌شه

        $this->getJson("/api/admin/users/{$target->id}/activity")->assertOk()
            ->assertJsonPath('activity.practice.days', 2)
            ->assertJsonPath('activity.practice.totalMinutes', 5)
            ->assertJsonPath('activity.practice.lastDay', '2026-12-02')
            ->assertJsonPath('activity.practice.xp', 12.5)
            ->assertJsonPath('activity.learning.lessonsCompleted', 1)
            ->assertJsonPath('activity.learning.earRounds', 4)
            ->assertJsonPath('activity.learning.earCorrect', 15)
            ->assertJsonPath('activity.songs.scores', 1)
            ->assertJsonPath('activity.songs.favorites', 2)
            ->assertJsonPath('activity.songs.imported', 0)
            ->assertJsonPath('activity.recordings', 1)
            ->assertJsonPath('activity.sessions.active', null); // درایور نشست array است

        // کاربر بدون هیچ داده‌ای
        $empty = $this->makeUser('09120000088');
        $this->getJson("/api/admin/users/{$empty->id}/activity")->assertOk()
            ->assertJsonPath('activity.practice.days', 0)->assertJsonPath('activity.practice.lastDay', null)->assertJsonPath('activity.recordings', 0);
        $this->getJson('/api/admin/users/99999/activity')->assertNotFound();
    }

    public function test_reset_progress_only_touches_the_chosen_scopes(): void
    {
        $target = $this->makeUser('09120000089');
        $this->seedActivity($target->id);
        $this->loginAs('09120000090', UserStatus::ADMIN);

        $this->postJson("/api/admin/users/{$target->id}/reset-progress", ['scopes' => ['learning']])->assertOk()
            ->assertJsonPath('activity.learning.lessonsCompleted', 0)->assertJsonPath('activity.learning.earRounds', 0)
            ->assertJsonPath('activity.practice.days', 2)->assertJsonPath('activity.songs.scores', 1);

        $this->postJson("/api/admin/users/{$target->id}/reset-progress", ['scopes' => ['practice', 'scores']])->assertOk()
            ->assertJsonPath('activity.practice.days', 0)->assertJsonPath('activity.practice.xp', 0) /* 0.0 توی JSON لاراول به 0 تبدیل می‌شه */->assertJsonPath('activity.songs.scores', 0)
            // علاقه‌مندی‌ها و ضبط‌ها دست نمی‌خورن
            ->assertJsonPath('activity.songs.favorites', 2)->assertJsonPath('activity.recordings', 1);

        $this->postJson("/api/admin/users/{$target->id}/reset-progress", ['scopes' => []])->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.moderation.scopes');
        $this->postJson("/api/admin/users/{$target->id}/reset-progress", ['scopes' => ['everything']])->assertStatus(422);
        $this->postJson("/api/admin/users/{$target->id}/reset-progress", [])->assertStatus(422);
        $this->postJson('/api/admin/users/99999/reset-progress', ['scopes' => ['scores']])->assertNotFound();
    }

    public function test_admin_lists_plays_and_deletes_a_users_recordings(): void
    {
        Storage::fake('local');
        $target = $this->makeUser('09120000091');
        $other = $this->makeUser('09120000092');
        Storage::disk('local')->put('recordings/mine.wav', 'RIFFdata');
        Recording::create(['user_id' => $target->id, 'rec_id' => 'rec-a', 'name' => 'With audio', 'duration_ms' => 5000, 'note_count' => 7, 'events' => [], 'audio_path' => 'recordings/mine.wav']);
        Recording::create(['user_id' => $target->id, 'rec_id' => 'rec-b', 'name' => 'No audio', 'duration_ms' => 1000, 'note_count' => 1, 'events' => [], 'audio_path' => null]);
        Recording::create(['user_id' => $other->id, 'rec_id' => 'rec-x', 'name' => 'Not yours', 'duration_ms' => 1000, 'note_count' => 1, 'events' => [], 'audio_path' => null]);

        $this->loginAs('09120000093', UserStatus::ADMIN);

        $list = $this->getJson("/api/admin/users/{$target->id}/recordings")->assertOk();
        $this->assertSame(['rec-b', 'rec-a'], array_column($list->json('data'), 'id')); // جدیدترین اول
        $list->assertJsonPath('data.1.name', 'With audio')->assertJsonPath('data.1.hasAudio', true)->assertJsonPath('data.1.noteCount', 7)->assertJsonPath('data.0.hasAudio', false);

        $audio = $this->get("/api/admin/users/{$target->id}/recordings/rec-a/audio")->assertOk()->assertHeader('Content-Type', 'audio/wav');
        $this->assertSame('RIFFdata', $audio->streamedContent());
        $this->get("/api/admin/users/{$target->id}/recordings/rec-b/audio")->assertNotFound(); // صدایی نداره
        $this->get("/api/admin/users/{$target->id}/recordings/rec-x/audio")->assertNotFound(); // مال کاربر دیگه‌ست

        $this->deleteJson("/api/admin/users/{$target->id}/recordings/rec-x")->assertNotFound();
        $this->deleteJson("/api/admin/users/{$target->id}/recordings/rec-a")->assertNoContent();
        Storage::disk('local')->assertMissing('recordings/mine.wav');
        $this->assertSame(1, Recording::where('user_id', $target->id)->count());
        $this->assertSame(1, Recording::where('user_id', $other->id)->count());
        $this->getJson('/api/admin/users/99999/recordings')->assertNotFound();
    }
}