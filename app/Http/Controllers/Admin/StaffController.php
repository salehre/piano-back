<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminLog;
use App\Models\User;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\StaffRules;
use App\Support\UserStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * کارکنان سایت (فقط ادمین): فهرست ادمین‌ها و پشتیبان‌ها، نقش دادن به یک کاربر موجود و برداشتن نقش.
 * حساب جدید اینجا ساخته نمی‌شه؛ کاربر اول باید خودش توی سایت ثبت‌نام کنه.
 */
class StaffController extends Controller
{
    private const ACTIVITY_DAYS = 30;

    public function index(Request $request): JsonResponse
    {
        $users = User::whereIn('status', UserStatus::STAFF)
            ->orderByRaw("case status when 'admin' then 0 else 1 end")
            ->orderBy('id')
            ->get(['id', 'phone', 'display_name', 'email', 'status', 'blocked_at']);

        return response()->json(['data' => $this->rows($users, (int) $request->user()->id)]);
    }

    /**
     * body: {"phone": "09123456789", "status": "support" | "admin"}
     * به کاربرِ ثبت‌نام‌کرده نقش می‌ده یا نقش کارمندِ فعلی رو بین پشتیبان و ادمین عوض می‌کنه. نقش خودت رو نمی‌تونی عوض کنی.
     */
    public function store(Request $request): JsonResponse
    {
        [$data, $error] = StaffRules::validate($request->json()->all());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        $user = User::where('phone', $data['phone'])->first();
        if ($user === null) {
            return ApiError::response(AuthRules::ref('admin.errors.staff.userNotFound'), 404);
        }
        if ((int) $user->id === (int) $request->user()->id) {
            return ApiError::response(AuthRules::ref('admin.errors.cannotChangeOwnStatus'), 422);
        }
        if ($user->blocked_at !== null) {
            return ApiError::response(AuthRules::ref('admin.errors.staff.blocked'), 422);
        }

        // status عمداً توی fillable نیست (جلوی mass-assignment)
        $user->status = $data['status'];
        $user->save();

        return response()->json(['item' => $this->rows(collect([$user]), (int) $request->user()->id)[0]]);
    }

    /** نقش کارمند برداشته می‌شه (برمی‌گرده به کاربر عادی)؛ خودت رو نمی‌تونی برداری */
    public function destroy(Request $request, int $id): JsonResponse|Response
    {
        $user = User::whereIn('status', UserStatus::STAFF)->find($id);
        if ($user === null) {
            return ApiError::response(AuthRules::ref('admin.errors.userNotFound'), 404);
        }
        if ((int) $user->id === (int) $request->user()->id) {
            return ApiError::response(AuthRules::ref('admin.errors.cannotChangeOwnStatus'), 422);
        }

        $user->status = UserStatus::USER;
        $user->save();

        return response()->noContent();
    }

    /**
     * @param  \Illuminate\Support\Collection<int, User>  $users
     * @return list<array<string, mixed>>
     */
    private function rows($users, int $selfId): array
    {
        $ids = $users->pluck('id')->all();

        $actions = AdminLog::query()
            ->whereIn('user_id', $ids)
            ->where('created_at', '>=', now()->subDays(self::ACTIVITY_DAYS))
            ->selectRaw('user_id, count(*) as c')->groupBy('user_id')->pluck('c', 'user_id');

        // آخرین بازدید از جدول نشست‌ها (فقط وقتی نشست‌ها توی دیتابیسن)
        $seen = collect();
        if (config('session.driver') === 'database') {
            $seen = DB::table((string) config('session.table', 'sessions'))
                ->whereIn('user_id', $ids)->selectRaw('user_id, max(last_activity) as m')->groupBy('user_id')->pluck('m', 'user_id');
        }

        return $users->map(fn (User $u) => [
            'id' => (int) $u->id,
            'phone' => (string) $u->phone,
            'displayName' => (string) $u->display_name,
            'email' => $u->email,
            'status' => (string) $u->status,
            'blocked' => $u->blocked_at !== null,
            'isSelf' => (int) $u->id === $selfId,
            'lastSeenAt' => isset($seen[$u->id]) ? Carbon::createFromTimestamp((int) $seen[$u->id])->toIso8601ZuluString() : null,
            'actions30d' => (int) ($actions[$u->id] ?? 0),
        ])->values()->all();
    }
}
