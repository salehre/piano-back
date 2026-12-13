<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\ActsAsSpa;
use Tests\TestCase;

class SiteContentTest extends TestCase
{
    use ActsAsSpa, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSpa();
    }

    private function loginAs(string $status, string $phone): User
    {
        $user = $this->makeUser($phone);
        $user->status = $status;
        $user->save();
        $this->actAs($user);

        return $user;
    }

    public function test_public_config_and_pages_start_with_the_current_site_content(): void
    {
        $this->getJson('/api/site/config')->assertOk()
            ->assertJsonPath('email', 'WebPianoSupport@gmail.com')
            ->assertJsonPath('map.lat', 36.4525)
            ->assertJsonPath('socials.0.id', 'telegram');

        $this->getJson('/api/pages/terms?locale=en')->assertOk()
            ->assertJsonPath('page', 'terms')
            ->assertJsonPath('updatedAt', '2026-11-14')
            ->assertJsonPath('content.title', 'Terms and Conditions');
        $this->getJson('/api/pages/about?locale=fa')->assertOk()->assertJsonPath('updatedAt', null);

        // زبان ناشناخته به en برمی‌گرده؛ صفحه‌ی ناشناخته ۴۰۴ هست
        $this->getJson('/api/pages/privacy?locale=zz')->assertOk()->assertJsonPath('locale', 'en');
        $this->getJson('/api/pages/other')->assertNotFound();
    }

    public function test_only_admins_reach_the_admin_endpoints(): void
    {
        $this->getJson('/api/admin/settings/site')->assertUnauthorized();

        $this->loginAs(UserStatus::USER, '09120000001');
        $this->getJson('/api/admin/settings/site')->assertForbidden();

        $this->loginAs(UserStatus::SUPPORT, '09120000002');
        $this->getJson('/api/admin/settings/site')->assertForbidden();
        $this->putJson('/api/admin/site-pages/terms', ['updatedAt' => '2026-12-12', 'locales' => []])->assertForbidden();
    }

    public function test_admin_updates_contact_info_and_the_site_sees_it(): void
    {
        $this->loginAs(UserStatus::ADMIN, '09120000003');

        $settings = $this->getJson('/api/admin/settings/site')->assertOk()->json('settings');
        $settings['email'] = 'hello@example.com';
        $settings['phone'] = '';
        $settings['socials']['instagram'] = 'https://instagram.com/piano';
        $settings['socials']['github'] = '';

        $this->putJson('/api/admin/settings/site', $settings)->assertOk()->assertJsonPath('settings.email', 'hello@example.com');

        $this->getJson('/api/site/config')->assertOk()
            ->assertJsonPath('email', 'hello@example.com')
            ->assertJsonPath('phone', '')
            ->assertJsonPath('socials.1.id', 'instagram')
            ->assertJsonMissing(['id' => 'github']);
    }

    public function test_invalid_contact_info_is_rejected(): void
    {
        $this->loginAs(UserStatus::ADMIN, '09120000004');
        $settings = $this->getJson('/api/admin/settings/site')->json('settings');

        $this->putJson('/api/admin/settings/site', ['email' => 'nope'] + $settings)
            ->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.site.email');
        $settings['socials']['telegram'] = 'http://t.me/x';
        $this->putJson('/api/admin/settings/site', $settings)
            ->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.site.socialUrl');
    }

    public function test_admin_edits_a_page_and_clearing_a_locale_restores_the_default(): void
    {
        $this->loginAs(UserStatus::ADMIN, '09120000005');

        $page = $this->getJson('/api/admin/site-pages/terms')->assertOk()->json();
        $this->assertSame(['fa', 'en', 'ar', 'tr'], array_keys($page['locales']));

        $page['locales']['en']['title'] = 'Our terms';
        $this->putJson('/api/admin/site-pages/terms', ['updatedAt' => '2026-12-12', 'locales' => $page['locales']])
            ->assertOk()->assertJsonPath('locales.en.title', 'Our terms');
        $this->getJson('/api/pages/terms?locale=en')->assertJsonPath('content.title', 'Our terms')->assertJsonPath('updatedAt', '2026-12-12');

        $this->putJson('/api/admin/site-pages/terms', ['updatedAt' => '2026-12-12', 'locales' => ['fa' => $page['locales']['fa']]])->assertOk();
        $this->getJson('/api/pages/terms?locale=en')->assertOk()->assertJsonPath('content', null);
        $this->getJson('/api/pages/terms?locale=fa')->assertOk()->assertJsonPath('content.title', $page['locales']['fa']['title']);
    }

    public function test_partial_page_text_is_rejected(): void
    {
        $this->loginAs(UserStatus::ADMIN, '09120000006');

        $this->putJson('/api/admin/site-pages/about', ['locales' => ['en' => ['title' => 'Only a title']]])
            ->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.pages.localeIncomplete');
        $this->putJson('/api/admin/site-pages/terms', ['locales' => []])
            ->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.pages.date');
        $this->getJson('/api/admin/site-pages/unknown')->assertNotFound();
    }
}
