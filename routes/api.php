<?php

use App\Http\Controllers\Admin\BlogPostController;
use App\Http\Controllers\Admin\BlogTermController;
use App\Http\Controllers\Admin\BlogCommentController;
use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\AdminLogController;
use App\Http\Controllers\Admin\CatalogLessonController;
use App\Http\Controllers\Admin\CatalogSongController;
use App\Http\Controllers\Admin\ClubCampaignController;
use App\Http\Controllers\Admin\ClubMemberController;
use App\Http\Controllers\Admin\ContactMessageController;
use App\Http\Controllers\Admin\CouponController as AdminCouponController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\FaqItemController;
use App\Http\Controllers\Admin\GameplayController;
use App\Http\Controllers\Admin\MessageTemplateController;
use App\Http\Controllers\Admin\MaintenanceController;
use App\Http\Controllers\Admin\PaymentController as AdminPaymentController;
use App\Http\Controllers\Admin\PaymentGatewayController;
use App\Http\Controllers\Admin\PlanSettingsController;
use App\Http\Controllers\Admin\SitePageController;
use App\Http\Controllers\Admin\SiteSettingsController;
use App\Http\Controllers\Admin\StaffController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Admin\SmsGatewayController;
use App\Http\Controllers\Admin\SubscriptionController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserModerationController;
use App\Http\Controllers\Admin\UserSubscriptionController;
use App\Http\Controllers\Api\BlogController;
use App\Http\Controllers\Api\BlogCommentController as PublicBlogCommentController;
use App\Http\Controllers\Api\ClubController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\CouponController;
use App\Http\Controllers\Api\FaqController;
use App\Http\Controllers\Api\GameplayController as PublicGameplayController;
use App\Http\Controllers\Api\FavoriteController;
use App\Http\Controllers\Api\LearningController;
use App\Http\Controllers\Api\LibraryController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\PracticeController;
use App\Http\Controllers\Api\ProgressController;
use App\Http\Controllers\Api\RecordingController;
use App\Http\Controllers\Api\SiteController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\AvatarController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\ProfileController;
use Illuminate\Support\Facades\Route;

// همه‌ی مسیرها زیر /api هستن. ترتیب فراخوانی فرانت: GET /sanctum/csrf-cookie (یک بار) و بعد بقیه با هدر X-XSRF-TOKEN

Route::prefix('auth')->group(function () {
    Route::get('me', [AuthController::class, 'me']);
    Route::post('lookup', [AuthController::class, 'lookup'])->middleware('throttle:auth-lookup');
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:auth-register');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:auth-login');
    Route::post('logout', [AuthController::class, 'logout']);

    // بازیابی رمز با کد پیامکی (با موفقیت، مالکیت شماره هم تأیید می‌شه)
    Route::post('password/forgot', [PasswordResetController::class, 'forgot'])->middleware('throttle:auth-forgot');
    Route::post('password/reset', [PasswordResetController::class, 'reset'])->middleware('throttle:auth-reset');

    Route::put('profile', [ProfileController::class, 'update'])->middleware('auth:sanctum');
});

// عمومی (بدون ورود): عضویت در باشگاه و فرم تماس
Route::post('club/join', [ClubController::class, 'join'])->middleware('throttle:club-join');
Route::get('club/confirm/{id}/{signature}', [ClubController::class, 'confirm'])
    ->where(['id' => '\d+', 'signature' => '[a-f0-9]{64}'])->middleware('throttle:30,1');
Route::get('club/unsubscribe/{id}/{signature}', [ClubController::class, 'unsubscribe'])
    ->where(['id' => '\d+', 'signature' => '[a-f0-9]{64}'])->middleware('throttle:30,1');

Route::post('contact', [ContactController::class, 'store'])->middleware('throttle:contact');

// سؤال‌های متداول عمومی (بدون ورود)
Route::get('faq', [FaqController::class, 'index'])->middleware('throttle:600,1');
Route::get('catalog/songs', [\App\Http\Controllers\Api\CatalogController::class, 'songs'])->middleware('throttle:600,1');
Route::get('catalog/lessons', [\App\Http\Controllers\Api\CatalogController::class, 'lessons'])->middleware('throttle:600,1');

// تنظیمات عمومی پلن (روزهای دوره‌ی آزمایشی و سقف ضبط‌ها)؛ ادمین از پنل عوضشون می‌کنه
Route::get('plan/config', [PlanController::class, 'config'])->middleware('throttle:600,1');

