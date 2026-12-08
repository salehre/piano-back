<?php

namespace App\Providers;

use App\Support\AuthRules;
use App\Support\GatewaySettings;
use App\Support\Sms\KavenegarSmsSender;
use App\Support\Sms\LogSmsSender;
use App\Support\Sms\SmsIrSender;
use App\Support\Sms\SmsSender;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Throwable;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // فرستنده‌ی پیامک: اگه تنظیمات از پنل (درگاه‌ها ← درگاه پیامکی) ذخیره شده باشه همون (sms.ir یا لاگ)،
        // وگرنه مثل قبل از SMS_DRIVER فایل .env: log (توسعه) | kavenegar
        $this->app->bind(SmsSender::class, function () {
            try {
                if (GatewaySettings::smsSavedFromPanel()) {
                    $sms = GatewaySettings::sms();

                    return $sms['provider'] === 'smsir'
                        ? new SmsIrSender($sms['apiKey'], $sms['templateId'], $sms['parameterName'])
                        : new LogSmsSender;
                }
            } catch (Throwable) {
                // دیتابیس در دسترس نیست (مثلاً قبل از migrate)؛ به تنظیمات .env برمی‌گردیم
            }

            return match (config('services.sms.driver')) {
                'kavenegar' => new KavenegarSmsSender(
                    (string) config('services.sms.kavenegar.key'),
                    (string) config('services.sms.kavenegar.template'),
                ),
                default => new LogSmsSender,
            };
        });
    }

    public function boot(): void
    {
        // ورود: ۵ تلاش در دقیقه برای هر (شماره + IP) و سقف کلی ۳۰ در دقیقه برای هر IP
        RateLimiter::for('auth-login', fn (Request $request) => [
            Limit::perMinute(5)->by(AuthRules::normalizePhone(AuthRules::asString($request->input('phone'))).'|'.$request->ip()),
            Limit::perMinute(30)->by((string) $request->ip()),
        ]);

        // lookup می‌گه شماره حساب داره یا نه؛ برای جلوگیری از پیمایش انبوه شماره‌ها محدودش می‌کنیم
        RateLimiter::for('auth-lookup', fn (Request $request) => [
            Limit::perMinute(10)->by((string) $request->ip()),
            Limit::perHour(60)->by('lookup-hour|'.$request->ip()),
        ]);

        // درخواست کد پیامکی: ۵ بار در ساعت برای هر شماره و ۱۰ بار در ساعت برای هر IP (هزینه‌ی پیامک)
        RateLimiter::for('auth-forgot', fn (Request $request) => [
            Limit::perHour(5)->by('forgot|'.AuthRules::normalizePhone(AuthRules::asString($request->input('phone')))),
            Limit::perHour(10)->by('forgot-ip|'.$request->ip()),
        ]);

        // تأیید کد و رمز جدید؛ حدس‌های اشتباه هر کد جداگانه (۵ بار) محدود می‌شن، این سقف کلیه
        RateLimiter::for('auth-reset', fn (Request $request) => Limit::perMinute(10)->by((string) $request->ip()));

        // فرم‌های عمومی: عضویت در باشگاه ۱۰ بار و پیام تماس ۵ بار در ساعت برای هر IP
        RateLimiter::for('club-join', fn (Request $request) => Limit::perHour(10)->by((string) $request->ip()));
        RateLimiter::for('contact', fn (Request $request) => Limit::perHour(5)->by((string) $request->ip()));

        // آپلود ضبط (فایل صدا حجیمه): ۱۰ بار در دقیقه برای هر کاربر
        RateLimiter::for('recordings-upload', fn (Request $request) => Limit::perMinute(10)->by((string) ($request->user()?->id ?? $request->ip())));

        RateLimiter::for('auth-register', fn (Request $request) => Limit::perHour(10)->by((string) $request->ip()));

        // داده‌ی کاربر وارد‌شده (امتیاز، علاقه‌مندی، آهنگ‌ها): ۳۰۰ درخواست در دقیقه برای هر کاربر
        RateLimiter::for('user-data', fn (Request $request) => Limit::perMinute(300)->by((string) ($request->user()?->id ?? $request->ip())));
    }
}
