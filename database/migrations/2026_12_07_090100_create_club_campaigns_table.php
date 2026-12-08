<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ایمیل‌هایی که ادمین از پنل برای اعضای تأییدشده‌ی باشگاه می‌فرسته
        Schema::create('club_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('subject', 150);
            $table->text('body');
            $table->string('status', 10)->default('queued'); // queued | sending | sent | failed
            $table->unsignedInteger('recipients_count')->default(0); // تعداد اعضای تأییدشده موقع ثبت
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('club_campaigns');
    }
};
