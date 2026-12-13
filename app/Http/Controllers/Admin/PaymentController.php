<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\GatewayRules;
use App\Support\SubscriptionGrant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** سفارش‌های پرداخت اشتراک (فقط ادمین): فهرست + تأیید/رد دستی */
class PaymentController extends Controller
{
    private const PER_PAGE_OPTIONS = [10, 20, 50];

    /** query: status (pending|paid|failed)، q (نام/شماره/کد پیگیری)، page، perPage؛ جدیدترین اول */
    public function index(Request $request): JsonResponse
    {
        $query = Payment::query()
            ->join('users', 'users.id', '=', 'payments.user_id')
            ->leftJoin('users as reviewers', 'reviewers.id', '=', 'payments.reviewed_by')
            ->select(['payments.*', 'users.phone as user_phone', 'users.display_name as user_name', 'reviewers.display_name as reviewer_name', 'reviewers.phone as reviewer_phone']);

        $status = AuthRules::asString($request->query('status'));
        if (in_array($status, [Payment::PENDING, Payment::PAID, Payment::FAILED], true)) {
            $query->where('payments.status', $status);
        }

        $q = mb_substr(AuthRules::jsTrim(AuthRules::asString($request->query('q'))), 0, 100);
        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $phoneLike = '%'.addcslashes(AuthRules::normalizeDigits($q), '%_\\').'%';
            $query->where(function (Builder $w) use ($like, $phoneLike) {
                $w->where('users.phone', 'like', $phoneLike)
                    ->orWhere('users.display_name', 'like', $like)
                    ->orWhere('payments.ref_id', 'like', $like);
            });
        }

        $query->orderByDesc('payments.created_at')->orderByDesc('payments.id');

        $perPage = (int) $request->query('perPage');
        $perPage = in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 20;
        $page = $query->paginate($perPage);

        return response()->json([
            'data' => collect($page->items())->map(fn (Payment $p) => $this->row($p))->all(),
            'meta' => [
                'page' => $page->currentPage(),
                'perPage' => $page->perPage(),
                'total' => $page->total(),
                'lastPage' => max(1, $page->lastPage()),
            ],
            'summary' => $this->summary(),
        ]);
    }

    /** تأیید دستی: سفارش «در انتظار» یا «ناموفق» رو موفق می‌کنه و اشتراک رو فعال/تمدید می‌کنه (فقط یک بار) */
    public function confirm(Request $request, int $id): JsonResponse
    {
        $result = DB::transaction(function () use ($request, $id) {
            $payment = Payment::whereKey($id)->lockForUpdate()->first();
            if ($payment === null) {
                return ['notFound'];
            }
            if ($payment->status === Payment::PAID) {
                return ['alreadyPaid'];
            }

            $payment->forceFill([
                'status' => Payment::PAID,
                'paid_at' => now(),
                'error' => null,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ])->save();
            SubscriptionGrant::extend((int) $payment->user_id, GatewayRules::PERIOD_DAYS[$payment->period]);

            return ['ok', $payment->id];
        });

        return $this->respond($result, $request);
    }

    /** رد دستی: فقط سفارش «در انتظار» ناموفق می‌شه */
    public function reject(Request $request, int $id): JsonResponse
    {
        $result = DB::transaction(function () use ($request, $id) {
            $payment = Payment::whereKey($id)->lockForUpdate()->first();
            if ($payment === null) {
                return ['notFound'];
            }
            if ($payment->status !== Payment::PENDING) {
                return ['notPending'];
            }

            $payment->forceFill([
                'status' => Payment::FAILED,
                'error' => 'rejected by admin',
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
            ])->save();

            return ['ok', $payment->id];
        });

        return $this->respond($result, $request);
    }

    /** @param array{0: string, 1?: int} $result */
    private function respond(array $result, Request $request): JsonResponse
    {
        if ($result[0] === 'notFound') {
            return ApiError::response(AuthRules::ref('admin.errors.payments.notFound'), 404);
        }
        if ($result[0] === 'alreadyPaid') {
            return ApiError::response(AuthRules::ref('admin.errors.payments.alreadyPaid'), 409);
        }
        if ($result[0] === 'notPending') {
            return ApiError::response(AuthRules::ref('admin.errors.payments.notPending'), 409);
        }

        Cache::forget('admin:stats');
        $payment = Payment::query()
            ->join('users', 'users.id', '=', 'payments.user_id')
            ->leftJoin('users as reviewers', 'reviewers.id', '=', 'payments.reviewed_by')
            ->select(['payments.*', 'users.phone as user_phone', 'users.display_name as user_name', 'reviewers.display_name as reviewer_name', 'reviewers.phone as reviewer_phone'])
            ->where('payments.id', $result[1])
            ->first();

        return response()->json(['payment' => $this->row($payment), 'summary' => $this->summary()]);
    }

    /** @return array<string, mixed> */
    private function summary(): array
    {
        return [
            'paidCount' => Payment::where('status', Payment::PAID)->count(),
            'paidTotal' => (int) Payment::where('status', Payment::PAID)->sum('amount'),
            'pending' => Payment::where('status', Payment::PENDING)->count(),
            'failed' => Payment::where('status', Payment::FAILED)->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function row(Payment $p): array
    {
        return [
            'id' => (int) $p->id,
            'userId' => (int) $p->user_id,
            'phone' => (string) $p->getAttribute('user_phone'),
            'displayName' => (string) $p->getAttribute('user_name'),
            'provider' => (string) $p->provider,
            'period' => (string) $p->period,
            'amount' => (int) $p->amount,
            'originalAmount' => $p->original_amount === null ? null : (int) $p->original_amount,
            'couponCode' => $p->coupon_code,
            'status' => (string) $p->status,
            'refId' => $p->ref_id,
            'error' => $p->error,
            'createdAt' => $p->created_at?->toIso8601ZuluString(),
            'paidAt' => $p->paid_at?->toIso8601ZuluString(),
            'reviewedBy' => $p->reviewed_by === null ? null : ((string) $p->getAttribute('reviewer_name') ?: (string) $p->getAttribute('reviewer_phone')),
            'reviewedAt' => $p->reviewed_at?->toIso8601ZuluString(),
        ];
    }
}
