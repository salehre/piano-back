<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\AuthRules;
use App\Support\BlogRules;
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
