<?php

namespace App\Support;

use App\Models\Subscription;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** اضافه‌کردن روزهای پریمیومِ خریداری‌شده؛ همون منطق «اعطای دستی» پنل: از پایان اشتراک فعلی ادامه می‌ده وگرنه از همین الان */
final class SubscriptionGrant
{
    public static function extend(int $userId, int $days): void
    {
        $apply = fn () => DB::transaction(function () use ($userId, $days) {
            $sub = Subscription::where('user_id', $userId)->lockForUpdate()->first();
            $now = now();
            $from = $sub !== null && $sub->expires_at > $now ? $sub->expires_at->copy() : $now->copy();
            $attributes = ['source' => 'purchase', 'expires_at' => $from->addDays($days)];

            if ($sub === null) {
                Subscription::create(['user_id' => $userId] + $attributes);
            } else {
                $sub->update($attributes); // trial_used_at دست نمی‌خوره
            }
        });

        try {
            $apply();
        } catch (UniqueConstraintViolationException) {
            // دو پرداخت همزمان یک کاربر؛ اون یکی ردیف رو ساخته، پس این بار ردیف پیدا می‌شه
            $apply();
        }
    }
}
