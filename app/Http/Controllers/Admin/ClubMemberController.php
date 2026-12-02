<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ClubMember;
use App\Support\ApiError;
use App\Support\AuthRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ClubMemberController extends Controller
{
    private const PER_PAGE_OPTIONS = [10, 20, 50, 100];

    private const SEARCH_MAX = 100;

    /** فهرست اعضا، جدیدترین اول. query: q (ایمیل)، status (confirmed|pending)، page، perPage */
    public function index(Request $request): JsonResponse
    {
        $query = $this->filtered($request)->select(['id', 'email', 'confirmed_at', 'created_at'])
            ->orderByDesc('created_at')->orderByDesc('id');

        $perPage = (int) $request->query('perPage');
        $perPage = in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 20;
        $page = $query->paginate($perPage);

        // شمارش کل (مستقل از فیلتر) برای کارت‌های بالای صفحه؛ count(ستون) فقط ردیف‌های غیر null رو می‌شمره
        $counts = ClubMember::query()->selectRaw('count(*) as total, count(confirmed_at) as confirmed')->first();
        $total = (int) ($counts->total ?? 0);
        $confirmed = (int) ($counts->confirmed ?? 0);

        return response()->json([
            'data' => collect($page->items())->map(fn (ClubMember $m) => [
                'id' => (int) $m->id,
                'email' => (string) $m->email,
                'confirmed' => $m->confirmed_at !== null,
                'confirmedAt' => $m->confirmed_at?->toIso8601ZuluString(),
                'createdAt' => $m->created_at?->toIso8601ZuluString(),
            ])->all(),
            'meta' => [
                'page' => $page->currentPage(),
                'perPage' => $page->perPage(),
                'total' => $page->total(),
                'lastPage' => max(1, $page->lastPage()),
            ],
            'summary' => ['total' => $total, 'confirmed' => $confirmed, 'pending' => max(0, $total - $confirmed)],
        ]);
    }

    /** حذف عضو (فقط ادمین)؛ همون اثر لغو عضویت */
    public function destroy(int $id): JsonResponse|Response
    {
        $member = ClubMember::find($id);
        if ($member === null) {
            return ApiError::response(AuthRules::ref('admin.errors.memberNotFound'), 404);
        }

        $member->delete();
        Cache::forget('admin:stats');

        return response()->noContent();
    }

    /** خروجی CSV (فقط ادمین) با همون فیلترهای q و status. استریم می‌شه، پس برای لیست بزرگ هم حافظه نمی‌خوره */
    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request);
        $filename = 'club-members-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM تا اکسل UTF-8 رو درست باز کنه
            fputcsv($out, ['email', 'status', 'joined_at', 'confirmed_at'], ',', '"', '');

            $query->chunkById(1000, function ($members) use ($out) {
                foreach ($members as $m) {
                    fputcsv($out, [
                        self::safeCell((string) $m->email),
                        $m->confirmed_at !== null ? 'confirmed' : 'pending',
                        $m->created_at?->toIso8601ZuluString() ?? '',
                        $m->confirmed_at?->toIso8601ZuluString() ?? '',
                    ], ',', '"', '');
                }
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filtered(Request $request)
    {
        $query = ClubMember::query();

        $q = mb_substr(AuthRules::jsTrim(AuthRules::asString($request->query('q'))), 0, self::SEARCH_MAX);
        if ($q !== '') {
            $query->where('email', 'like', '%'.addcslashes($q, '%_\\').'%');
        }

        $status = AuthRules::asString($request->query('status'));
        if ($status === 'confirmed') {
            $query->whereNotNull('confirmed_at');
        } elseif ($status === 'pending') {
            $query->whereNull('confirmed_at');
        }

        return $query;
    }

    /** جلوگیری از «تزریق فرمول» توی اکسل: سلولی که با = + - @ شروع بشه با ' خنثی می‌شه */
    private static function safeCell(string $value): string
    {
        return $value !== '' && str_contains('=+-@', $value[0]) ? "'".$value : $value;
    }
}