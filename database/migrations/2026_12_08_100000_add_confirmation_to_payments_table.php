<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // تأیید/رد دستی ادمین (مثلاً وقتی کاربر پرداخت کرده ولی برگشت از بانک به سرور نرسیده)
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('reviewed_by')->nullable()->after('error')->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable()->after('reviewed_by');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reviewed_by');
            $table->dropColumn('reviewed_at');
        });
    }
};
