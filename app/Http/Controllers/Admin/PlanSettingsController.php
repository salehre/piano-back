<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiError;
use App\Support\PlanRules;
use App\Support\PlanSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** تنظیمات پلن (فقط ادمین): روزهای دوره‌ی آزمایشی و سقف ضبط‌ها */
class PlanSettingsController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json($this->payload(PlanSettings::get()));
    }

    /**
     * body: {"trialDays": 7, "recordingsFree": 7, "recordingsPremium": 30}
     * فقط روی دوره‌های آزمایشی جدید و ذخیره‌های بعدی اثر داره؛ اشتراک‌های فعلی و ضبط‌های قبلی دست نمی‌خورن.
     */
    public function update(Request $request): JsonResponse
    {
        [$settings, $error] = PlanRules::validateSettings($request->json()->all());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        PlanSettings::save($settings);

        return response()->json($this->payload($settings));
    }

    /** @param  array{trialDays: int, recordingsFree: int, recordingsPremium: int}  $settings */
    private function payload(array $settings): array
    {
        return [
            'settings' => $settings,
            // پیش‌فرض‌ها و محدوده‌ها برای نمایش توی فرم
            'defaults' => PlanRules::defaultSettings(),
            'limits' => [
                'trialDays' => ['min' => PlanRules::TRIAL_DAYS_MIN, 'max' => PlanRules::TRIAL_DAYS_MAX],
                'recordings' => ['min' => PlanRules::RECORDINGS_MIN, 'max' => PlanRules::RECORDINGS_MAX],
            ],
        ];
    }
}
