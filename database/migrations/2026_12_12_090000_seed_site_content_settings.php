<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** ردیف‌هایی که این مایگریشن می‌سازه (اطلاعات تماس + متن سه صفحه) */
    private const NAMES = ['site', 'page.terms', 'page.privacy', 'page.about'];

    public function up(): void
    {
        // متن فعلی سایت (اطلاعات تماس و قوانین/حریم خصوصی/درباره‌ی ما به ۴ زبان) رو توی جدول settings می‌ذاره،
        // تا ادمین از پنل همون متن رو ببینه و ویرایش کنه. ردیفی که از قبل هست (مثلاً ادمین عوضش کرده) دست نمی‌خوره.
        $data = json_decode((string) file_get_contents(database_path('data/site_content.json')), true);
        if (! is_array($data) || ! is_array($data['site'] ?? null) || ! is_array($data['pages'] ?? null)) {
            throw new RuntimeException('database/data/site_content.json is missing or invalid.');
        }

        $rows = ['site' => $data['site']];
        foreach ($data['pages'] as $page => $content) {
            $rows['page.'.$page] = $content;
        }

        $now = now();
        foreach ($rows as $name => $value) {
            DB::table('settings')->insertOrIgnore([
                'name' => $name,
                'value' => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('name', self::NAMES)->delete();
    }
};
