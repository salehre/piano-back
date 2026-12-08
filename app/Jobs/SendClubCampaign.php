<?php

namespace App\Jobs;

use App\Mail\ClubCampaignMail;
use App\Models\ClubCampaign;
use App\Models\ClubMember;
use App\Support\ClubLinks;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * ارسال یک کمپین به همه‌ی اعضای تأییدشده. اعضا دسته‌دسته خونده می‌شن و بعد از هر دسته شمارنده‌ها ذخیره می‌شن،
 * پس پنل پیشرفت رو زنده نشون می‌ده. خطای یک ایمیل فقط توی failed_count می‌شمره و بقیه ادامه پیدا می‌کنن.
 * نیاز به پردازشگر صف داره (php artisan queue:work)؛ با QUEUE_CONNECTION=sync همون لحظه اجرا می‌شه.
 */
class SendClubCampaign implements ShouldQueue
{
    use Queueable;

    private const CHUNK = 50;

    public int $tries = 1;

    public int $timeout = 3600;

    public function __construct(public int $campaignId) {}

    public function handle(): void
    {
        $campaign = ClubCampaign::find($this->campaignId);
        // فقط یک بار اجرا می‌شه؛ اگه job دوباره تحویل داده بشه، دوباره نمی‌فرسته
        if ($campaign === null || $campaign->status !== ClubCampaign::QUEUED) {
            return;
        }

        $campaign->forceFill(['status' => ClubCampaign::SENDING, 'started_at' => now()])->save();

        $secret = (string) config('app.key');
        $base = (string) config('app.url');
        $sent = 0;
        $failed = 0;

        ClubMember::whereNotNull('confirmed_at')->chunkById(self::CHUNK, function ($members) use ($campaign, $secret, $base, &$sent, &$failed) {
            foreach ($members as $member) {
                try {
                    Mail::to($member->email)->send(new ClubCampaignMail(
                        $campaign->subject,
                        $campaign->body,
                        ClubLinks::url($base, ClubLinks::UNSUBSCRIBE, $member->id, $member->email, $secret),
                    ));
                    $sent++;
                } catch (Throwable $e) {
                    report($e);
                    $failed++;
                }
            }

            $campaign->forceFill(['sent_count' => $sent, 'failed_count' => $failed])->save();
        });

        $campaign->forceFill([
            'status' => ClubCampaign::SENT,
            'sent_count' => $sent,
            'failed_count' => $failed,
            'finished_at' => now(),
        ])->save();
    }

    /** خطای غیرمنتظره (مثلاً timeout): وضعیت «ناموفق» می‌شه تا توی پنل برای همیشه «در حال ارسال» نمونه */
    public function failed(Throwable $e): void
    {
        ClubCampaign::whereKey($this->campaignId)->update(['status' => ClubCampaign::FAILED, 'finished_at' => now()]);
    }
}
