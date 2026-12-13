<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsSpa;
use Tests\TestCase;

class PlanFreeFeaturesTest extends TestCase
{
    use ActsAsSpa, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSpa();
    }

    private function loginAdmin(): User
    {
        $user = $this->makeUser('09120000010');
        $user->status = UserStatus::ADMIN;
        $user->save();
        $this->actAs($user);

        return $user;
    }

    public function test_public_config_starts_with_the_previous_hardcoded_free_limits(): void
    {
        $this->getJson('/api/plan/config')->assertOk()
            ->assertJsonPath('free.lessons', 3)
            ->assertJsonPath('free.earModes', ['interval'])
            ->assertJsonPath('free.instruments', ['grand'])
            ->assertJsonPath('free.reverb', false)
            ->assertJsonPath('free.transpose', false);
    }

    public function test_admin_changes_free_features_and_the_site_sees_them(): void
    {
        $this->loginAdmin();

        $body = $this->getJson('/api/admin/settings/plan')->assertOk()
            ->assertJsonPath('limits.freeLessons.max', 200)
            ->assertJsonPath('limits.instruments.0', 'grand')
            ->json('settings');
        $body['free'] = ['lessons' => 6, 'earModes' => ['note', 'interval'], 'instruments' => ['organ', 'grand'], 'reverb' => true, 'transpose' => false];

        $this->putJson('/api/admin/settings/plan', $body)->assertOk()->assertJsonPath('settings.free.lessons', 6);

        $this->getJson('/api/plan/config')->assertOk()
            ->assertJsonPath('free.lessons', 6)
            ->assertJsonPath('free.earModes', ['interval', 'note'])
            ->assertJsonPath('free.instruments', ['grand', 'organ'])
            ->assertJsonPath('free.reverb', true);
    }

    public function test_saving_without_free_keeps_the_current_free_features(): void
    {
        $this->loginAdmin();
        $settings = $this->getJson('/api/admin/settings/plan')->json('settings');
        $settings['free']['lessons'] = 8;
        $this->putJson('/api/admin/settings/plan', $settings)->assertOk();

        unset($settings['free']);
        $settings['trialDays'] = 10;
        $this->putJson('/api/admin/settings/plan', $settings)->assertOk()
            ->assertJsonPath('settings.trialDays', 10)
            ->assertJsonPath('settings.free.lessons', 8);
    }

    public function test_invalid_free_features_are_rejected(): void
    {
        $this->loginAdmin();
        $settings = $this->getJson('/api/admin/settings/plan')->json('settings');

        $settings['free']['instruments'] = ['organ'];
        $this->putJson('/api/admin/settings/plan', $settings)
            ->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.settings.freeInstruments');

        $settings['free']['instruments'] = ['grand'];
        $settings['free']['lessons'] = -1;
        $this->putJson('/api/admin/settings/plan', $settings)
            ->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.settings.freeLessons');
    }
}
