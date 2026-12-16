<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // لاگ فعالیت ادمین‌ها: چه کسی، چه عملیاتی (متد + کد مسیر)، روی کدوم مورد (پارامترهای مسیر) و کی.
        // بدنه‌ی درخواست ذخیره نمی‌شه. لاگ‌های قدیمی‌تر از AdminLogRules::RETENTION_DAYS خودکار پاک می‌شن.
        Schema::create('admin_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('method', 6);
            $table->string('action', 100);
            $table->string('params', 300)->nullable(); // JSON: {"id": "12"}
            $table->unsignedSmallInteger('status');
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index('created_at');
            $table->index(['user_id', 'created_at']);
            $table->index('action');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_logs');
    }
};
