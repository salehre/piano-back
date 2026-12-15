<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EarStat;
use App\Models\FavoriteSong;
use App\Models\ImportedSong;
use App\Models\LessonProgress;
use App\Models\PracticeDay;
use App\Models\PracticeProfile;
use App\Models\Recording;
use App\Models\SongScore;
use App\Models\User;
use App\Support\AdminUserView;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\RecordingRules;
use App\Support\UserModerationRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * مدیریت کاربر از پنل: مسدود/آزاد کردن، خروج از همه‌ی دستگاه‌ها، خلاصه‌ی فعالیت، پاک کردن پیشرفت و
 * دیدن/حذف ضبط‌ها. به‌جز «خلاصه‌ی فعالیت» (که پشتیبان هم می‌بینه) همه فقط برای ادمین‌ان.
 */
class UserModerationController extends Controller
{
    /**
     * body: {"reason": "اسپم در نظرها" (اختیاری، فقط برای ادمین‌ها)}
     * کاربر فوراً از همه‌ی دستگاه‌ها خارج می‌شه و دیگه نمی‌تونه وارد بشه. ادمین‌ها مسدود نمی‌شن.
     */
    public function block(Request $request, int $id): JsonResponse
    {
        $user = User::find($id);
        if ($user === null) {
            return ApiError::response(AuthRules::ref('admin.errors.userNotFound'), 404);
        }

        $error = UserModerationRules::blockError((string) $user->status, (int) $user->id === (int) $request->user()->id);
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        [$reason, $error] = UserModerationRules::validateReason($request->json('reason'));
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        $user->forceFill(['blocked_at' => $user->blocked_at ?? now(), 'blocked_reason' => $reason])->save();
        $this->dropSessions((int) $user->id);
        Cache::forget('admin:stats');

        return response()->json(['user' => AdminUserView::detailFor($user)]);
    }

    public function unblock(int $id): JsonResponse
    {
        $user = User::find($id);
        if ($user === null) {
            return ApiError::response(AuthRules::ref('admin.errors.userNotFound'), 404);
        }

        $user->forceFill(['blocked_at' => null, 'blocked_reason' => null])->save();
        Cache::forget('admin:stats');

        return response()->json(['user' => AdminUserView::detailFor($user)]);
    }

    /** خروج کاربر از همه‌ی دستگاه‌ها (نشست‌هاش بسته می‌شه؛ دوباره می‌تونه وارد بشه). پاسخ: {"sessionsRemoved": n} */
    public function logoutEverywhere(int $id): JsonResponse
    {
        if (! User::whereKey($id)->exists()) {
            return ApiError::response(AuthRules::ref('admin.errors.userNotFound'), 404);
        }

        return response()->json(['sessionsRemoved' => $this->dropSessions($id)]);
    }

    /** خلاصه‌ی فعالیت و داده‌های کاربر (فقط عدد؛ ادمین و پشتیبان) */
    public function activity(int $id): JsonResponse
    {
        if (! User::whereKey($id)->exists()) {
            return ApiError::response(AuthRules::ref('admin.errors.userNotFound'), 404);
        }

        return response()->json(['activity' => $this->activityOf($id)]);
    }

    /**
     * body: {"scopes": ["learning", "practice", "scores"]}
     * learning = درس‌ها و آمار تمرین گوش؛ practice = تمرین روزانه، XP، نشان‌ها و هدف/یادآور؛ scores = امتیاز آهنگ‌ها.
     * علاقه‌مندی‌ها، آهنگ‌های واردشده و ضبط‌ها دست نمی‌خورن. برگشت‌پذیر نیست.
     */
    public function resetProgress(Request $request, int $id): JsonResponse
    {
        if (! User::whereKey($id)->exists()) {
            return ApiError::response(AuthRules::ref('admin.errors.userNotFound'), 404);
        }

        $scopes = UserModerationRules::parseScopes($request->json('scopes'));
        if ($scopes === null) {
            return ApiError::response(AuthRules::ref('admin.errors.moderation.scopes'), 422);
        }

        DB::transaction(function () use ($id, $scopes) {
            if (in_array('learning', $scopes, true)) {
                LessonProgress::where('user_id', $id)->delete();
                EarStat::where('user_id', $id)->delete();
            }
            if (in_array('practice', $scopes, true)) {
                PracticeDay::where('user_id', $id)->delete();
                PracticeProfile::where('user_id', $id)->delete();
            }
            if (in_array('scores', $scopes, true)) {
                SongScore::where('user_id', $id)->delete();
            }
        });

        return response()->json(['activity' => $this->activityOf($id)]);
    }

