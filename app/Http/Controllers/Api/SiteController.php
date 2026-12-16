<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\AnnouncementRules;
use App\Support\AnnouncementSettings;
use App\Support\AuthRules;
use App\Support\BlogRules;
use App\Support\MaintenanceRules;
use App\Support\MaintenanceSettings;
use App\Support\SitePageRules;
use App\Support\SitePages;
use App\Support\SiteRules;
use App\Support\SiteSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** محتوای عمومی سایت (بدون ورود) که ادمین از پنل عوض می‌کنه: اطلاعات تماس و متن صفحه‌های قوانین، حریم خصوصی و درباره‌ی ما */
class SiteController extends Controller
{
    /** ایمیل، تلفن، مختصات نقشه و لینک‌های اجتماعی (لینک خالی حذف شده) */
    public function config(): JsonResponse
    {
        return response()->json(SiteRules::present(SiteSettings::get()))->header('Cache-Control', 'public, max-age=60');
    }

    /** بنر اعلان سراسری که الان فعاله (به زبان خواسته‌شده)؛ announcement = null یعنی بنری نیست */
    public function announcement(Request $request): JsonResponse
    {
        $banner = AnnouncementRules::present(AnnouncementSettings::get(), $this->locale($request), today()->toDateString());

        return response()->json(['announcement' => $banner])->header('Cache-Control', 'public, max-age=60');
    }

    /** وضعیت حالت تعمیر: {enabled, message}. حتی وقتی سایت در تعمیره باز می‌مونه (MaintenanceRules::ALWAYS_OPEN) */
    public function maintenance(Request $request): JsonResponse
    {
        return response()->json(MaintenanceRules::present(MaintenanceSettings::get(), $this->locale($request)))->header('Cache-Control', 'no-store');
    }

    private function locale(Request $request): string
    {
        $locale = AuthRules::asString($request->query('locale'));

        return in_array($locale, BlogRules::LOCALES, true) ? $locale : 'en';
    }

    /**
     * متن یک صفحه به زبان خواسته‌شده (query: locale). content = null یعنی برای این زبان متنی ذخیره نشده؛
     * فرانت توی این حالت متن پیش‌فرض خودش رو نشون می‌ده.
     */
    public function page(Request $request, string $page): JsonResponse
    {
        $locale = AuthRules::asString($request->query('locale'));
        $locale = in_array($locale, BlogRules::LOCALES, true) ? $locale : 'en';

        return response()
            ->json(SitePageRules::present($page, $locale, SitePages::get($page)))
            ->header('Cache-Control', 'public, max-age=60');
    }
}
