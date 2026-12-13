<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // کد تخفیف خرید اشتراک؛ ادمین از پنل می‌سازه. مبلغ تخفیف موقع پرداخت محاسبه و توی خود پرداخت ثبت می‌شه
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 30)->unique(); // همیشه حروف بزرگ: A-Z 0-9 _ -
            $table->string('type', 10); // percent | fixed
            $table->unsignedInteger('value'); // درصد (۱ تا ۹۹) یا مبلغ ثابت به تومان
            $table->string('period', 10)->default('any'); // any | monthly | yearly
            $table->unsignedInteger('max_uses')->nullable(); // کل دفعات استفاده؛ null = نامحدود
            $table->unsignedInteger('per_user')->default(1); // هر کاربر چند بار
            $table->date('starts_on')->nullable();
            $table->date('expires_on')->nullable(); // تا پایان همین روز معتبره
            $table->boolean('is_active')->default(true);
            $table->string('note', 200)->nullable(); // یادداشت داخلی ادمین
            $table->timestamps();
        });

        // کد تخفیفِ استفاده‌شده و مبلغ قبل از تخفیف؛ amount همیشه همون مبلغی‌ه که از بانک خواسته شده
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('coupon_id')->nullable()->after('amount')->constrained('coupons')->nullOnDelete();
            $table->string('coupon_code', 30)->nullable()->after('coupon_id'); // کپی کد؛ با حذف کوپن هم می‌مونه
            $table->unsignedBigInteger('original_amount')->nullable()->after('coupon_code');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('coupon_id');
            $table->dropColumn(['coupon_code', 'original_amount']);
        });
        Schema::dropIfExists('coupons');
    }
};
