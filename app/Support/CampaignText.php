<?php

namespace App\Support;

/**
 * متن ساده‌ی ایمیل کمپین → HTML امن: همه‌چیز escape می‌شه، خط‌ها حفظ می‌شن و آدرس‌های http/https لینک می‌شن.
 * وابستگی به لاراول نداره.
 */
final class CampaignText
{
    /** علامت‌هایی که آخر آدرس می‌افتن ولی جزو آدرس نیستن (مثلاً «...example.com.») */
    private const TRAILING = '.,;:!?)]}،؛؟';

    public static function toHtml(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);

        // آدرس‌ها رو جدا می‌کنیم تا فقط بقیه‌ی متن escape بشه و href جداگانه امن بشه
        $parts = preg_split('~(https?://[^\s<>"\']+)~iu', $text, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$text];

        $html = '';
        foreach ($parts as $i => $part) {
            if ($i % 2 === 0) {
                $html .= self::escape($part);
                continue;
            }

            $trail = '';
            while ($part !== '' && mb_strpos(self::TRAILING, mb_substr($part, -1)) !== false) {
                $trail = mb_substr($part, -1).$trail;
                $part = mb_substr($part, 0, -1);
            }
            $safe = self::escape($part);
            $html .= '<a href="'.$safe.'" style="color:#0369a1;">'.$safe.'</a>'.self::escape($trail);
        }

        return nl2br($html, false);
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
