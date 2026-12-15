<?php

namespace App\Support;

/** قوانین مدیریت کاربر از پنل: مسدود کردن و پاک کردن پیشرفت. وابستگی به لاراول و دیتابیس نداره. */
final class UserModerationRules
{
    public const REASON_MAX = 200;

    /** بخش‌های پیشرفتی که ادمین می‌تونه پاک کنه: learning = درس‌ها و آمار تمرین گوش، practice = تمرین روزانه/XP/نشان‌ها، scores = امتیاز آهنگ‌ها */
    public const SCOPES = ['learning', 'practice', 'scores'];

    /**
     * دلیل مسدود کردن (اختیاری، فقط برای ادمین‌ها). خالی یا null = بدون دلیل.
     *
     * @return array{0: string|null, 1: array|null} [دلیل تمیز، خطا]
     */
    public static function validateReason(mixed $raw): array
    {
        if ($raw === null) {
            return [null, null];
        }
        if (! is_string($raw)) {
            return [null, AuthRules::ref('admin.errors.invalid')];
        }
        $reason = AuthRules::jsTrim($raw);
        if (mb_strlen($reason) > self::REASON_MAX) {
            return [null, AuthRules::ref('admin.errors.moderation.reasonTooLong', ['max' => self::REASON_MAX])];
        }

        return [$reason === '' ? null : $reason, null];
    }

    /** خطای مسدود کردن (ref) یا null: ادمین خودش یا ادمین دیگه‌ای رو مسدود نمی‌کنه (اول باید نقشش عوض بشه) */
    public static function blockError(string $targetStatus, bool $isSelf): ?array
    {
        if ($isSelf) {
            return AuthRules::ref('admin.errors.moderation.cannotBlockSelf');
        }
        if ($targetStatus === UserStatus::ADMIN) {
            return AuthRules::ref('admin.errors.moderation.cannotBlockAdmin');
        }

        return null;
    }

    /**
     * فهرست بخش‌هایی که باید پاک بشن: غیرخالی، بدون تکرار و از SCOPES. null اگه نامعتبره.
     *
     * @return list<string>|null
     */
    public static function parseScopes(mixed $raw): ?array
    {
        if (! is_array($raw) || ! array_is_list($raw) || $raw === []) {
            return null;
        }
        $scopes = [];
        foreach ($raw as $scope) {
            if (! is_string($scope) || ! in_array($scope, self::SCOPES, true)) {
                return null;
            }
            $scopes[$scope] = true;
        }

        return array_keys($scopes);
    }
}
