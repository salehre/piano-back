<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClubMember;
use App\Models\ContactMessage;
use App\Models\Subscription;
use App\Models\User;
use App\Support\UserStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;

class DashboardController extends Controller
{
    /** آمار کلی داشبورد؛ ۶۰ ثانیه کش می‌شه تا با رشد تعداد کاربرها فشار نیاره */
    public function stats(): JsonResponse
    {
        $data = Cache::remember('admin:stats', 60, function () {
            $now = now();

            return [
                'users' => [
                    'total' => User::count(),
                    'new7d' => User::where('created_at', '>=', $now->copy()->subDays(7))->count(),
                    'staff' => User::whereIn('status', UserStatus::STAFF)->count(),
                ],
                'premiumActive' => Subscription::where('expires_at', '>', $now)->count(),
                'contactMessages' => ContactMessage::count(),
                'contactUnread' => ContactMessage::whereNull('read_at')->count(),
                'club' => [
                    'total' => ClubMember::count(),
                    'confirmed' => ClubMember::whereNotNull('confirmed_at')->count(),
                ],
                'generatedAt' => $now->toIso8601ZuluString(),
            ];
        });

        return response()->json($data);
    }
}