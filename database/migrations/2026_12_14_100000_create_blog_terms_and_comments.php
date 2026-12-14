<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** دسته‌بندی‌هایی که تا حالا ثابت توی کد بودن (blog_posts.tag) و حالا از پنل قابل مدیریت‌اند: اسلاگ → نام به هر زبان */
    private const CATEGORIES = [
        'beginners' => ['fa' => 'مبتدی‌ها', 'en' => 'Beginners', 'ar' => 'للمبتدئين', 'tr' => 'Yeni başlayanlar'],
        'guides' => ['fa' => 'راهنماها', 'en' => 'Guides', 'ar' => 'أدلة', 'tr' => 'Rehberler'],
        'tips' => ['fa' => 'نکته‌ها', 'en' => 'Tips', 'ar' => 'نصائح', 'tr' => 'İpuçları'],
        'practice' => ['fa' => 'تمرین', 'en' => 'Practice', 'ar' => 'التدريب', 'tr' => 'Pratik'],
    ];

    public function up(): void
    {
        // دسته‌بندی (kind = category؛ هر مقاله یکی، اسلاگش توی blog_posts.tag) و برچسب (kind = tag؛ هر مقاله چند تا)
        Schema::create('blog_terms', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10); // category | tag
            $table->string('slug', 40); // دسته‌بندی حداکثر ۲۰ نویسه (ستون blog_posts.tag)
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['kind', 'slug']);
        });

        // نام هر دسته‌بندی/برچسب به هر زبان؛ زبان بدون نام، با زبان جایگزین (یا اسلاگ) نشون داده می‌شه
        Schema::create('blog_term_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_term_id')->constrained('blog_terms')->cascadeOnDelete();
            $table->string('locale', 2);
            $table->string('name', 60);
            $table->unique(['blog_term_id', 'locale']);
        });

        Schema::create('blog_post_term', function (Blueprint $table) {
            $table->foreignId('blog_post_id')->constrained('blog_posts')->cascadeOnDelete();
            $table->foreignId('blog_term_id')->constrained('blog_terms')->cascadeOnDelete();
            $table->primary(['blog_post_id', 'blog_term_id']);
        });

        Schema::table('blog_posts', function (Blueprint $table) {
            $table->boolean('comments_enabled')->default(true)->after('read_minutes');
        });

        // کامنت کاربرهای واردشده؛ تا ادمین تأیید نکنه (approved) توی سایت نشون داده نمی‌شه
        Schema::create('blog_comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('blog_post_id')->constrained('blog_posts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('body');
            $table->string('status', 10)->default('pending'); // pending | approved | rejected
            $table->timestamps();
            $table->index(['blog_post_id', 'status']);
            $table->index(['status', 'created_at']);
        });

        $now = now();
        $order = 0;
        foreach (self::CATEGORIES as $slug => $names) {
            $id = DB::table('blog_terms')->insertGetId(['kind' => 'category', 'slug' => $slug, 'sort_order' => $order++, 'created_at' => $now, 'updated_at' => $now]);
            foreach ($names as $locale => $name) {
                DB::table('blog_term_translations')->insert(['blog_term_id' => $id, 'locale' => $locale, 'name' => $name]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_comments');
        Schema::table('blog_posts', function (Blueprint $table) {
            $table->dropColumn('comments_enabled');
        });
        Schema::dropIfExists('blog_post_term');
        Schema::dropIfExists('blog_term_translations');
        Schema::dropIfExists('blog_terms');
    }
};
