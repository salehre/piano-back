<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('blog_posts', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 120)->unique();
            $table->string('tag', 20);
            // اگه '/' داشته باشه مسیر عکس استاتیک سایت (مثل images/blog/1.webp)؛ وگرنه نام فایل آپلودشده توی storage/app/private/blog
            $table->string('image', 200)->nullable();
            $table->unsignedTinyInteger('read_minutes')->default(3);
            // null = پیش‌نویس. تاریخ امروز یا گذشته = منتشرشده. تاریخ آینده = زمان‌بندی‌شده
            $table->date('published_at')->nullable()->index();
            $table->timestamps();
        });

        // هر مقاله برای هر زبان (fa, en, ar, tr) حداکثر یک ترجمه داره؛ زبان بدون ترجمه توی سایت نشون داده نمی‌شه
        Schema::create('blog_post_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_post_id')->constrained('blog_posts')->cascadeOnDelete();
            $table->string('locale', 2);
            $table->string('title', 160);
            $table->string('excerpt', 400);
            // آرایه‌ای از بلوک‌ها: {type: p|h2, text} یا {type: ul, items: []}
            $table->json('content');
            $table->unique(['blog_post_id', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_post_translations');
        Schema::dropIfExists('blog_posts');
    }
};