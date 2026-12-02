<?php

namespace App\Support;

/** محدودیت‌های سؤال‌های متداول. زبان‌ها همون زبان‌های سایتن (BlogRules::LOCALES). */
final class FaqRules
{
    public const QUESTION_MAX = 300;

    public const ANSWER_MAX = 4000;

    /** سقف تعداد سؤال‌ها (جلوی پرشدن بی‌حساب دیتابیس) */
    public const ITEMS_MAX = 200;
}