<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiError;
use App\Support\SiteRules;
use App\Support\SiteSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** اطلاعات تماس و شبکه‌های اجتماعی سایت (فقط ادمین): ایمیل، تلفن، مختصات نقشه و لینک‌ها */
class SiteSettingsController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json($this->payload(SiteSettings::get()));
    }

    /**
     * body: {"email": "...", "phone": "...", "mapLat": 36.45, "mapLng": 52.34, "socials": {"telegram": "https://t.me/x", "github": "", ...}}
     * ایمیل، تلفن و هر لینکِ خالی یعنی توی سایت نشون داده نشه.
     */
    public function update(Request $request): JsonResponse
    {
        [$settings, $error] = SiteRules::validate($request->json()->all());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        SiteSettings::save($settings);

        return response()->json($this->payload($settings));
    }

    private function payload(array $settings): array
    {
        return [
            'settings' => $settings,
            'limits' => ['socials' => SiteRules::SOCIALS, 'email' => SiteRules::EMAIL_MAX, 'url' => SiteRules::URL_MAX],
        ];
    }
}