    /** ضبط‌های کاربر (بدون رویدادها)، جدیدترین اول */
    public function recordings(int $id): JsonResponse
    {
        if (! User::whereKey($id)->exists()) {
            return ApiError::response(AuthRules::ref('admin.errors.userNotFound'), 404);
        }

        $rows = Recording::where('user_id', $id)
            ->select(Recording::META_COLUMNS)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->get()
            ->map(fn (Recording $r) => [
                'id' => (string) $r->rec_id,
                'name' => (string) $r->name,
                'createdAt' => $r->created_at?->toIso8601ZuluString(),
                'durationMs' => (int) $r->duration_ms,
                'noteCount' => (int) $r->note_count,
                'hasAudio' => $r->audio_path !== null,
            ])->all();

        return response()->json(['data' => $rows]);
    }

    /** صدای یک ضبط (WAV) برای بررسی محتوا؛ فقط ادمین */
    public function recordingAudio(int $id, string $recId): StreamedResponse|JsonResponse
    {
        $recording = $this->findRecording($id, $recId);
        $disk = Storage::disk('local');

        if ($recording === null || $recording->audio_path === null || ! $disk->exists($recording->audio_path)) {
            return ApiError::response(AuthRules::ref('admin.errors.moderation.recordingNotFound'), 404);
        }

        return $disk->response($recording->audio_path, null, [
            'Content-Type' => 'audio/wav',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** حذف یک ضبط و فایل صداش (مثلاً محتوای نامناسب) */
    public function destroyRecording(int $id, string $recId): JsonResponse|Response
    {
        $recording = $this->findRecording($id, $recId);
        if ($recording === null) {
            return ApiError::response(AuthRules::ref('admin.errors.moderation.recordingNotFound'), 404);
        }

        if ($recording->audio_path !== null) {
            Storage::disk('local')->delete($recording->audio_path);
        }
        $recording->delete();

        return response()->noContent();
    }

    private function findRecording(int $userId, string $recId): ?Recording
    {
        if (! RecordingRules::isValidId($recId)) {
            return null;
        }

        return Recording::where('user_id', $userId)->where('rec_id', $recId)->first();
    }

    /** نشست‌های دیتابیسی کاربر رو پاک می‌کنه و تعدادشون رو برمی‌گردونه (با درایور غیر database چیزی برای پاک کردن نیست: 0) */
    private function dropSessions(int $userId): int
    {
        if (config('session.driver') !== 'database') {
            return 0;
        }

        return DB::table((string) config('session.table', 'sessions'))->where('user_id', $userId)->delete();
    }

    /** @return array<string, mixed> */
    private function activityOf(int $id): array
    {
        $profile = PracticeProfile::where('user_id', $id)->first();
        $days = PracticeDay::where('user_id', $id);

        $sessions = ['active' => null, 'lastActiveAt' => null];
        if (config('session.driver') === 'database') {
            $table = (string) config('session.table', 'sessions');
            $last = DB::table($table)->where('user_id', $id)->max('last_activity');
            $sessions = [
                'active' => DB::table($table)->where('user_id', $id)->count(),
                'lastActiveAt' => $last === null ? null : Carbon::createFromTimestamp((int) $last)->toIso8601ZuluString(),
            ];
        }

        $lastDay = (clone $days)->max('day');

        return [
            'practice' => [
                'days' => (clone $days)->count(),
                'totalMinutes' => (int) round(((int) (clone $days)->sum('ms')) / 60000),
                'lastDay' => $lastDay === null ? null : substr((string) $lastDay, 0, 10),
                'xp' => round((float) ($profile?->xp ?? 0), 1),
            ],
            'learning' => [
                'lessonsCompleted' => LessonProgress::where('user_id', $id)->count(),
                'earRounds' => (int) EarStat::where('user_id', $id)->sum('rounds'),
                'earAnswered' => (int) EarStat::where('user_id', $id)->sum('answered'),
                'earCorrect' => (int) EarStat::where('user_id', $id)->sum('correct'),
            ],
            'songs' => [
                'scores' => SongScore::where('user_id', $id)->count(),
                'favorites' => FavoriteSong::where('user_id', $id)->count(),
                'imported' => ImportedSong::where('user_id', $id)->count(),
            ],
            'recordings' => Recording::where('user_id', $id)->count(),
            'sessions' => $sessions,
        ];
    }
}
