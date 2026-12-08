<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // هر تلاش پرداخت اشتراک یک ردیف؛ اشتراک فقط بعد از تأیید بانک (status = paid) فعال می‌شه
        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20); // zarinpal | idpay
            $table->string('period', 10); // monthly | yearly
            $table->unsignedBigInteger('amount'); // تومان
            $table->string('status', 10)->default('pending'); // pending | paid | failed
            $table->string('authority', 100)->nullable(); // شناسه‌ی تراکنش نزد درگاه (Authority زرین‌پال / id آی‌دی‌پی)
            $table->string('ref_id', 100)->nullable(); // کد پیگیری بانک بعد از تأیید
            $table->string('error', 250)->nullable();
            $table->string('return_path', 80)->default('/pricing'); // صفحه‌ای از سایت که بعد از پرداخت کاربر بهش برمی‌گرده
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['provider', 'authority']);
            $table->index('status');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
