<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Support\GameplaySettings;
use Illuminate\Http\JsonResponse;

/** اعداد تمرین و بازی‌وارسازی برای سایت (بدون ورود)؛ سایت به‌جای مقدارهای ثابت از این استفاده می‌کنه */
class GameplayController extends Controller
{
    public function config(): JsonResponse
    {
        return response()->json(GameplaySettings::get())->header('Cache-Control', 'public, max-age=60');
    }
}
