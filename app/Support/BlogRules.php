<?php

namespace App\Support;

use DateTimeInterface;

/** قواعد مشترک بلاگ (پنل ادمین و API عمومی). وابسته به لاراول نیست. */
final class BlogRules
{
    public const TAGS = ['beginners', 'guides', 'tips', 'practice'];

    /** زبان‌های سایت */
    public const LOCALES = ['fa', 'en', 'ar', 'tr'];

    /** اگه ترجمه‌ی زبان خواسته‌شده نبود، به ترتیب از این زبان‌ها استفاده می‌شه */
    public const FALLBACK_ORDER = ['en', 'fa', 'ar', 'tr'];

    public const SLUG_PATTERN = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    public const SLUG_MAX = 120;

    public const TITLE_MAX = 160;

    public const EXCERPT_MAX = 400;

    public const TEXT_MAX = 5000;

    public const ITEM_MAX = 1000;

    public const ITEMS_MAX = 50;

    public const BLOCKS_MAX = 200;

    public const READ_MIN = 1;

    public const READ_MAX = 60;

    /** draft | scheduled | published از روی تاریخ انتشار */
    public static function status(?DateTimeInterface $publishedAt): string
    {
        if ($publishedAt === null) {
            return 'draft';
        }

        return $publishedAt->format('Y-m-d') > date('Y-m-d') ? 'scheduled' : 'published';
    }

    /** رشته‌ی YYYY-MM-DD معتبر یا null */
    public static function validDate(string $value): ?string
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m) !== 1) {
            return null;
        }

        return checkdate((int) $m[2], (int) $m[3], (int) $m[1]) ? $value : null;
    }

    /**
     * بلوک‌های متن مقاله رو کنترل و تمیز می‌کنه. فقط p و h2 (متن) و ul (آیتم‌ها) مجازه؛ HTML اصلاً ذخیره نمی‌شه.
     *
     * @return list<array<string, mixed>>|null  null یعنی نامعتبر یا خالی
     */
    public static function normalizeBlocks(mixed $blocks): ?array
    {
        if (! is_array($blocks) || $blocks === [] || count($blocks) > self::BLOCKS_MAX) {
            return null;
        }

        $result = [];
        foreach ($blocks as $block) {
            if (! is_array($block) || ! isset($block['type']) || ! is_string($block['type'])) {
                return null;
            }

            if ($block['type'] === 'p' || $block['type'] === 'h2') {
                $text = isset($block['text']) && is_string($block['text']) ? trim($block['text']) : '';
                if ($text === '' || mb_strlen($text) > self::TEXT_MAX) {
                    return null;
                }
                $result[] = ['type' => $block['type'], 'text' => $text];
            } elseif ($block['type'] === 'ul') {
                $items = $block['items'] ?? null;
                if (! is_array($items) || $items === [] || count($items) > self::ITEMS_MAX) {
                    return null;
                }
                $clean = [];
                foreach ($items as $item) {
                    $text = is_string($item) ? trim($item) : '';
                    if ($text === '' || mb_strlen($text) > self::ITEM_MAX) {
                        return null;
                    }
                    $clean[] = $text;
                }
                $result[] = ['type' => 'ul', 'items' => $clean];
            } else {
                return null;
            }
        }

        return $result;
    }
}