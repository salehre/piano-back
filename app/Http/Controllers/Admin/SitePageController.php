<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\SitePageRules;
use App\Support\SitePages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** متن صفحه‌های قوانین، حریم خصوصی و درباره‌ی ما (فقط ادمین): برای هر زبان یک متن؛ زبان خالی = متن پیش‌فرض سایت */
class SitePageController extends Controller
{
    public function show(string $page): JsonResponse
    {
        if (! SitePageRules::isPage($page)) {
            return ApiError::response(AuthRules::ref('admin.errors.pages.notFound'), 404);
        }

        return response()->json($this->payload($page, SitePages::get($page)));
    }

    /** body: {"updatedAt": "2026-12-12" (فقط قوانین و حریم خصوصی), "locales": {"fa": {...}, "en": {...}}}؛ زبانِ نیامده یا خالی پاک می‌شه */
    public function update(Request $request, string $page): JsonResponse
    {
        if (! SitePageRules::isPage($page)) {
            return ApiError::response(AuthRules::ref('admin.errors.pages.notFound'), 404);
        }

        [$data, $error] = SitePageRules::validate($page, $request->json()->all());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        SitePages::save($page, $data);

        return response()->json($this->payload($page, SitePages::get($page)));
    }

    private function payload(string $page, array $stored): array
    {
        return [
            'page' => $page,
            'updatedAt' => $stored['updatedAt'],
            // خالی باید {} بشه نه []، تا فرانت همیشه یک شیء ببینه
            'locales' => $stored['locales'] === [] ? (object) [] : $stored['locales'],
            'limits' => [
                'title' => SitePageRules::TITLE_MAX,
                'intro' => SitePageRules::INTRO_MAX,
                'sectionText' => SitePageRules::SECTION_TEXT_MAX,
                'item' => SitePageRules::ITEM_MAX,
                'sections' => SitePageRules::SECTIONS_MAX,
                'items' => SitePageRules::ITEMS_MAX,
                'aboutText' => SitePageRules::ABOUT_TEXT_MAX,
            ],
        ];
    }
}
