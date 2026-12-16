<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\AnnouncementRules;
use App\Support\AnnouncementSettings;
use App\Support\ApiError;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** بنر اعلان سراسری سایت (فقط ادمین) */
class AnnouncementController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json($this->payload(AnnouncementSettings::get()));
    }

    /**
     * body: {"enabled": true, "kind": "info"|"success"|"warning", "dismissible": true, "startsOn": "2026-12-20"|null,
     *        "endsOn": "2026-12-21"|null, "link": "https://..."|"", "texts": {"fa": "...", "en": "..."}}
     */
    public function update(Request $request): JsonResponse
    {
        [$settings, $error] = AnnouncementRules::validate($request->json()->all());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        AnnouncementSettings::save($settings);

        return response()->json($this->payload($settings));
    }

    private function payload(array $settings): array
    {
        return [
            'settings' => $settings + ['texts' => []],
            'limits' => ['text' => AnnouncementRules::TEXT_MAX, 'link' => AnnouncementRules::LINK_MAX, 'kinds' => AnnouncementRules::KINDS],
        ];
    }
}
