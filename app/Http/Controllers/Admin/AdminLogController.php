<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminLog;
use App\Support\AdminLogRules;
use App\Support\AuthRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** لاگ فعالیت ادمین‌ها (فقط ادمین): چه کسی چه تغییری داده، روی کدوم مورد و کی */
class AdminLogController extends Controller
{
    private const PER_PAGE_OPTIONS = [25, 50, 100];

    private const METHODS = ['POST', 'PUT', 'PATCH', 'DELETE', 'GET'];

    private const SEARCH_MAX = 100;

    /** query: q (کد عملیات، شماره یا نام ادمین)، method، page، perPage. جدیدترین اول. */
    public function index(Request $request): JsonResponse
    {
        $query = AdminLog::query()->with('user:id,phone,display_name')->orderByDesc('id');

        $method = strtoupper(AuthRules::asString($request->query('method')));
        if (in_array($method, self::METHODS, true)) {
            $query->where('method', $method);
        }

        $q = mb_substr(AuthRules::jsTrim(AuthRules::asString($request->query('q'))), 0, self::SEARCH_MAX);
        if ($q !== '') {
            // % و \ حذف می‌شن؛ «_» جای یک نویسه‌ی دلخواه می‌شینه (کد عملیات زیرخط داره و این همون جستجوی ساده‌ست)
            $like = '%'.str_replace(['%', '\\'], '', $q).'%';
            $query->where(function ($w) use ($like) {
                $w->where('action', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u->where('phone', 'like', $like)->orWhere('display_name', 'like', $like));
            });
        }

        $perPage = (int) $request->query('perPage');
        $perPage = in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 25;
        $page = $query->paginate($perPage);

        return response()->json([
            'data' => collect($page->items())->map(fn (AdminLog $log) => $this->row($log))->all(),
            'meta' => ['page' => $page->currentPage(), 'perPage' => $page->perPage(), 'total' => $page->total(), 'lastPage' => max(1, $page->lastPage())],
            'retentionDays' => AdminLogRules::RETENTION_DAYS,
        ]);
    }

    /** @return array<string, mixed> */
    private function row(AdminLog $log): array
    {
        $params = $log->params === null ? [] : (json_decode($log->params, true) ?: []);

        return [
            'id' => (int) $log->id,
            'createdAt' => $log->created_at?->toIso8601ZuluString(),
            'method' => (string) $log->method,
            'action' => (string) $log->action,
            'params' => (object) $params,
            'status' => (int) $log->status,
            'ip' => $log->ip,
            'admin' => $log->user === null ? null : ['id' => (int) $log->user->id, 'phone' => (string) $log->user->phone, 'displayName' => (string) $log->user->display_name],
        ];
    }
}
