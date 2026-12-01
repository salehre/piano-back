<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Models\User;
use App\Support\AdminUserView;
use App\Support\ApiError;
use App\Support\AuthRules;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** مدیریت دستی پریمیوم کاربر (فقط ادمین) */
class UserSubscriptionController extends Controller
{
    private const MIN_DAYS = 1;

    private const MAX_DAYS = 3650;

    /**
     * اضافه‌کردن روز به پریمیوم: اگه الان پریمیوم باشه از تاریخ پایانش ادامه می‌ده، وگرنه از همین الان.
     * body: {"days": 30}
     */
    public function grant(Request $request, int $id): JsonResponse
    {
        $days = $request->json('days');
        if (! is_int($days) || $days < self::MIN_DAYS || $days > self::MAX_DAYS) {
            return ApiError::response(AuthRules::ref('admin.errors.invalidDays', ['min' => self::MIN_DAYS, 'max' => self::MAX_DAYS]), 422);
        }

        $user = User::find($id);
        if ($user === null) {
            return ApiError::response(AuthRules::ref('admin.errors.userNotFound'), 404);
        }

        try {
            DB::transaction(function () use ($user, $days) {
                $sub = Subscription::where('user_id', $user->id)->lockForUpdate()->first();
                $now = now();
                $from = $sub !== null && $sub->expires_at > $now ? $sub->expires_at->copy() : $now->copy();
                $attributes = ['source' => 'purchase', 'expires_at' => $from->addDays($days)];

                if ($sub === null) {
                    Subscription::create(['user_id' => $user->id] + $attributes);
                } else {
                    $sub->update($attributes); // trial_used_at دست نمی‌خوره
                }
            });
        } catch (UniqueConstraintViolationException) {
            // دو درخواست همزمان؛ اون یکی ردیف رو ساخته
            return ApiError::response(AuthRules::ref('admin.errors.conflict'), 409);
        }

        Cache::forget('admin:stats');

        return response()->json(['user' => AdminUserView::detailFor($user)]);
    }

    /** پایان‌دادن به پریمیوم از همین الان (ردیف می‌مونه تا دوره‌ی آزمایشی دوباره داده نشه) */
    public function revoke(int $id): JsonResponse
    {
        $user = User::find($id);
        if ($user === null) {
            return ApiError::response(AuthRules::ref('admin.errors.userNotFound'), 404);
        }

        DB::transaction(function () use ($user) {
            $sub = Subscription::where('user_id', $user->id)->lockForUpdate()->first();
            if ($sub !== null && $sub->expires_at > now()) {
                $sub->update(['expires_at' => now()]);
            }
        });

        Cache::forget('admin:stats');

        return response()->json(['user' => AdminUserView::detailFor($user)]);
    }
}