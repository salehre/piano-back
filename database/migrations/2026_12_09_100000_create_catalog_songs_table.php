<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // آهنگ‌های تمرین که ادمین از پنل می‌سازه (کنار آهنگ‌های داخل خود سایت). نت‌ها با همون نوشتاری که سایت می‌خونه ذخیره می‌شن
        Schema::create('catalog_songs', function (Blueprint $table) {
            $table->id();
            $table->json('titles');
            $table->string('composer', 100)->default('');
            $table->unsignedTinyInteger('level')->default(1);
            $table->string('category', 20)->default('kids');
            $table->unsignedSmallInteger('bpm')->default(100);
            $table->unsignedTinyInteger('beats_per_bar')->default(4);
            $table->float('pickup')->default(0);
            $table->text('right_track')->nullable();
            $table->text('left_track')->nullable();
            $table->boolean('is_published')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['is_published', 'sort_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_songs');
    }
};
