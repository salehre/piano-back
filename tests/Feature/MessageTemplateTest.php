<?php

namespace Tests\Feature;

use App\Mail\ClubCampaignMail;
use App\Mail\ClubConfirmMail;
use App\Models\User;
use App\Support\MessageTemplateRules;
use App\Support\UserStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\ActsAsSpa;
use Tests\TestCase;

class MessageTemplateTest extends TestCase
{
    use ActsAsSpa, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSpa();
    }

    private function loginAs(string $phone, string $status = UserStatus::USER, ?string $email = null): User
    {
        $user = $this->makeUser($phone);
        $user->status = $status;
        if ($email !== null) {
            $user->email = $email;
        }
        $user->save();
        $this->actAs($user);

        return $user;
    }

    private function confirmMail(): ClubConfirmMail
    {
        return new ClubConfirmMail('https://example.com/confirm', 'https://example.com/unsub');
    }

    public function test_only_admins_reach_the_endpoints(): void
    {
        $this->getJson('/api/admin/messages')->assertUnauthorized();

        $this->loginAs('09120000041');
        $this->getJson('/api/admin/messages')->assertForbidden();

        $this->loginAs('09120000042', UserStatus::SUPPORT);
        $this->getJson('/api/admin/messages')->assertForbidden();
        $this->putJson('/api/admin/messages', [])->assertForbidden();
        $this->postJson('/api/admin/messages/test')->assertForbidden();
    }

    public function test_defaults_match_the_previous_hardcoded_texts(): void
    {
        $this->loginAs('09120000043', UserStatus::ADMIN);
        $this->getJson('/api/admin/messages')->assertOk()
            ->assertJsonPath('values.clubConfirm.heading', 'باشگاه وب پیانو')
            ->assertJsonPath('values.clubConfirm.buttonEn', 'Confirm my sign-up')
            ->assertJsonPath('defaults.clubResult.invalidEn', 'This link is invalid or has already been used.')
            ->assertJsonPath('limits.subject', 200);

        // بدون هیچ تغییری، ایمیل همون متن قبلیه
        $html = $this->confirmMail()->render();
        $this->assertStringContainsString('تأیید عضویت</a>', $html);
        $this->assertStringContainsString('Confirm my sign-up</a>', $html);
        $this->assertSame(MessageTemplateRules::defaults()['clubConfirm']['subject'], $this->confirmMail()->envelope()->subject);
    }

    public function test_admin_edits_reach_the_emails_and_the_result_page(): void
    {
        $this->loginAs('09120000044', UserStatus::ADMIN);

        $this->putJson('/api/admin/messages', [
            'clubConfirm' => ['subject' => 'Join us', 'introEn' => 'Please <b>confirm</b> now', 'buttonFa' => 'بزن بریم'],
            'clubCampaign' => ['brand' => 'Piano Club'],
            'clubResult' => ['invalidFa' => 'لینک خراب است'],
        ])->assertOk()
            ->assertJsonPath('values.clubConfirm.subject', 'Join us')
            ->assertJsonPath('values.clubConfirm.heading', 'باشگاه وب پیانو'); // دست‌نخورده

        $mail = $this->confirmMail();
        $this->assertSame('Join us', $mail->envelope()->subject);
        $html = $mail->render();
        $this->assertStringContainsString('بزن بریم</a>', $html);
        // متن ساده‌ست: HTML توش escape می‌شه
        $this->assertStringContainsString('Please &lt;b&gt;confirm&lt;/b&gt; now', $html);
        $this->assertStringNotContainsString('<b>confirm</b>', $html);
        $this->assertStringContainsString('https://example.com/confirm', $html);

        $this->assertStringContainsString('Piano Club', (new ClubCampaignMail('Subject', 'Body text', 'https://example.com/unsub'))->render());

        // لینک نامعتبر → صفحه‌ی نتیجه با متن جدید
        $this->get('/api/club/confirm/999/'.str_repeat('a', 64))->assertStatus(400)->assertSee('لینک خراب است')->assertSee('This link is invalid or has already been used.');
    }

    public function test_clearing_or_sending_the_default_restores_it(): void
    {
        $this->loginAs('09120000045', UserStatus::ADMIN);
        $this->putJson('/api/admin/messages', ['clubConfirm' => ['buttonEn' => 'Join']])->assertOk();
        $this->assertStringContainsString('Join</a>', $this->confirmMail()->render());

        // فیلد خالی (لاراول '' رو null می‌کنه) = پیش‌فرض
        $this->putJson('/api/admin/messages', ['clubConfirm' => ['buttonEn' => '']])->assertOk()->assertJsonPath('values.clubConfirm.buttonEn', 'Confirm my sign-up');
        $this->assertStringContainsString('Confirm my sign-up</a>', $this->confirmMail()->render());

        $this->putJson('/api/admin/messages', ['clubConfirm' => ['buttonEn' => 'Join']])->assertOk();
        $this->putJson('/api/admin/messages', [])->assertOk()->assertJsonPath('values.clubConfirm.buttonEn', 'Confirm my sign-up');
    }

    public function test_invalid_input_is_rejected(): void
    {
        $this->loginAs('09120000046', UserStatus::ADMIN);

        $this->putJson('/api/admin/messages', ['nope' => ['x' => 'y']])->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.messages.invalid');
        $this->putJson('/api/admin/messages', ['clubConfirm' => ['subject' => str_repeat('a', 201)]])->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.messages.tooLong');
        $this->putJson('/api/admin/messages', ['clubConfirm' => ['subject' => "a\nb"]])->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.messages.subjectLine');
    }

    public function test_test_email_goes_only_to_the_admins_own_address(): void
    {
        Mail::fake();

        $this->loginAs('09120000047', UserStatus::ADMIN);
        $this->postJson('/api/admin/messages/test')->assertStatus(422)->assertJsonPath('error.key', 'admin.errors.campaign.noAdminEmail');
        Mail::assertNothingSent();

        $this->loginAs('09120000048', UserStatus::ADMIN, 'boss@example.com');
        $this->postJson('/api/admin/messages/test')->assertOk()->assertJsonPath('sentTo', 'boss@example.com');
        Mail::assertSent(ClubConfirmMail::class, fn (ClubConfirmMail $mail) => $mail->hasTo('boss@example.com'));
    }
}
