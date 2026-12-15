<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // مسدود کردن حساب از پنل ادمین: کاربر مسدودشده نمی‌تونه وارد بشه و نشست‌های بازش بسته می‌شه.
        // دلیل فقط برای ادمین‌هاست و به کاربر نشون داده نمی‌شه.
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('blocked_at')->nullable()->after('status');
            $table->string('blocked_reason', 200)->nullable()->after('blocked_at');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['blocked_at', 'blocked_reason']);
        });
    }
};
