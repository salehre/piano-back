<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendClubCampaign;
use App\Mail\ClubCampaignMail;
use App\Models\ClubCampaign;
use App\Models\ClubMember;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\ClubLinks;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** ارسال ایمیل به اعضای تأییدشده‌ی باشگاه (فقط ادمین) */
class ClubCampaignController extends Controller
{
    private const PER_PAGE_OPTIONS = [10, 20, 50];

    public const SUBJECT_MAX = 150;

    public const BODY_MAX = 10000;

    /** جلوگیری از ارسال دوباره‌ی همون متن با دوبار کلیک یا درخواست تکراری */
    private const DUPLICATE_MINUTES = 2;

    /** جدیدترین اول. query: page، perPage */
    public function index(Request $request): JsonResponse
    {
        $perPage = (int) $request->query('perPage');
        $perPage = in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 20;

        $page = ClubCampaign::query()->orderByDesc('created_at')->orderByDesc('id')->paginate($perPage);

        return response()->json([
            'data' => collect($page->items())->map(fn (ClubCampaign $c) => $c->toAdminArray())->all(),
            'meta' => [
                'page' => $page->currentPage(),
                'perPage' => $page->perPage(),
                'total' => $page->total(),
                'lastPage' => max(1, $page->lastPage()),
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $campaign = ClubCampaign::find($id);
        if ($campaign === null) {
            return ApiError::response(AuthRules::ref('admin.errors.campaign.notFound'), 404);
        }

        return response()->json(['campaign' => $campaign->toAdminArray(withBody: true)]);
    }

    /** ثبت و ارسال به همه‌ی اعضای تأییدشده. body: {"subject": "...", "body": "..."} */
    public function store(Request $request): JsonResponse
    {
        [$content, $error] = $this->validated($request);
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        $recipients = ClubMember::whereNotNull('confirmed_at')->count();
        if ($recipients === 0) {
            return ApiError::response(AuthRules::ref('admin.errors.campaign.noRecipients'), 422);
        }

        if (! Cache::add('club-campaign:'.sha1($content['subject']."\n".$content['body']), 1, now()->addMinutes(self::DUPLICATE_MINUTES))) {
            return ApiError::response(AuthRules::ref('admin.errors.campaign.duplicate'), 409);
        }

        $campaign = new ClubCampaign($content);
        $campaign->status = ClubCampaign::QUEUED;
        $campaign->recipients_count = $recipients;
        $campaign->created_by = $request->user()->id;
        $campaign->save();

        SendClubCampaign::dispatch($campaign->id);

        return response()->json(['campaign' => $campaign->refresh()->toAdminArray(withBody: true)], 201);
    }

    /** ارسال آزمایشی فقط به ایمیل خود ادمین (توی پروفایلش)، قبل از ارسال به همه */
    public function test(Request $request): JsonResponse
    {
        [$content, $error] = $this->validated($request);
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        $email = trim((string) $request->user()->email);
        if ($email === '') {
            return ApiError::response(AuthRules::ref('admin.errors.campaign.noAdminEmail'), 422);
        }

        try {
            Mail::to($email)->send(new ClubCampaignMail(
                $content['subject'],
                $content['body'],
                ClubLinks::url((string) config('app.url'), ClubLinks::UNSUBSCRIBE, 0, $email, (string) config('app.key')),
            ));
        } catch (Throwable $e) {
            report($e);

            return ApiError::response(AuthRules::ref('admin.errors.campaign.sendFailed'), 502);
        }

        return response()->json(['sentTo' => $email]);
    }

    /** @return array{0: array{subject: string, body: string}|null, 1: array|null} [محتوا، خطا] */
    private function validated(Request $request): array
    {
        $subject = AuthRules::jsTrim(AuthRules::asString($request->json('subject')));
        $body = AuthRules::jsTrim(AuthRules::asString($request->json('body')));

        if ($subject === '' || AuthRules::length($subject) > self::SUBJECT_MAX || str_contains($subject, "\n") || str_contains($subject, "\r")) {
            return [null, AuthRules::ref('admin.errors.campaign.subject', ['max' => self::SUBJECT_MAX])];
        }
        if ($body === '' || AuthRules::length($body) > self::BODY_MAX) {
            return [null, AuthRules::ref('admin.errors.campaign.body', ['max' => self::BODY_MAX])];
        }

        return [['subject' => $subject, 'body' => $body], null];
    }
}
