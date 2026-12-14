<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BlogComment;
use App\Models\BlogPost;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\BlogCommentRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** نظرهای بلاگ برای سایت: خوندن نظرهای تأییدشده (بدون ورود) و نوشتن نظر (کاربر واردشده) */
class BlogCommentController extends Controller
{
    /** نظرهای تأییدشده‌ی یک مقاله (قدیمی‌ترین اول). enabled = false یعنی نظر برای این مقاله بسته‌ست */
    public function index(string $slug): JsonResponse
    {
        $post = $this->published()->where('slug', $slug)->first();
        if ($post === null) {
            return ApiError::response(AuthRules::ref('blog.notFound'), 404);
        }

        $comments = BlogComment::query()
            ->where('blog_post_id', $post->id)
            ->where('status', BlogCommentRules::APPROVED)
            ->with('user:id,display_name')
            ->orderBy('id')
            ->limit(BlogCommentRules::PUBLIC_MAX)
            ->get()
            ->map(fn (BlogComment $c) => [
                'id' => (int) $c->id,
                // شماره‌ی تلفن هیچ‌وقت نمایش داده نمی‌شه؛ بدون نام، فرانت «عضو» نشون می‌ده
                'author' => trim((string) $c->user?->display_name),
                'body' => (string) $c->body,
                'createdAt' => $c->created_at?->toIso8601ZuluString(),
            ])->all();

        return response()->json(['enabled' => (bool) $post->comments_enabled, 'comments' => $comments])->header('Cache-Control', 'public, max-age=30');
    }

    /**
     * body: {"body": "متن نظر"}
     * نظر کاربر عادی می‌ره توی صف تأیید (status = pending)؛ نظر ادمین و پشتیبان مستقیم منتشر می‌شه.
     * خطاها: 404 blog.notFound، 422 blog.commentsClosed | blog.commentInvalid | blog.tooManyPending.
     */
    public function store(Request $request, string $slug): JsonResponse
    {
        $post = $this->published()->where('slug', $slug)->first();
        if ($post === null) {
            return ApiError::response(AuthRules::ref('blog.notFound'), 404);
        }
        if (! $post->comments_enabled) {
            return ApiError::response(AuthRules::ref('blog.commentsClosed'), 422);
        }

        [$body, $error] = BlogCommentRules::validateBody($request->json('body'));
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        $user = $request->user();
        $status = BlogCommentRules::initialStatus($user->status);
        if ($status === BlogCommentRules::PENDING) {
            $pending = BlogComment::where('user_id', $user->id)->where('status', BlogCommentRules::PENDING)->count();
            if ($pending >= BlogCommentRules::PENDING_MAX) {
                return ApiError::response(AuthRules::ref('blog.tooManyPending', ['max' => BlogCommentRules::PENDING_MAX]), 422);
            }
        }

        $comment = BlogComment::create(['blog_post_id' => $post->id, 'user_id' => $user->id, 'body' => $body, 'status' => $status]);

        return response()->json(['status' => $comment->status, 'id' => (int) $comment->id], 201);
    }

    private function published()
    {
        return BlogPost::query()->whereNotNull('published_at')->whereDate('published_at', '<=', today()->toDateString());
    }
}
