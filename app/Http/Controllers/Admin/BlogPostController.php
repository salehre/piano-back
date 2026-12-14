<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use App\Models\BlogTerm;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\BlogRules;
use App\Support\BlogTermRules;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** مدیریت مقاله‌های بلاگ (فقط ادمین) */
class BlogPostController extends Controller
{
    private const PER_PAGE_OPTIONS = [10, 20, 50, 100];

    private const SEARCH_MAX = 100;

    private const IMAGE_MAX_BYTES = 2 * 1024 * 1024;

    private const IMAGE_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];

    /** فهرست مقاله‌ها. query: q (عنوان/اسلاگ)، status (draft|scheduled|published)، page، perPage */
    public function index(Request $request): JsonResponse
    {
        $query = BlogPost::query()->with(['translations:id,blog_post_id,locale,title', 'tags']);

        $q = mb_substr(AuthRules::jsTrim(AuthRules::asString($request->query('q'))), 0, self::SEARCH_MAX);
        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(function ($w) use ($like) {
                $w->where('slug', 'like', $like)
                    ->orWhereHas('translations', fn ($t) => $t->where('title', 'like', $like));
            });
        }

        $today = today()->toDateString();
        match (AuthRules::asString($request->query('status'))) {
            'draft' => $query->whereNull('published_at'),
            'published' => $query->whereDate('published_at', '<=', $today),
            'scheduled' => $query->whereDate('published_at', '>', $today),
            default => null,
        };

        $query->orderByDesc('id');

        $perPage = (int) $request->query('perPage');
        $perPage = in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 20;
        $page = $query->paginate($perPage);

        return response()->json([
            'data' => collect($page->items())->map(fn (BlogPost $p) => $this->row($p))->all(),
            'meta' => [
                'page' => $page->currentPage(),
                'perPage' => $page->perPage(),
                'total' => $page->total(),
                'lastPage' => max(1, $page->lastPage()),
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $post = BlogPost::with(['translations', 'tags'])->find($id);
        if ($post === null) {
            return ApiError::response(AuthRules::ref('admin.errors.blog.notFound'), 404);
        }

        return response()->json(['post' => $this->detail($post)]);
    }

    /**
     * ساخت مقاله. body:
     * {slug, tag (اسلاگ دسته‌بندی)، tags: [اسلاگ برچسب‌ها، حداکثر ۸]، commentsEnabled (پیش‌فرض true)، readMinutes,
     *  status: draft|published, publishedAt: 'YYYY-MM-DD'|null,
     *  translations: {fa: {title, excerpt, content: [blocks]}, en: {...}, ...}}
     */
    public function store(Request $request): JsonResponse
    {
        [$data, $error] = $this->parse($request->json()->all(), null);
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        try {
            $post = DB::transaction(function () use ($data) {
                $post = BlogPost::create([
                    'slug' => $data['slug'],
                    'tag' => $data['tag'],
                    'read_minutes' => $data['read_minutes'],
                    'comments_enabled' => $data['comments_enabled'],
                    'published_at' => $data['published_at'],
                ]);
                $this->syncTranslations($post, $data['translations']);
                $post->tags()->sync($data['tag_ids']);

                return $post;
            });
        } catch (UniqueConstraintViolationException) {
            return ApiError::response(AuthRules::ref('admin.errors.blog.slugTaken'), 422);
        }

        return response()->json(['post' => $this->detail($post->load(['translations', 'tags']))], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $post = BlogPost::find($id);
        if ($post === null) {
            return ApiError::response(AuthRules::ref('admin.errors.blog.notFound'), 404);
        }

        [$data, $error] = $this->parse($request->json()->all(), $id);
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        try {
            DB::transaction(function () use ($post, $data) {
                $post->update([
                    'slug' => $data['slug'],
                    'tag' => $data['tag'],
                    'read_minutes' => $data['read_minutes'],
                    'comments_enabled' => $data['comments_enabled'],
                    'published_at' => $data['published_at'],
                ]);
                $this->syncTranslations($post, $data['translations']);
                $post->tags()->sync($data['tag_ids']);
            });
        } catch (UniqueConstraintViolationException) {
            return ApiError::response(AuthRules::ref('admin.errors.blog.slugTaken'), 422);
        }

        return response()->json(['post' => $this->detail($post->load(['translations', 'tags']))]);
    }

    public function destroy(int $id): JsonResponse|Response
    {
        $post = BlogPost::find($id);
        if ($post === null) {
            return ApiError::response(AuthRules::ref('admin.errors.blog.notFound'), 404);
        }

        $image = $post->image;
        $post->delete(); // ترجمه‌ها با cascade پاک می‌شن
        $this->deleteUpload($image);

        return response()->noContent();
    }

    /** آپلود عکس مقاله (multipart، فیلد image): jpg/png/webp تا ۲ مگابایت. عکس قبلی (اگه آپلودی بود) پاک می‌شه */
    public function uploadImage(Request $request, int $id): JsonResponse
    {
        $post = BlogPost::find($id);
        if ($post === null) {
            return ApiError::response(AuthRules::ref('admin.errors.blog.notFound'), 404);
        }

        $file = $request->file('image');
        if ($file === null) {
            // وقتی حجم فایل از محدودیت php.ini بیشتر باشه، لاراول فایل رو اصلاً نمی‌بینه
            $tooBig = $request->hasFile('image') || $request->header('Content-Length', '0') > self::IMAGE_MAX_BYTES;

            return ApiError::response(AuthRules::ref($tooBig ? 'admin.errors.blog.imageTooLarge' : 'admin.errors.blog.imageInvalid'), 422);
        }
        if (! $file->isValid() || $file->getSize() > self::IMAGE_MAX_BYTES) {
            return ApiError::response(AuthRules::ref('admin.errors.blog.imageTooLarge'), 422);
        }

        $extension = self::IMAGE_TYPES[(string) $file->getMimeType()] ?? null;
        if ($extension === null) {
            return ApiError::response(AuthRules::ref('admin.errors.blog.imageInvalid'), 422);
        }

        $name = Str::uuid()->toString().'.'.$extension;
        Storage::disk('local')->putFileAs('blog', $file, $name);

        $old = $post->image;
        $post->image = $name;
        $post->save();
        $this->deleteUpload($old);

        return response()->json(['post' => $this->detail($post->load(['translations', 'tags']))]);
    }

    public function removeImage(int $id): JsonResponse
    {
        $post = BlogPost::find($id);
        if ($post === null) {
            return ApiError::response(AuthRules::ref('admin.errors.blog.notFound'), 404);
        }

        $old = $post->image;
        $post->image = null;
        $post->save();
        $this->deleteUpload($old);

        return response()->json(['post' => $this->detail($post->load(['translations', 'tags']))]);
    }

    /**
     * ورودی رو کنترل و تمیز می‌کنه.
     *
     * @return array{0: ?array<string, mixed>, 1: ?array<string, mixed>} [داده‌ی تمیز، پیام خطا]
     */
    private function parse(array $input, ?int $ignoreId): array
    {
        // ConvertEmptyStringsToNull رشته‌ی خالی JSON رو null می‌کنه؛ همه‌جا null و '' یکی حساب می‌شن
        $str = static fn (mixed $v): string => is_string($v) ? trim($v) : '';
        $fail = static fn (string $key, array $params = []): array => [null, AuthRules::ref($key, $params)];

        $slug = $str($input['slug'] ?? null);
        if ($slug === '' || mb_strlen($slug) > BlogRules::SLUG_MAX || preg_match(BlogRules::SLUG_PATTERN, $slug) !== 1) {
            return $fail('admin.errors.blog.slugInvalid');
        }
        $taken = BlogPost::where('slug', $slug)->when($ignoreId !== null, fn ($q) => $q->where('id', '!=', $ignoreId))->exists();
        if ($taken) {
            return $fail('admin.errors.blog.slugTaken');
        }

        // tag = اسلاگ یکی از دسته‌بندی‌هایی که ادمین توی پنل ساخته
        $tag = $str($input['tag'] ?? null);
        if ($tag === '' || ! BlogTerm::where('kind', BlogTermRules::CATEGORY)->where('slug', $tag)->exists()) {
            return $fail('admin.errors.blog.tagInvalid');
        }

        // برچسب‌ها: اسلاگ‌های بدون تکرار که همه باید وجود داشته باشن
        $tagSlugs = BlogTermRules::normalizeSlugs($input['tags'] ?? null);
        $tagIds = $tagSlugs === null || $tagSlugs === []
            ? []
            : BlogTerm::where('kind', BlogTermRules::TAG)->whereIn('slug', $tagSlugs)->pluck('id')->all();
        if ($tagSlugs === null || count($tagIds) !== count($tagSlugs)) {
            return $fail('admin.errors.blog.tagsInvalid', ['max' => BlogTermRules::TAGS_PER_POST_MAX]);
        }

        $commentsEnabled = $input['commentsEnabled'] ?? true;
        if (! is_bool($commentsEnabled)) {
            return $fail('admin.errors.invalid');
        }

        $minutes = $input['readMinutes'] ?? null;
        if (! is_int($minutes) || $minutes < BlogRules::READ_MIN || $minutes > BlogRules::READ_MAX) {
            return $fail('admin.errors.blog.readMinutesInvalid', ['min' => BlogRules::READ_MIN, 'max' => BlogRules::READ_MAX]);
        }

        $status = $str($input['status'] ?? null);
        if ($status !== 'draft' && $status !== 'published') {
            return $fail('admin.errors.invalid');
        }
        $publishedAt = null;
        if ($status === 'published') {
            $rawDate = $str($input['publishedAt'] ?? null);
            $publishedAt = $rawDate === '' ? today()->toDateString() : BlogRules::validDate($rawDate);
            if ($publishedAt === null) {
                return $fail('admin.errors.blog.dateInvalid');
            }
        }

        $rawTranslations = $input['translations'] ?? [];
        if (! is_array($rawTranslations)) {
            return $fail('admin.errors.invalid');
        }
        $translations = [];
        foreach ($rawTranslations as $locale => $t) {
            if (! is_string($locale) || ! in_array($locale, BlogRules::LOCALES, true) || ! is_array($t)) {
                return $fail('admin.errors.invalid');
            }
            $title = $str($t['title'] ?? null);
            $excerpt = $str($t['excerpt'] ?? null);
            $blocks = $t['content'] ?? [];
            if ($title === '' && $excerpt === '' && (! is_array($blocks) || $blocks === [])) {
                continue; // زبان کاملاً خالی = بدون ترجمه
            }

            $content = BlogRules::normalizeBlocks($blocks);
            if ($title === '' || mb_strlen($title) > BlogRules::TITLE_MAX
                || $excerpt === '' || mb_strlen($excerpt) > BlogRules::EXCERPT_MAX
                || $content === null) {
                return $fail('admin.errors.blog.translationInvalid', ['locale' => strtoupper($locale)]);
            }
            $translations[$locale] = ['title' => $title, 'excerpt' => $excerpt, 'content' => $content];
        }
        if ($translations === []) {
            return $fail('admin.errors.blog.noTranslation');
        }

        return [[
            'slug' => $slug,
            'tag' => $tag,
            'tag_ids' => array_map('intval', $tagIds),
            'comments_enabled' => $commentsEnabled,
            'read_minutes' => $minutes,
            'published_at' => $publishedAt,
            'translations' => $translations,
        ], null];
    }

    /** ترجمه‌های فرستاده‌شده رو می‌سازه/به‌روز می‌کنه و زبان‌هایی که نیومدن رو حذف می‌کنه */
    private function syncTranslations(BlogPost $post, array $translations): void
    {
        foreach (BlogRules::LOCALES as $locale) {
            if (isset($translations[$locale])) {
                $post->translations()->updateOrCreate(['locale' => $locale], $translations[$locale]);
            } else {
                $post->translations()->where('locale', $locale)->delete();
            }
        }
    }

    /** فقط فایل‌های آپلودشده (بدون '/') پاک می‌شن؛ عکس استاتیک سایت دست نمی‌خوره */
    private function deleteUpload(?string $image): void
    {
        if ($image !== null && $image !== '' && ! str_contains($image, '/')) {
            Storage::disk('local')->delete('blog/'.$image);
        }
    }

    private function row(BlogPost $post): array
    {
        $titles = $post->translations->pluck('title', 'locale');
        $title = '';
        foreach (BlogRules::LOCALES as $locale) {
            if (($titles[$locale] ?? '') !== '') {
                $title = $titles[$locale];
                break;
            }
        }

        return [
            'id' => (int) $post->id,
            'slug' => (string) $post->slug,
            'tag' => (string) $post->tag,
            'tags' => $post->relationLoaded('tags') ? $post->tags->pluck('slug')->values()->all() : [],
            'commentsEnabled' => (bool) $post->comments_enabled,
            'image' => $post->image,
            'readMinutes' => (int) $post->read_minutes,
            'publishedAt' => $post->published_at?->toDateString(),
            'status' => BlogRules::status($post->published_at),
            'locales' => array_values(array_filter(BlogRules::LOCALES, fn (string $l) => $titles->has($l))),
            'title' => $title,
            'updatedAt' => $post->updated_at?->toIso8601ZuluString(),
        ];
    }

    private function detail(BlogPost $post): array
    {
        $translations = [];
        foreach ($post->translations as $t) {
            $translations[$t->locale] = ['title' => $t->title, 'excerpt' => $t->excerpt, 'content' => $t->content];
        }

        return $this->row($post) + ['translations' => (object) $translations];
    }
}