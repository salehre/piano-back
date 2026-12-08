<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // تنظیمات قابل‌ویرایش از پنل ادمین؛ هر گروه یک ردیف (مثلاً name = 'plan') با مقدار JSON
        Schema::create('settings', function (Blueprint $table) {
            $table->string('name', 100)->primary();
            $table->json('value');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
    }
};
