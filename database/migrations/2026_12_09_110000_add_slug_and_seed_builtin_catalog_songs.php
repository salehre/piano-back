<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // slug = شناسه‌ی قدیمی آهنگ‌های داخلی سایت (twinkle، ode، ...)؛ همون شناسه می‌مونه تا علاقه‌مندی‌ها، امتیازها و پیشرفت کاربرها گم نشن
        Schema::table('catalog_songs', function (Blueprint $table) {
            $table->string('slug', 100)->nullable()->unique()->after('id');
        });

        $songs = json_decode((string) file_get_contents(database_path('data/builtin_songs.json')), true, flags: JSON_THROW_ON_ERROR);

        // آهنگ‌های داخلی اول فهرست می‌شن؛ آهنگ‌هایی که ادمین قبلاً ساخته بعد از اون‌ها می‌رن
        DB::table('catalog_songs')->increment('sort_order', count($songs));

        $now = now();
        foreach ($songs as $position => $s) {
            DB::table('catalog_songs')->insertOrIgnore([
                'slug' => $s['slug'],
                'titles' => json_encode($s['titles'], JSON_UNESCAPED_UNICODE),
                'composer' => $s['composer'],
                'level' => $s['level'],
                'category' => $s['category'],
                'bpm' => $s['bpm'],
                'beats_per_bar' => $s['beatsPerBar'],
                'pickup' => $s['pickup'],
                'right_track' => $s['right'] === '' ? null : $s['right'],
                'left_track' => $s['left'] === '' ? null : $s['left'],
                'is_published' => true,
                'sort_order' => $position + 1,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('catalog_songs')->whereNotNull('slug')->delete();
        Schema::table('catalog_songs', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }
};
