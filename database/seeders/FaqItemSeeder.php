<?php

namespace Database\Seeders;

use App\Models\FaqItem;
use Illuminate\Database\Seeder;

/**
 * نُه سؤال اولیه‌ی سایت (که قبلاً توی فایل‌های ترجمه‌ی فرانت ثابت بودن) رو وارد دیتابیس می‌کنه.
 * اجرا: php artisan db:seed --class=FaqItemSeeder
 * اگه از قبل سؤالی توی دیتابیس باشه کاری نمی‌کنه، پس اجرای دوباره ویرایش‌های ادمین رو خراب نمی‌کنه.
 */
class FaqItemSeeder extends Seeder
{
    public function run(): void
    {
        if (FaqItem::query()->exists()) {
            return;
        }

        $items = json_decode(file_get_contents(database_path('seeders/data/faq-items.json')), true, 512, JSON_THROW_ON_ERROR);

        foreach ($items as $position => $data) {
            $item = FaqItem::create(['sort_order' => $position + 1, 'is_published' => true]);

            foreach ($data['translations'] as $locale => $t) {
                $item->translations()->create([
                    'locale' => $locale,
                    'question' => $t['question'],
                    'answer' => $t['answer'],
                ]);
            }
        }
    }
}