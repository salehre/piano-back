<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Support\AuthRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** فهرست همه‌ی اشتراک‌ها (ادمین و پشتیبان فقط می‌بینن؛ تمدید و پایان دادن توی صفحه‌ی خود کاربر انجام می‌شه) */
class SubscriptionController extends Controller
{
    private const PER_PAGE_OPTIONS = [10, 20, 50, 100];

    private const SEARCH_MAX = 100;

    /** «به‌زودی تموم می‌شه» یعنی توی این چند روز آینده */
    private const EXPIRING_DAYS = 7;

    /** مرتب‌سازی: نام فرانت → [ستون، جهت] */
    private const SORTS = [
        'updated-desc' => ['subscriptions.updated_at', 'desc'],
        'expires-asc' => ['subscriptions.expires_at', 'asc'],
        'expires-desc' => ['subscriptions.expires_at', 'desc'],
    ];

    /**
     * query: q (نام/شماره/ایمیل کاربر)، state (active|expiring|expired)، source (trial|purchase)،
     * sort (updated-desc|expires-asc|expires-desc)، page، perPage
     */
    public function index(Request $request): JsonResponse
    {
        $now = now();

        $query = Subscription::query()
            ->join('users', 'users.id', '=', 'subscriptions.user_id')
            ->select([
                'subscriptions.id', 'subscriptions.user_id', 'subscriptions.source', 'subscriptions.expires_at',
                'subscriptions.trial_used_at', 'subscriptions.created_at', 'subscriptions.updated_at',
                'users.phone as user_phone', 'users.display_name as user_name', 'users.email as user_email',
            ]);

        $q = mb_substr(AuthRules::jsTrim(AuthRules::asString($request->query('q'))), 0, self::SEARCH_MAX);
        if ($q !== '') {
            $nameLike = '%'.addcslashes($q, '%_\\').'%';
            $phoneLike = '%'.addcslashes(AuthRules::normalizeDigits($q), '%_\\').'%';
            $query->where(function (Builder $w) use ($nameLike, $phoneLike) {
                $w->where('users.phone', 'like', $phoneLike)
                    ->orWhere('users.display_name', 'like', $nameLike)
                    ->orWhere('users.email', 'like', $nameLike);
            });
        }

        $state = AuthRules::asString($request->query('state'));
        if ($state === 'active') {
            $query->where('subscriptions.expires_at', '>', $now);
        } elseif ($state === 'expiring') {
            $query->where('subscriptions.expires_at', '>', $now)
                ->where('subscriptions.expires_at', '<=', $now->copy()->addDays(self::EXPIRING_DAYS));
        } elseif ($state === 'expired') {
            $query->where('subscriptions.expires_at', '<=', $now);
        }

        $source = AuthRules::asString($request->query('source'));
        if ($source === 'trial' || $source === 'purchase') {
            $query->where('subscriptions.source', $source);
        }

        [$column, $dir] = self::SORTS[AuthRules::asString($request->query('sort'))] ?? self::SORTS['updated-desc'];
        $query->orderBy($column, $dir)->orderBy('subscriptions.id', $dir);

        $perPage = (int) $request->query('perPage');
        $perPage = in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 20;
        $page = $query->paginate($perPage);

        return response()->json([
            'data' => collect($page->items())->map(fn (Subscription $s) => [
                'id' => (int) $s->id,
                'userId' => (int) $s->user_id,
                'phone' => (string) $s->getAttribute('user_phone'),
                'displayName' => (string) $s->getAttribute('user_name'),
                'email' => (string) $s->getAttribute('user_email'),
                'source' => (string) $s->source,
                'active' => $s->expires_at > $now,
                'expiresAt' => $s->expires_at->toIso8601ZuluString(),
                'trialUsed' => $s->trial_used_at !== null,
                'createdAt' => $s->created_at?->toIso8601ZuluString(),
                'updatedAt' => $s->updated_at?->toIso8601ZuluString(),
            ])->all(),
            'meta' => [
                'page' => $page->currentPage(),
                'perPage' => $page->perPage(),
                'total' => $page->total(),
                'lastPage' => max(1, $page->lastPage()),
            ],
            'summary' => $this->summary($now),
        ]);
    }

    /** شمارش‌های بالای صفحه (مستقل از جستجو و فیلتر) */
    private function summary($now): array
    {
        $active = fn () => Subscription::where('expires_at', '>', $now);

        return [
            'total' => Subscription::count(),
            'active' => $active()->count(),
            'activeTrial' => $active()->where('source', 'trial')->count(),
            'activePurchase' => $active()->where('source', 'purchase')->count(),
            'expiring' => $active()->where('expires_at', '<=', $now->copy()->addDays(self::EXPIRING_DAYS))->count(),
        ];
    }
}
