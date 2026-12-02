<?php

namespace Database\Seeders;

use App\Models\BlogPost;
use Illuminate\Database\Seeder;

/**
 * چهار مقاله‌ی اولیه‌ی سایت (که قبلاً توی کد فرانت ثابت بودن) رو وارد دیتابیس می‌کنه.
 * اجرا: php artisan db:seed --class=BlogPostSeeder
 * اگه اسلاگ از قبل وجود داشته باشه رد می‌شه، پس اجرای دوباره ویرایش‌های ادمین رو خراب نمی‌کنه.
 */
class BlogPostSeeder extends Seeder
{
    public function run(): void
    {
        $posts = json_decode(file_get_contents(database_path('seeders/data/blog-posts.json')), true, 512, JSON_THROW_ON_ERROR);

        foreach ($posts as $data) {
            if (BlogPost::where('slug', $data['slug'])->exists()) {
                continue;
            }

            $post = BlogPost::create([
                'slug' => $data['slug'],
                'tag' => $data['tag'],
                'image' => $data['image'],
                'read_minutes' => $data['readMinutes'],
                'published_at' => $data['publishedAt'],
            ]);

            foreach ($data['translations'] as $locale => $t) {
                $post->translations()->create([
                    'locale' => $locale,
                    'title' => $t['title'],
                    'excerpt' => $t['excerpt'],
                    'content' => $t['content'],
                ]);
            }
        }
    }
}