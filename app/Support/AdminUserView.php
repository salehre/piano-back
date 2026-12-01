<?php

namespace App\Support;

use App\Models\Recording;
use App\Models\Subscription;
use App\Models\User;
use DateTimeImmutable;

/**
 * شکل کاربر در پاسخ‌های پنل ادمین. عمداً چیزی از رمز، کد ملی و آدرس توش نیست.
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
        return [
            'id' => (int) $user->id,
            'phone' => (string) $user->phone,
            'displayName' => (string) $user->display_name,
            'email' => (string) $user->email,
            'status' => (string) $user->status,
            'phoneVerified' => $user->phone_verified_at !== null,
            'createdAt' => $user->created_at?->toIso8601ZuluString(),
            'subscription' => self::subscription($sub, $now),
        ];
    }

    /** صفحه‌ی جزئیات کاربر */
    public static function detail(User $user, ?Subscription $sub, DateTimeImmutable $now, int $recordings): array
    {
        return self::row($user, $sub, $now) + [
            'country' => (string) $user->country,
            'yearsPlaying' => $user->years_playing,
            'recordings' => $recordings,
        ];
    }

    /** جزئیات کاربر با خوندن اشتراک و تعداد ضبط‌ها از دیتابیس */
    public static function detailFor(User $user): array
    {
        $now = DateTimeImmutable::createFromInterface(now());
        $sub = Subscription::where('user_id', $user->id)->first();

        return self::detail($user, $sub, $now, Recording::where('user_id', $user->id)->count());
    }
}