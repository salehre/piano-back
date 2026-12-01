<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // نقش کاربر: user (عادی) | support (پشتیبان) | admin (ادمین). همه‌ی کاربرهای فعلی می‌شن user.
        Schema::table('users', function (Blueprint $table) {
            $table->string('status', 20)->default('user')->after('password');
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['status']);
            $table->dropColumn('status');
        });
    }
};