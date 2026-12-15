<?php

namespace App\Support;

use App\Models\Recording;
use App\Models\Subscription;
use App\Models\User;
use DateTimeImmutable;

/**
 * شکل کاربر در پاسخ‌های پنل ادمین. رمز هیچ‌وقت توش نیست؛ کد ملی و آدرس فقط برای ادمین پر می‌شن (پشتیبان خالی می‌بینه).
 */
final class AdminUserView
{
    /** @return array{plan: string, source: ?string, expiresAt: ?string, trialUsed: bool} */
    public static function subscription(?Subscription $sub, DateTimeImmutable $now): array
    {
        $state = $sub?->toState();
        $premium = PlanRules::isPremium($state, $now);

        return [
            'plan' => $premium ? 'premium' : 'free',
            'source' => $premium ? $state['source'] : null,
            'expiresAt' => $premium ? $sub->expires_at->toIso8601ZuluString() : null,
            'trialUsed' => $state['trialUsed'] ?? false,
        ];
    }

    /** ردیف فهرست کاربران */
    public static function row(User $user, ?Subscription $sub, DateTimeImmutable $now): array
    {
        $hasAvatar = $user->avatar_path !== null && $user->avatar_path !== '';

        return [
            'id' => (int) $user->id,
            'phone' => (string) $user->phone,
            'displayName' => (string) $user->display_name,
            'email' => (string) $user->email,
            'status' => (string) $user->status,
            'phoneVerified' => $user->phone_verified_at !== null,
            'blocked' => $user->blocked_at !== null,
            'createdAt' => $user->created_at?->toIso8601ZuluString(),
            'subscription' => self::subscription($sub, $now),
            // عکس پروفایل (خود فایل از /users/{id}/avatar گرفته می‌شه)؛ نسخه برای کش مرورگر
            'hasAvatar' => $hasAvatar,
            'avatarVersion' => $hasAvatar ? pathinfo((string) $user->avatar_path, PATHINFO_FILENAME) : null,
        ];
    }

    /** صفحه‌ی جزئیات کاربر */
    public static function detail(User $user, ?Subscription $sub, DateTimeImmutable $now, int $recordings, bool $sensitive = true): array
    {
        return self::row($user, $sub, $now) + [
            'country' => (string) $user->country,
            'yearsPlaying' => $user->years_playing,
            'recordings' => $recordings,
            // مسدود بودن حساب؛ دلیل فقط برای ادمین‌ها (به خود کاربر نشون داده نمی‌شه)
            'blockedAt' => $user->blocked_at?->toIso8601ZuluString(),
            'blockedReason' => $sensitive ? $user->blocked_reason : null,
            // همه‌ی چیزهایی که کاربر توی پروفایل سایت می‌ذاره
            'nationalId' => $sensitive ? (string) $user->national_id : '',
            'address' => $sensitive ? (string) $user->address : '',
        ];
    }

    /** جزئیات کاربر با خوندن اشتراک و تعداد ضبط‌ها از دیتابیس */
    public static function detailFor(User $user, bool $sensitive = true): array
    {
        $now = DateTimeImmutable::createFromInterface(now());
        $sub = Subscription::where('user_id', $user->id)->first();

        return self::detail($user, $sub, $now, Recording::where('user_id', $user->id)->count(), $sensitive);
    }
}