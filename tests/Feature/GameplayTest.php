<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\GameplayRules;
use App\Support\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsSpa;
use Tests\TestCase;

class GameplayTest extends TestCase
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

    public function test_only_admins_reach_the_admin_endpoints(): void
    {
        $this->getJson('/api/admin/settings/gameplay')->assertUnauthorized();

        $this->loginAs('09120000151');
        $this->getJson('/api/admin/settings/gameplay')->assertForbidden();

        $this->loginAs('09120000152', UserStatus::SUPPORT);
        $this->getJson('/api/admin/settings/gameplay')->assertForbidden();
        $this->putJson('/api/admin/settings/gameplay', [])->assertForbidden();
    }

    public function test_the_public_config_starts_with_the_previous_values(): void
    {
        $this->getJson('/api/learning/config')->assertOk()
            ->assertJsonPath('hitWindows.perfect', 90)
            ->assertJsonPath('hitPoints.good', 80)
            ->assertJsonPath('stars.three', 0.9)
            ->assertJsonPath('earRoundSize', 10)
            ->assertJsonPath('xp.perMinute', 5)
            ->assertJsonPath('practice.activeDaySeconds', 60);
    }

    public function test_admin_changes_the_numbers_and_the_site_sees_them(): void
    {
        $this->loginAs('09120000153', UserStatus::ADMIN);

        $res = $this->getJson('/api/admin/settings/gameplay')->assertOk();
        $res->assertJsonPath('settings.earRoundSize', 10)->assertJsonPath('defaults.wrongPenalty', 10)->assertJsonPath('spec.earRoundSize.min', 3);
        $this->assertArrayHasKey('hitWindows.perfect', $res->json('spec'));
        $this->assertCount(count(GameplayRules::SPEC), $res->json('spec'));

        $body = $res->json('settings');
        $body['earRoundSize'] = 15;
        $body['hitWindows'] = ['perfect' => 70, 'good' => 150, 'ok' => 280];
        $body['xp']['perMinute'] = 7.5;
        $body['stars']['three'] = 0.95;

        $this->putJson('/api/admin/settings/gameplay', $body)->assertOk()->assertJsonPath('settings.earRoundSize', 15);

        $this->getJson('/api/learning/config')->assertOk()
            ->assertJsonPath('earRoundSize', 15)
            ->assertJsonPath('hitWindows.ok', 280)
            ->assertJsonPath('xp.perMinute', 7.5)
            ->assertJsonPath('stars.three', 0.95)
            ->assertJsonPath('wrongPenalty', 10); // دست‌نخورده
    }

    public function test_invalid_numbers_are_rejected_and_nothing_is_saved(): void
    {
        $this->loginAs('09120000154', UserStatus::ADMIN);

        $this->putJson('/api/admin/settings/gameplay', ['earRoundSize' => 1])->assertStatus(422)
            ->assertJsonPath('error.key', 'admin.errors.gameplay.range')->assertJsonPath('error.params.field', 'earRoundSize')->assertJsonPath('error.params.min', 3);
        $this->putJson('/api/admin/settings/gameplay', ['hitWindows' => ['perfect' => 200, 'good' => 150, 'ok' => 300]])->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.gameplay.windowsOrder');
        $this->putJson('/api/admin/settings/gameplay', ['stars' => ['three' => 0.6, 'two' => 0.7, 'one' => 0.5]])->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.gameplay.starsOrder');

        $this->getJson('/api/learning/config')->assertJsonPath('earRoundSize', 10);
    }
}
