<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use App\Models\BlogPostTranslation;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\BlogRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** بلاگ عمومی (بدون ورود). فقط مقاله‌های منتشرشده (تاریخ انتشار امروز یا گذشته) */
class BlogController extends Controller
{
    private const CACHE = 'public, max-age=60';

    /** فهرست مقاله‌هایی که ترجمه‌ی زبان خواسته‌شده رو دارن. query: locale، limit */
    public function index(Request $request): JsonResponse
    {
        $locale = $this->locale($request);

        $query = $this->published()
            ->whereHas('translations', fn ($t) => $t->where('locale', $locale))
            ->with(['translations' => fn ($t) => $t->where('locale', $locale)])
            ->orderByDesc('published_at')->orderByDesc('id');

        $limit = (int) $request->query('limit');
        if ($limit > 0) {
            $query->limit(min($limit, 50));
        }

        $data = $query->get()->map(fn (BlogPost $p) => $this->summary($p, $p->translations->first()))->all();

        return response()->json($data)->header('Cache-Control', self::CACHE);
    }

    /**
     * یک مقاله با متن کامل. اگه ترجمه‌ی همون زبان نباشه، از زبان جایگزین (en، fa، ar، tr) برمی‌گرده
     * و فیلد locale زبان واقعی متن رو می‌گه.
     */
    public function show(Request $request, string $slug): JsonResponse
    {
        $post = $this->published()->where('slug', $slug)->with('translations')->first();
        if ($post === null) {
            return ApiError::response(AuthRules::ref('blog.notFound'), 404);
        }

        $locale = $this->locale($request);
        $translation = $post->translations->firstWhere('locale', $locale);
        if ($translation === null) {
            foreach (BlogRules::FALLBACK_ORDER as $fallback) {
                $translation = $post->translations->firstWhere('locale', $fallback);
                if ($translation !== null) {
                    break;
                }
            }
        }
        if ($translation === null) {
            return ApiError::response(AuthRules::ref('blog.notFound'), 404);
        }

        return response()->json($this->summary($post, $translation) + [
            'content' => $translation->content,
            'locale' => $translation->locale,
            'updatedAt' => $post->updated_at?->toIso8601ZuluString(),
        ])->header('Cache-Control', self::CACHE);
    }

    /** آدرس مقاله‌ها برای sitemap سایت */
    public function sitemap(): JsonResponse
    {
        $data = $this->published()->whereHas('translations')->orderByDesc('published_at')->get(['slug', 'published_at', 'updated_at'])
            ->map(fn (BlogPost $p) => ['slug' => $p->slug, 'lastmod' => ($p->updated_at ?? $p->published_at)?->toDateString()])
            ->all();

        return response()->json($data)->header('Cache-Control', self::CACHE);
    }

    /** عکس آپلودشده‌ی مقاله؛ نام فایل فقط uuid.jpg|png|webp مجازه (جلوی ../) */
    public function image(string $file): BinaryFileResponse|JsonResponse
    {
        $valid = preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.(jpg|png|webp)$/', $file) === 1;
        $path = 'blog/'.$file;
        if (! $valid || ! Storage::disk('local')->exists($path)) {
            return ApiError::response(AuthRules::ref('blog.notFound'), 404);
        }

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'public, max-age=31536000, immutable']);
    }

    private function published()
    {
        return BlogPost::query()->whereNotNull('published_at')->whereDate('published_at', '<=', today()->toDateString());
    }

    private function locale(Request $request): string
    {
        $locale = AuthRules::asString($request->query('locale'));

        return in_array($locale, BlogRules::LOCALES, true) ? $locale : 'en';
    }

    private function summary(BlogPost $post, ?BlogPostTranslation $translation): array
    {
        return [
            'slug' => (string) $post->slug,
            'title' => (string) $translation?->title,
            'excerpt' => (string) $translation?->excerpt,
            'tag' => (string) $post->tag,
            'image' => $post->image,
            'publishedAt' => $post->published_at?->toDateString(),
            'readMinutes' => (int) $post->read_minutes,
        ];
    }
}