// اطلاعات تماس سایت و متن صفحه‌های قوانین، حریم خصوصی و درباره‌ی ما؛ ادمین از پنل عوضشون می‌کنه
Route::get('site/config', [SiteController::class, 'config'])->middleware('throttle:600,1');
Route::get('site/announcement', [SiteController::class, 'announcement'])->middleware('throttle:600,1');
// اعداد تمرین و بازی‌وارسازی (از پنل ادمین)؛ سایت موقع بارگذاری می‌خونه
Route::get('learning/config', [PublicGameplayController::class, 'config'])->middleware('throttle:600,1');
Route::get('site/maintenance', [SiteController::class, 'maintenance'])->middleware('throttle:600,1');
Route::get('pages/{page}', [SiteController::class, 'page'])->where('page', 'terms|privacy|about')->middleware('throttle:600,1');

// برگشت کاربر از درگاه بانک (زرین‌پال با GET، آی‌دی‌پی با POST)؛ بدون ورود، اعتبار با تأیید نهایی بانک
Route::match(['get', 'post'], 'payments/callback/{provider}', [PaymentController::class, 'callback'])->middleware('throttle:60,1');

// داده‌ی کاربر وارد‌شده
Route::middleware(['auth:sanctum', 'throttle:user-data'])->group(function () {
    // امتیاز آهنگ‌ها
    Route::get('profile/avatar', [AvatarController::class, 'show']);
    Route::get('progress/scores', [ProgressController::class, 'index']);
    Route::put('progress/scores', [ProgressController::class, 'store']);
    Route::post('progress/scores/merge', [ProgressController::class, 'merge']);

    // علاقه‌مندی‌ها
    Route::get('favorites', [FavoriteController::class, 'index']);
    Route::patch('favorites', [FavoriteController::class, 'update']);

    // ضبط‌ها (رویدادها + صدای WAV)
    Route::get('recordings', [RecordingController::class, 'index']);
    Route::post('recordings', [RecordingController::class, 'store'])->middleware('throttle:recordings-upload');
    Route::get('recordings/{id}', [RecordingController::class, 'show'])->where('id', '[A-Za-z0-9-]{1,64}');
    Route::get('recordings/{id}/audio', [RecordingController::class, 'audio'])->where('id', '[A-Za-z0-9-]{1,64}');
    Route::patch('recordings/{id}', [RecordingController::class, 'rename'])->where('id', '[A-Za-z0-9-]{1,64}');
    Route::delete('recordings/{id}', [RecordingController::class, 'destroy'])->where('id', '[A-Za-z0-9-]{1,64}');

    // پلن (رایگان / پریمیوم) و دوره‌ی آزمایشی
    Route::get('plan', [PlanController::class, 'show']);
    Route::post('plan/trial', [PlanController::class, 'startTrial']);
    // نظر روی مقاله‌ی بلاگ (کاربر واردشده)؛ نظر عادی می‌ره توی صف تأیید ادمین
    Route::post('blog/{slug}/comments', [PublicBlogCommentController::class, 'store'])->middleware('throttle:5,1');

    Route::post('plan/coupon', [CouponController::class, 'check'])->middleware('throttle:20,1');
    Route::post('plan/checkout', [PaymentController::class, 'checkout'])->middleware('throttle:10,1');

    // مسیر یادگیری و تمرین گوش
    Route::get('learning', [LearningController::class, 'index']);
    Route::put('learning/lessons/{lessonId}', [LearningController::class, 'completeLesson'])->where('lessonId', '[A-Za-z0-9_\-]{1,60}');
    Route::post('learning/ear-rounds', [LearningController::class, 'earRound']);
    Route::post('learning/merge', [LearningController::class, 'merge']);

    // تمرین روزانه (زمان هر روز، XP، هدف، نشان‌ها، شمارنده‌ها، یادآور)
    Route::get('practice', [PracticeController::class, 'index']);
    Route::put('practice/days/{day}', [PracticeController::class, 'storeDay'])->where('day', '\d{4}-\d{2}-\d{2}');
    Route::put('practice/meta', [PracticeController::class, 'storeMeta']);
    Route::post('practice/merge', [PracticeController::class, 'merge']);

    // آهنگ‌های واردشده
    Route::get('library/songs', [LibraryController::class, 'index']);
    Route::put('library/songs/{songId}', [LibraryController::class, 'upsert'])->where('songId', '[A-Za-z0-9_\-]{1,100}');
    Route::delete('library/songs/{songId}', [LibraryController::class, 'destroy'])->where('songId', '[A-Za-z0-9_\-]{1,100}');
});

