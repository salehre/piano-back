<?php

namespace App\Support;

/** قوانین مدیریت کارکنان از پنل: نقش پشتیبان یا ادمین دادن به یک کاربر موجود (با شماره‌ی موبایل). وابستگی به لاراول و دیتابیس نداره. */
final class StaffRules
{
    /** نقش‌هایی که از این صفحه داده می‌شن؛ برداشتن نقش = برگشت به user */
    public const ROLES = [UserStatus::SUPPORT, UserStatus::ADMIN];

    /**
     * body: {phone, status: support|admin}. شماره با ارقام فارسی هم قبول می‌شه.
     *
     * @return array{0: array{phone: string, status: string}|null, 1: array|null} [مقدار تمیز، خطا]
     */
    public static function validate(array $input): array
    {
        $rawPhone = $input['phone'] ?? null;
        if (! is_string($rawPhone)) {
            return [null, AuthRules::ref('admin.errors.staff.phone')];
        }
        $phone = AuthRules::normalizePhone($rawPhone);
        if (AuthRules::validatePhone($phone) !== null) {
            return [null, AuthRules::ref('admin.errors.staff.phone')];
        }

        $status = $input['status'] ?? null;
        if (! is_string($status) || ! in_array($status, self::ROLES, true)) {
            return [null, AuthRules::ref('admin.errors.staff.role')];
        }

        return [['phone' => $phone, 'status' => $status], null];
    }
}
