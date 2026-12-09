<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // درس‌های مسیر یادگیری که ادمین از پنل مدیریت می‌کنه. مرحله‌ها (متن چهارزبانه، نت‌ها، آزمون) داخل یک ستون JSON ذخیره می‌شن
        Schema::create('catalog_lessons', function (Blueprint $table) {
            $table->id();
            // slug = شناسه‌ی قدیمی درس‌های داخلی سایت (keys، sharps، ...)؛ همون شناسه می‌مونه تا پیشرفت و ستاره‌ی کاربرها گم نشه
            $table->string('slug', 60)->nullable()->unique();
            $table->json('titles');
            $table->json('descs');
            $table->json('steps');
            $table->boolean('is_published')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_published', 'sort_order']);
        });

        $lessons = json_decode((string) file_get_contents(database_path('data/builtin_lessons.json')), true, flags: JSON_THROW_ON_ERROR);
        $now = now();
        foreach ($lessons as $position => $l) {
            DB::table('catalog_lessons')->insert([
                'slug' => $l['slug'],
                'titles' => json_encode($l['titles'], JSON_UNESCAPED_UNICODE),
                'descs' => json_encode($l['descs'], JSON_UNESCAPED_UNICODE),
                'steps' => json_encode($l['steps'], JSON_UNESCAPED_UNICODE),
                'is_published' => true,
                'sort_order' => $position + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_lessons');
    }
};
