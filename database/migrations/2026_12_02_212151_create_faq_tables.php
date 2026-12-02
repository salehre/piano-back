<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('faq_items', function (Blueprint $table) {
            $table->id();
            // ترتیب نمایش توی سایت (۱ = اول)
            $table->unsignedSmallInteger('sort_order')->index();
            // false = پنهان (توی سایت نشون داده نمی‌شه)
            $table->boolean('is_published')->default(true);
            $table->timestamps();
        });

        // هر سؤال برای هر زبان (fa, en, ar, tr) حداکثر یک ترجمه داره؛ زبان بدون ترجمه توی سایت نشون داده نمی‌شه
        Schema::create('faq_item_translations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('faq_item_id')->constrained('faq_items')->cascadeOnDelete();
            $table->string('locale', 2);
            $table->string('question', 300);
            $table->text('answer');
            $table->unique(['faq_item_id', 'locale']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faq_item_translations');
        Schema::dropIfExists('faq_items');
    }
};