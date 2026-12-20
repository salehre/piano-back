<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\ApiError;
use App\Support\GameplayRules;
use App\Support\GameplaySettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** اعداد تمرین و بازی‌وارسازی (فقط ادمین): امتیاز ضربه‌ها، ستاره‌ها، تمرین گوش، زمان تمرین و XP */
class GameplayController extends Controller
{
    public function show(): JsonResponse
    {
        return response()->json($this->payload(GameplaySettings::get()));
    }

    /**
     * body: {"hitWindows": {"perfect": 90, "good": 180, "ok": 320}, "hitPoints": {...}, "wrongPenalty": 10, "waitArmMs": 250,
     *        "stars": {"three": 0.9, "two": 0.7, "one": 0.5}, "earRoundSize": 10, "practice": {...}, "xp": {...}}
     * فیلد نیامده = مقدار پیش‌فرض. فقط روی بازدیدهای بعدی سایت اثر می‌ذاره؛ امتیاز و XP قبلی کاربرها دست نمی‌خوره.
     */
    public function update(Request $request): JsonResponse
    {
        [$settings, $error] = GameplayRules::validate($request->json()->all());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        GameplaySettings::save($settings);

        return response()->json($this->payload($settings));
    }

    private function payload(array $settings): array
    {
        $spec = [];
        foreach (GameplayRules::SPEC as $path => [$type, $min, $max]) {
            $spec[$path] = ['type' => $type, 'min' => $min, 'max' => $max];
        }

        return ['settings' => $settings, 'defaults' => GameplayRules::defaults(), 'spec' => $spec];
    }
}