// بلاگ عمومی (بدون ورود). ترتیب مهمه: مسیرهای ثابت قبل از {slug}
Route::prefix('blog')->middleware('throttle:600,1')->group(function () {
    Route::get('/', [BlogController::class, 'index']);
    Route::get('terms', [BlogController::class, 'terms']);
    Route::get('sitemap', [BlogController::class, 'sitemap']);
    Route::get('images/{file}', [BlogController::class, 'image']);
    Route::get('{slug}/comments', [PublicBlogCommentController::class, 'index']);
    Route::get('{slug}', [BlogController::class, 'show']);
});

// پنل ادمین (/api/admin/*): فقط کاربر وارد‌شده با نقش admin یا support (ستون users.status).
// مسیری که فقط ادمین باید ببینه (نه پشتیبان) داخل بلوک Route::middleware('status:admin') پایین هست.
// دقت: بلوک status:admin باید داخل همین گروه باشه، وگرنه پیشوند admin و auth:sanctum رو از دست می‌ده.
Route::prefix('admin')->middleware(['auth:sanctum', 'status:admin,support', 'throttle:user-data', \App\Http\Middleware\LogAdminActions::class])->group(function () {
    Route::get('stats', [DashboardController::class, 'stats']);
    Route::get('users', [UserController::class, 'index']);
    Route::get('users/{id}', [UserController::class, 'show'])->whereNumber('id');
    Route::get('users/{id}/avatar', [UserController::class, 'avatar'])->whereNumber('id');
    Route::get('users/{id}/activity', [UserModerationController::class, 'activity'])->whereNumber('id');
    Route::get('contact-messages', [ContactMessageController::class, 'index']);
    Route::post('contact-messages/mark-all-read', [ContactMessageController::class, 'markAllRead']);
    Route::get('contact-messages/{id}', [ContactMessageController::class, 'show'])->whereNumber('id');
    Route::patch('contact-messages/{id}', [ContactMessageController::class, 'update'])->whereNumber('id');
    Route::get('club-members', [ClubMemberController::class, 'index']);
    Route::get('subscriptions', [SubscriptionController::class, 'index']);

    // فقط ادمین (پشتیبان فقط می‌بینه)
    Route::middleware('status:admin')->group(function () {
        Route::patch('users/{id}', [UserController::class, 'update'])->whereNumber('id');
        Route::delete('users/{id}', [UserController::class, 'destroy'])->whereNumber('id');
        Route::delete('users/{id}/avatar', [UserController::class, 'removeAvatar'])->whereNumber('id');

        // مدیریت کاربر: مسدود/آزاد کردن، خروج از همه‌ی دستگاه‌ها، پاک کردن پیشرفت، ضبط‌ها
        Route::post('users/{id}/block', [UserModerationController::class, 'block'])->whereNumber('id');
        Route::post('users/{id}/unblock', [UserModerationController::class, 'unblock'])->whereNumber('id');
        Route::post('users/{id}/logout', [UserModerationController::class, 'logoutEverywhere'])->whereNumber('id');
        Route::post('users/{id}/reset-progress', [UserModerationController::class, 'resetProgress'])->whereNumber('id');
        Route::get('users/{id}/recordings', [UserModerationController::class, 'recordings'])->whereNumber('id');
        Route::get('users/{id}/recordings/{recId}/audio', [UserModerationController::class, 'recordingAudio'])->whereNumber('id')->where('recId', '[A-Za-z0-9-]{1,64}');
        Route::delete('users/{id}/recordings/{recId}', [UserModerationController::class, 'destroyRecording'])->whereNumber('id')->where('recId', '[A-Za-z0-9-]{1,64}');
        Route::put('users/{id}/subscription', [UserSubscriptionController::class, 'grant'])->whereNumber('id');
        Route::delete('users/{id}/subscription', [UserSubscriptionController::class, 'revoke'])->whereNumber('id');

        // آمار بازدید سایت از Umami
        Route::get('analytics', [\App\Http\Controllers\Admin\AnalyticsController::class, 'overview'])->middleware('throttle:60,1');
        Route::get('analytics/settings', [\App\Http\Controllers\Admin\AnalyticsController::class, 'settings']);
        Route::put('analytics/settings', [\App\Http\Controllers\Admin\AnalyticsController::class, 'update']);
        Route::post('analytics/test', [\App\Http\Controllers\Admin\AnalyticsController::class, 'test'])->middleware('throttle:10,1');

        Route::get('settings/plan', [PlanSettingsController::class, 'show']);
        Route::put('settings/plan', [PlanSettingsController::class, 'update']);

        // اطلاعات تماس و شبکه‌های اجتماعی سایت، و متن صفحه‌های قوانین / حریم خصوصی / درباره‌ی ما
        // متن ایمیل‌ها و صفحه‌های باشگاه (تأیید عضویت، پایین ایمیل کمپین، پیام‌های لینک تأیید/لغو)
        Route::get('messages', [MessageTemplateController::class, 'show']);
        Route::put('messages', [MessageTemplateController::class, 'update']);
        Route::post('messages/test', [MessageTemplateController::class, 'test'])->middleware('throttle:10,1');

        // بنر اعلان سراسری، حالت تعمیر و لاگ فعالیت ادمین‌ها
        Route::get('settings/announcement', [AnnouncementController::class, 'show']);
        Route::put('settings/announcement', [AnnouncementController::class, 'update']);
        Route::get('settings/maintenance', [MaintenanceController::class, 'show']);
        Route::put('settings/maintenance', [MaintenanceController::class, 'update']);
        Route::get('settings/gameplay', [GameplayController::class, 'show']);
        Route::put('settings/gameplay', [GameplayController::class, 'update']);
        Route::get('logs', [AdminLogController::class, 'index']);

        // کارکنان (ادمین/پشتیبان) و ابزارهای سیستمی (وضعیت سرور، کش، کارهای ناموفق صف)
        Route::get('staff', [StaffController::class, 'index']);
        Route::post('staff', [StaffController::class, 'store'])->middleware('throttle:20,1');
        Route::delete('staff/{id}', [StaffController::class, 'destroy'])->whereNumber('id');
        Route::get('system', [SystemController::class, 'info']);
        Route::post('system/clear-cache', [SystemController::class, 'clearCache'])->middleware('throttle:10,1');
        Route::get('system/failed-jobs', [SystemController::class, 'failedJobs']);
        Route::post('system/failed-jobs/retry-all', [SystemController::class, 'retryAll'])->middleware('throttle:10,1');
        Route::post('system/failed-jobs/{uuid}/retry', [SystemController::class, 'retry'])->where('uuid', '[0-9a-fA-F-]{36}')->middleware('throttle:20,1');
        Route::delete('system/failed-jobs/{uuid}', [SystemController::class, 'forget'])->where('uuid', '[0-9a-fA-F-]{36}');
        Route::delete('system/failed-jobs', [SystemController::class, 'flush']);

        Route::get('settings/site', [SiteSettingsController::class, 'show']);
        Route::put('settings/site', [SiteSettingsController::class, 'update']);
        Route::get('site-pages/{page}', [SitePageController::class, 'show']);
        Route::put('site-pages/{page}', [SitePageController::class, 'update']);

        // درگاه‌ها: بانکی (زرین‌پال/آی‌دی‌پی) و پیامکی (sms.ir)
        Route::get('gateways/payment', [PaymentGatewayController::class, 'show']);
        Route::put('gateways/payment', [PaymentGatewayController::class, 'update']);
        Route::get('payments', [AdminPaymentController::class, 'index']);
        Route::post('payments/{id}/confirm', [AdminPaymentController::class, 'confirm'])->whereNumber('id')->middleware('throttle:30,1');
        Route::post('payments/{id}/reject', [AdminPaymentController::class, 'reject'])->whereNumber('id')->middleware('throttle:30,1');

        // کدهای تخفیف خرید اشتراک
        Route::get('coupons', [AdminCouponController::class, 'index']);
        Route::post('coupons', [AdminCouponController::class, 'store']);
        Route::get('coupons/{id}', [AdminCouponController::class, 'show'])->whereNumber('id');
        Route::put('coupons/{id}', [AdminCouponController::class, 'update'])->whereNumber('id');
        Route::delete('coupons/{id}', [AdminCouponController::class, 'destroy'])->whereNumber('id');
        Route::get('gateways/sms', [SmsGatewayController::class, 'show']);
        Route::put('gateways/sms', [SmsGatewayController::class, 'update']);
        Route::post('gateways/sms/credit', [SmsGatewayController::class, 'credit'])->middleware('throttle:10,1');
        Route::post('gateways/sms/test', [SmsGatewayController::class, 'test'])->middleware('throttle:5,1');

        Route::delete('contact-messages/{id}', [ContactMessageController::class, 'destroy'])->whereNumber('id');

        Route::get('club-members/export', [ClubMemberController::class, 'export']);
        Route::delete('club-members/{id}', [ClubMemberController::class, 'destroy'])->whereNumber('id');

        // ایمیل به اعضای تأییدشده‌ی باشگاه (مسیر ثابت test قبل از {id})
        Route::get('club-campaigns', [ClubCampaignController::class, 'index']);
        Route::post('club-campaigns', [ClubCampaignController::class, 'store'])->middleware('throttle:10,1');
        Route::post('club-campaigns/test', [ClubCampaignController::class, 'test'])->middleware('throttle:10,1');
        Route::get('club-campaigns/{id}', [ClubCampaignController::class, 'show'])->whereNumber('id');

        Route::get('blog-posts', [BlogPostController::class, 'index']);
        Route::post('blog-posts', [BlogPostController::class, 'store']);
        Route::get('blog-posts/{id}', [BlogPostController::class, 'show'])->whereNumber('id');
        Route::put('blog-posts/{id}', [BlogPostController::class, 'update'])->whereNumber('id');
        Route::delete('blog-posts/{id}', [BlogPostController::class, 'destroy'])->whereNumber('id');
        Route::post('blog-posts/{id}/image', [BlogPostController::class, 'uploadImage'])->whereNumber('id');
        Route::delete('blog-posts/{id}/image', [BlogPostController::class, 'removeImage'])->whereNumber('id');

        // دسته‌بندی و برچسب بلاگ (kind = category | tag) و صف تأیید نظرها
        Route::get('blog-terms/{kind}', [BlogTermController::class, 'index'])->whereIn('kind', ['category', 'tag']);
        Route::post('blog-terms/{kind}', [BlogTermController::class, 'store'])->whereIn('kind', ['category', 'tag']);
        Route::put('blog-terms/{kind}/{id}', [BlogTermController::class, 'update'])->whereIn('kind', ['category', 'tag'])->whereNumber('id');
        Route::delete('blog-terms/{kind}/{id}', [BlogTermController::class, 'destroy'])->whereIn('kind', ['category', 'tag'])->whereNumber('id');
        Route::get('blog-comments', [BlogCommentController::class, 'index']);
        Route::patch('blog-comments/{id}', [BlogCommentController::class, 'update'])->whereNumber('id');
        Route::delete('blog-comments/{id}', [BlogCommentController::class, 'destroy'])->whereNumber('id');

        // سؤال‌های متداول (تغییر ترتیب: PUT faq-items/order)
        Route::put('faq-items/order', [FaqItemController::class, 'reorder']);
        Route::get('faq-items', [FaqItemController::class, 'index']);
        Route::post('faq-items', [FaqItemController::class, 'store']);
        Route::get('faq-items/{id}', [FaqItemController::class, 'show'])->whereNumber('id');
        Route::put('faq-items/{id}', [FaqItemController::class, 'update'])->whereNumber('id');
        Route::delete('faq-items/{id}', [FaqItemController::class, 'destroy'])->whereNumber('id');

        // آهنگ‌های تمرین
        Route::put('songs/order', [CatalogSongController::class, 'reorder']);
        Route::get('songs', [CatalogSongController::class, 'index']);
        Route::post('songs', [CatalogSongController::class, 'store']);
        Route::get('songs/{id}', [CatalogSongController::class, 'show'])->whereNumber('id');
        Route::put('songs/{id}', [CatalogSongController::class, 'update'])->whereNumber('id');
        Route::delete('songs/{id}', [CatalogSongController::class, 'destroy'])->whereNumber('id');

        // درس‌های مسیر یادگیری
        Route::put('lessons/order', [CatalogLessonController::class, 'reorder']);
        Route::get('lessons', [CatalogLessonController::class, 'index']);
        Route::post('lessons', [CatalogLessonController::class, 'store']);
        Route::get('lessons/{id}', [CatalogLessonController::class, 'show'])->whereNumber('id');
        Route::put('lessons/{id}', [CatalogLessonController::class, 'update'])->whereNumber('id');
        Route::delete('lessons/{id}', [CatalogLessonController::class, 'destroy'])->whereNumber('id');
    });
});