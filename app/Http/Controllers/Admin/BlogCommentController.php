<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlogComment;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\BlogCommentRules;
use App\Support\BlogRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** نظرهای بلاگ (فقط ادمین): صف تأیید، تأیید/رد و حذف */
class BlogCommentController extends Controller
{
    private const PER_PAGE_OPTIONS = [10, 20, 50, 100];

    private const SEARCH_MAX = 100;

    /** فهرست نظرها (جدیدترین اول). query: status (pending|approved|rejected)، q (متن نظر)، page، perPage */
    public function index(Request $request): JsonResponse
    {
        $query = BlogComment::query()->with(['post.translations:id,blog_post_id,locale,title', 'user:id,phone,display_name']);

        $status = AuthRules::asString($request->query('status'));
        if (BlogCommentRules::isStatus($status)) {
            $query->where('status', $status);
        }

        $q = mb_substr(AuthRules::jsTrim(AuthRules::asString($request->query('q'))), 0, self::SEARCH_MAX);
        if ($q !== '') {
            $query->where('body', 'like', '%'.addcslashes($q, '%_\\').'%');
        }

        $query->orderByDesc('id');

        $perPage = (int) $request->query('perPage');
        $perPage = in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 20;
        $page = $query->paginate($perPage);

        $counts = BlogComment::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return response()->json([
            'data' => collect($page->items())->map(fn (BlogComment $c) => $this->row($c))->all(),
            'meta' => [
                'page' => $page->currentPage(),
                'perPage' => $page->perPage(),
                'total' => $page->total(),
                'lastPage' => max(1, $page->lastPage()),
            ],
            'counts' => [
                BlogCommentRules::PENDING => (int) ($counts[BlogCommentRules::PENDING] ?? 0),
                BlogCommentRules::APPROVED => (int) ($counts[BlogCommentRules::APPROVED] ?? 0),
                BlogCommentRules::REJECTED => (int) ($counts[BlogCommentRules::REJECTED] ?? 0),
            ],
        ]);
    }

    /** body: {"status": "approved" | "rejected" | "pending"} */
    public function update(Request $request, int $id): JsonResponse
    {
        $comment = BlogComment::with(['post.translations:id,blog_post_id,locale,title', 'user:id,phone,display_name'])->find($id);
        if ($comment === null) {
            return ApiError::response(AuthRules::ref('admin.errors.blogComments.notFound'), 404);
        }

        $status = $request->json('status');
        if (! BlogCommentRules::isStatus($status)) {
            return ApiError::response(AuthRules::ref('admin.errors.invalid'), 422);
        }

        $comment->status = $status;
        $comment->save();

        return response()->json(['item' => $this->row($comment)]);
    }

    public function destroy(int $id): JsonResponse|Response
    {
        $comment = BlogComment::find($id);
        if ($comment === null) {
            return ApiError::response(AuthRules::ref('admin.errors.blogComments.notFound'), 404);
        }
        $comment->delete();

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function row(BlogComment $c): array
    {
        $post = $c->post;
        $title = '';
        if ($post !== null) {
            $titles = $post->translations->pluck('title', 'locale');
            foreach (BlogRules::LOCALES as $locale) {
                if (($titles[$locale] ?? '') !== '') {
                    $title = $titles[$locale];
                    break;
                }
            }
        }

        return [
            'id' => (int) $c->id,
            'body' => (string) $c->body,
            'status' => (string) $c->status,
            'createdAt' => $c->created_at?->toIso8601ZuluString(),
            'post' => $post === null ? null : ['id' => (int) $post->id, 'slug' => (string) $post->slug, 'title' => $title],
            'user' => $c->user === null ? null : ['id' => (int) $c->user->id, 'phone' => (string) $c->user->phone, 'displayName' => (string) $c->user->display_name],
        ];
    }
}
