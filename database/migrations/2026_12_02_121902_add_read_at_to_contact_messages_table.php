<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // null = هنوز توی پنل ادمین خونده نشده (پیام‌های قبلی هم نخونده حساب می‌شن)
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->timestamp('read_at')->nullable();
            $table->index('read_at');
        });
    }

    public function down(): void
    {
        Schema::table('contact_messages', function (Blueprint $table) {
            $table->dropIndex(['read_at']);
            $table->dropColumn('read_at');
        });
    }
};