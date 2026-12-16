<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiError;
use App\Support\MaintenanceRules;
use App\Support\MaintenanceSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** حالت تعمیر سایت (فقط ادمین): روشن شدنش API رو برای همه به‌جز ادمین/پشتیبان می‌بنده */
class MaintenanceController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json($this->payload(MaintenanceSettings::get()));
    }

    /** body: {"enabled": true, "texts": {"fa": "...", "en": "..."}} (متن اختیاریه) */
    public function update(Request $request): JsonResponse
    {
        [$settings, $error] = MaintenanceRules::validate($request->json()->all());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        MaintenanceSettings::save($settings);

        return response()->json($this->payload($settings));
    }

    private function payload(array $settings): array
    {
        return ['settings' => $settings, 'limits' => ['text' => MaintenanceRules::TEXT_MAX]];
    }
}
