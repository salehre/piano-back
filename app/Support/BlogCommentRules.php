<?php

namespace App\Support;

/** قوانین کامنت بلاگ. وابستگی به لاراول و دیتابیس نداره. */
final class BlogCommentRules
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const STATUSES = [self::PENDING, self::APPROVED, self::REJECTED];

    public const BODY_MIN = 2;

    public const BODY_MAX = 1000;

    /** هر کاربر همزمان حداکثر این‌قدر کامنت در انتظار تأیید داشته باشه (جلوی پر کردن صف ادمین) */
    public const PENDING_MAX = 5;

    /** حداکثر کامنت تأییدشده‌ای که توی صفحه‌ی مقاله برمی‌گرده */
    public const PUBLIC_MAX = 100;

    public static function isStatus(mixed $status): bool
    {
        return is_string($status) && in_array($status, self::STATUSES, true);
    }

    /** وضعیت اولیه‌ی کامنت: کارکنان (ادمین/پشتیبان) بدون صف منتشر می‌شن، بقیه منتظر تأیید می‌مونن */
    public static function initialStatus(mixed $userStatus): string
    {
        return UserStatus::isStaff($userStatus) ? self::APPROVED : self::PENDING;
    }

    /**
     * متن کامنت: فاصله‌ی اول و آخر حذف می‌شه و بیش از دو خط خالی پشت‌سرهم به دو تا کاهش پیدا می‌کنه.
     *
     * @return array{0: string|null, 1: array|null} [متن تمیز، خطا]
     */
    public static function validateBody(mixed $raw): array
    {
        $body = is_string($raw) ? AuthRules::jsTrim($raw) : '';
        $body = preg_replace("/\r\n?/", "\n", $body) ?? $body;
        $body = preg_replace("/\n{3,}/", "\n\n", $body) ?? $body;

        $length = mb_strlen($body);
        if ($length < self::BODY_MIN || $length > self::BODY_MAX) {
            return [null, AuthRules::ref('blog.commentInvalid', ['min' => self::BODY_MIN, 'max' => self::BODY_MAX])];
        }

        return [$body, null];
    }
}
