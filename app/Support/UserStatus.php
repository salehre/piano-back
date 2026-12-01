<?php

namespace App\Support;

/**
 * نقش‌های کاربر (ستون users.status). برای اضافه‌کردن نقش جدید فقط همین‌جا و ADMIN_NAV فرانت رو عوض کن.
 * وابستگی به لاراول نداره.
 */
final class UserStatus
{
    public const USER = 'user';

    public const SUPPORT = 'support';

    public const ADMIN = 'admin';

    public const ALL = [self::USER, self::SUPPORT, self::ADMIN];

    /** نقش‌هایی که به پنل دسترسی دارن */
    public const STAFF = [self::SUPPORT, self::ADMIN];

    public static function isValid(mixed $status): bool
    {
        return is_string($status) && in_array($status, self::ALL, true);
    }

    public static function isStaff(mixed $status): bool
    {
        return is_string($status) && in_array($status, self::STAFF, true);
    }
}