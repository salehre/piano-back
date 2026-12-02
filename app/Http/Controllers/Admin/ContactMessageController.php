<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Support\ApiError;
use App\Support\AuthRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class ContactMessageController extends Controller
{
    private const PER_PAGE_OPTIONS = [10, 20, 50, 100];

    private const SEARCH_MAX = 100;

    private const EXCERPT_LENGTH = 140;

    /** فهرست پیام‌ها، جدیدترین اول. query: q (نام/ایمیل/موضوع/متن)، status (unread|read)، page، perPage */
    public function index(Request $request): JsonResponse
    {
        $query = ContactMessage::query()->select(['id', 'name', 'email', 'subject', 'message', 'read_at', 'created_at']);

        $q = mb_substr(AuthRules::jsTrim(AuthRules::asString($request->query('q'))), 0, self::SEARCH_MAX);
        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(function ($w) use ($like) {
                $w->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like)
                    ->orWhere('subject', 'like', $like)
                    ->orWhere('message', 'like', $like);
            });
        }

        $status = AuthRules::asString($request->query('status'));
        if ($status === 'unread') {
            $query->whereNull('read_at');
        } elseif ($status === 'read') {
            $query->whereNotNull('read_at');
        }

        $query->orderByDesc('created_at')->orderByDesc('id');

        $perPage = (int) $request->query('perPage');
        $perPage = in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 20;
        $page = $query->paginate($perPage);

        return response()->json([
            'data' => collect($page->items())->map(fn (ContactMessage $m) => $this->row($m))->all(),
            'meta' => [
                'page' => $page->currentPage(),
                'perPage' => $page->perPage(),
                'total' => $page->total(),
                'lastPage' => max(1, $page->lastPage()),
            ],
            'summary' => ['unread' => ContactMessage::whereNull('read_at')->count()],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $message = ContactMessage::find($id);
        if ($message === null) {
            return ApiError::response(AuthRules::ref('admin.errors.messageNotFound'), 404);
        }

        return response()->json(['message' => $this->detail($message)]);
    }

    /** علامت خوانده/نخوانده: {"read": true|false} */
    public function update(Request $request, int $id): JsonResponse
    {
        $read = $request->json('read');
        if (! is_bool($read)) {
            return ApiError::response(AuthRules::ref('admin.errors.invalid'), 422);
        }

        $message = ContactMessage::find($id);
        if ($message === null) {
            return ApiError::response(AuthRules::ref('admin.errors.messageNotFound'), 404);
        }

        $message->read_at = $read ? ($message->read_at ?? now()) : null;
        $message->save();

        Cache::forget('admin:stats');

        return response()->json(['message' => $this->detail($message)]);
    }

    /** همه‌ی پیام‌های نخونده رو خونده می‌کنه */
    public function markAllRead(): JsonResponse
    {
        $updated = ContactMessage::whereNull('read_at')->update(['read_at' => now()]);
        Cache::forget('admin:stats');

        return response()->json(['updated' => $updated]);
    }

    /** حذف پیام (فقط ادمین) */
    public function destroy(int $id): JsonResponse|Response
    {
        $message = ContactMessage::find($id);
        if ($message === null) {
            return ApiError::response(AuthRules::ref('admin.errors.messageNotFound'), 404);
        }

        $message->delete();
        Cache::forget('admin:stats');

        return response()->noContent();
    }

    private function row(ContactMessage $m): array
    {
        $flat = preg_replace('/\s+/u', ' ', (string) $m->message) ?? (string) $m->message;

        return [
            'id' => (int) $m->id,
            'name' => (string) $m->name,
            'email' => (string) $m->email,
            'subject' => (string) $m->subject,
            'excerpt' => mb_strimwidth($flat, 0, self::EXCERPT_LENGTH, '…'),
            'read' => $m->read_at !== null,
            'createdAt' => $m->created_at?->toIso8601ZuluString(),
        ];
    }

    private function detail(ContactMessage $m): array
    {
        return $this->row($m) + [
            'message' => (string) $m->message,
            'readAt' => $m->read_at?->toIso8601ZuluString(),
        ];
    }
}