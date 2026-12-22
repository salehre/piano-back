<?php

namespace App\Support;

/**
 * قوانین متن ایمیل‌ها و صفحه‌های باشگاه که ادمین از پنل عوض می‌کنه: ایمیل تأیید عضویت، پایین ایمیل کمپین
 * و پیام‌های صفحه‌ی نتیجه‌ی لینک تأیید/لغو. متن‌ها ساده‌ان (بدون HTML) و موقع ساخت ایمیل escape می‌شن.
 *
 * مقدار پیش‌فرض هر فیلد همون متنی‌ه که قبلاً توی خود ویوها نوشته شده بود؛ فقط مقدارهایی ذخیره می‌شن که با
 * پیش‌فرض فرق دارن، و فیلدِ خالی یعنی «همون پیش‌فرض». وابستگی به لاراول نداره، تا مستقیم تست‌پذیر باشه.
 *
 * نکته: متن پیامک‌ها (کد تأیید و بازیابی رمز) این‌جا نیست؛ قالبشون رو سرویس پیامک (sms.ir / کاوه‌نگار)
 * نگه می‌داره و از طریق «شناسه‌ی قالب» توی تنظیمات پیامک انتخاب می‌شه.
 */
final class MessageTemplateRules
{
    public const SUBJECT_MAX = 200;

    public const TEXT_MAX = 500;

    /** @return array<string, array<string, string>> قالب → فیلد → متن پیش‌فرض */
    public static function defaults(): array
    {
        return [
            // ایمیل تأیید عضویت باشگاه (دوزبانه: فارسی بالا، انگلیسی پایین)
            'clubConfirm' => [
                'subject' => 'تأیید عضویت در باشگاه وب پیانو | Confirm your Web Piano Club sign-up',
                'heading' => 'باشگاه وب پیانو',
                'introFa' => 'برای تکمیل عضویت، روی دکمه‌ی زیر بزنید:',
                'buttonFa' => 'تأیید عضویت',
                'ignoreFa' => 'اگر شما این درخواست را نداده‌اید، این ایمیل را نادیده بگیرید؛ بدون تأیید شما عضو نمی‌شوید.',
                'introEn' => 'To finish joining the Web Piano Club, please confirm your email:',
                'buttonEn' => 'Confirm my sign-up',
                'ignoreEn' => "If you didn't request this, just ignore this email; you won't be subscribed without confirming.",
                'unsubscribeLabel' => 'لغو عضویت / Unsubscribe',
            ],
            // پایین ایمیل‌هایی که ادمین برای اعضا می‌فرسته (خود موضوع و متن هر کمپین توی فرم کمپین نوشته می‌شه)
            'clubCampaign' => [
                'brand' => 'باشگاه وب پیانو · Web Piano Club',
                'unsubscribeLabel' => 'لغو عضویت / Unsubscribe',
            ],
            // صفحه‌ای که بعد از زدن لینک تأیید یا لغو داخل ایمیل باز می‌شه
            'clubResult' => [
                'confirmedFa' => 'عضویت شما تأیید شد. به باشگاه وب پیانو خوش آمدید!',
                'confirmedEn' => 'Your sign-up is confirmed. Welcome to the Web Piano Club!',
                'unsubscribedFa' => 'عضویت شما لغو شد و ایمیل شما از لیست حذف شد.',
                'unsubscribedEn' => 'You have been unsubscribed and your email was removed from the list.',
                'invalidFa' => 'این لینک معتبر نیست یا قبلاً استفاده شده است.',
                'invalidEn' => 'This link is invalid or has already been used.',
            ],
        ];
    }

    /** سقف طول هر فیلد (موضوع ایمیل کوتاه‌تره) */
    public static function limit(string $field): int
    {
        return $field === 'subject' ? self::SUBJECT_MAX : self::TEXT_MAX;
    }

    /**
     * مقدار ذخیره‌شده (فقط تغییرها) → متن‌های مؤثر. هر فیلد خراب، خالی یا بلندتر از سقف = پیش‌فرضش.
     *
     * @return array<string, array<string, string>>
     */
    public static function normalize(mixed $stored): array
    {
        $stored = is_array($stored) ? $stored : [];
        $out = self::defaults();

        foreach ($out as $template => $fields) {
            $saved = is_array($stored[$template] ?? null) ? $stored[$template] : [];
            foreach ($fields as $field => $default) {
                $value = is_string($saved[$field] ?? null) ? AuthRules::jsTrim($saved[$field]) : '';
                if ($value !== '' && mb_strlen($value) <= self::limit($field) && ! self::hasLineBreak($field, $value)) {
                    $out[$template][$field] = $value;
                }
            }
        }

        return $out;
    }

    /**
     * body: {clubConfirm: {subject, heading, ...}, clubCampaign: {...}, clubResult: {...}}؛ هر قالب یا فیلدِ نیامده، خالی یا
     * برابر پیش‌فرض = «پیش‌فرض». کلید ناشناخته خطاست. خروجی فقط فیلدهایی‌ان که با پیش‌فرض فرق دارن (برای ذخیره).
     *
     * @return array{0: array|null, 1: array|null} [مقدار برای ذخیره، خطا]
     */
    public static function validate(array $input): array
    {
        $defaults = self::defaults();
        $invalid = AuthRules::ref('admin.errors.messages.invalid');

        foreach ($input as $template => $fields) {
            if (! is_string($template) || ! isset($defaults[$template]) || ! is_array($fields)) {
                return [null, $invalid];
            }
            foreach ($fields as $field => $value) {
                if (! is_string($field) || ! isset($defaults[$template][$field]) || ($value !== null && ! is_string($value))) {
                    return [null, $invalid];
                }
            }
        }

        $out = [];
        foreach ($defaults as $template => $fields) {
            foreach ($fields as $field => $default) {
                $value = AuthRules::jsTrim($input[$template][$field] ?? ''); // لاراول '' رو null می‌کنه؛ null = پیش‌فرض
                if ($value === '' || $value === $default) {
                    continue;
                }
                if (mb_strlen($value) > self::limit($field)) {
                    return [null, AuthRules::ref('admin.errors.messages.tooLong', ['max' => self::limit($field)])];
                }
                if (self::hasLineBreak($field, $value)) {
                    return [null, AuthRules::ref('admin.errors.messages.subjectLine')];
                }
                $out[$template][$field] = $value;
            }
        }

        return [$out, null];
    }

    /** موضوع ایمیل نباید خط جدید داشته باشه (هدر ایمیل) */
    private static function hasLineBreak(string $field, string $value): bool
    {
        return $field === 'subject' && preg_match('/[\r\n]/', $value) === 1;
    }
}
