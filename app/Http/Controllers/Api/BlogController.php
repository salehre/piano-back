<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\BlogPost;
use App\Models\BlogPostTranslation;
use App\Models\BlogTerm;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\BlogRules;
use App\Support\BlogTermRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** بلاگ عمومی (بدون ورود). فقط مقاله‌های منتشرشده (تاریخ انتشار امروز یا گذشته) */
class BlogController extends Controller
{
    private const CACHE = 'public, max-age=60';

    /** فهرست مقاله‌هایی که ترجمه‌ی زبان خواسته‌شده رو دارن. query: locale، limit، category (اسلاگ دسته‌بندی)، tag (اسلاگ برچسب) */
    public function index(Request $request): JsonResponse
    {
        $locale = $this->locale($request);

        $query = $this->published()
            ->whereHas('translations', fn ($t) => $t->where('locale', $locale))
            ->with(['translations' => fn ($t) => $t->where('locale', $locale), 'tags.translations'])
            ->orderByDesc('published_at')->orderByDesc('id');

        $category = AuthRules::asString($request->query('category'));
        if ($category !== '') {
            $query->where('tag', $category);
        }
        $tag = AuthRules::asString($request->query('tag'));
        if ($tag !== '') {
            $query->whereHas('tags', fn ($t) => $t->where('blog_terms.slug', $tag));
        }

        $limit = (int) $request->query('limit');
        if ($limit > 0) {
            $query->limit(min($limit, 50));
        }

        $categories = $this->categoryNames($locale);
        $data = $query->get()->map(fn (BlogPost $p) => $this->summary($p, $p->translations->first(), $categories, $locale))->all();

        return response()->json($data)->header('Cache-Control', self::CACHE);
    }

    /**
     * یک مقاله با متن کامل. اگه ترجمه‌ی همون زبان نباشه، از زبان جایگزین (en، fa، ar، tr) برمی‌گرده
     * و فیلد locale زبان واقعی متن رو می‌گه.
     */
    public function show(Request $request, string $slug): JsonResponse
    {
        $post = $this->published()->where('slug', $slug)->with(['translations', 'tags.translations'])->first();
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

        return response()->json($this->summary($post, $translation, $this->categoryNames($locale), $locale) + [
            'commentsEnabled' => (bool) $post->comments_enabled,
            'content' => $translation->content,
            'locale' => $translation->locale,
            'updatedAt' => $post->updated_at?->toIso8601ZuluString(),
        ])->header('Cache-Control', self::CACHE);
    }

    /**
     * دسته‌بندی‌ها و برچسب‌هایی که توی زبان خواسته‌شده حداقل یک مقاله‌ی منتشرشده دارن، با تعداد مقاله (query: locale).
     * برای فیلتر فهرست بلاگ: /api/blog?category=slug یا ?tag=slug.
     */
    public function terms(Request $request): JsonResponse
    {
        $locale = $this->locale($request);

        $posts = $this->published()
            ->whereHas('translations', fn ($t) => $t->where('locale', $locale))
            ->with('tags')
            ->get();

        $categoryCounts = $posts->countBy('tag');
        $tagCounts = [];
        foreach ($posts as $post) {
            foreach ($post->tags as $tag) {
                $tagCounts[$tag->id] = ($tagCounts[$tag->id] ?? 0) + 1;
            }
        }

        $terms = BlogTerm::with('translations')->orderBy('sort_order')->orderBy('id')->get();
        $categories = [];
        $tags = [];
        foreach ($terms as $term) {
            $names = $term->translations->pluck('name', 'locale')->all();
            $label = BlogTermRules::label($names, $locale, (string) $term->slug);
            if ($term->kind === BlogTermRules::CATEGORY && ($categoryCounts[$term->slug] ?? 0) > 0) {
                $categories[] = ['slug' => $term->slug, 'name' => $label, 'count' => (int) $categoryCounts[$term->slug]];
            } elseif ($term->kind === BlogTermRules::TAG && ($tagCounts[$term->id] ?? 0) > 0) {
                $tags[] = ['slug' => $term->slug, 'name' => $label, 'count' => (int) $tagCounts[$term->id]];
            }
        }

        return response()->json(['categories' => $categories, 'tags' => $tags])->header('Cache-Control', self::CACHE);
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

    /** @return array<string, string> اسلاگ دسته‌بندی → نام به زبان خواسته‌شده */
    private function categoryNames(string $locale): array
    {
        $names = [];
        foreach (BlogTerm::where('kind', BlogTermRules::CATEGORY)->with('translations')->get() as $term) {
            $names[$term->slug] = BlogTermRules::label($term->translations->pluck('name', 'locale')->all(), $locale, (string) $term->slug);
        }

        return $names;
    }

    /**
     * tag = اسلاگ دسته‌بندی (از قبل بود)؛ category.name نام دسته‌بندی به زبان خواسته‌شده؛ tags برچسب‌های مقاله.
     *
     * @param  array<string, string>  $categories  اسلاگ → نام (categoryNames)
     */
    private function summary(BlogPost $post, ?BlogPostTranslation $translation, array $categories, string $locale): array
    {
        $tag = (string) $post->tag;

        return [
            'slug' => (string) $post->slug,
            'title' => (string) $translation?->title,
            'excerpt' => (string) $translation?->excerpt,
            'tag' => $tag,
            'category' => ['slug' => $tag, 'name' => $categories[$tag] ?? $tag],
            'tags' => $post->tags->map(fn (BlogTerm $t) => [
                'slug' => $t->slug,
                'name' => BlogTermRules::label($t->translations->pluck('name', 'locale')->all(), $locale, (string) $t->slug),
            ])->values()->all(),
            'image' => $post->image,
            'publishedAt' => $post->published_at?->toDateString(),
            'readMinutes' => (int) $post->read_minutes,
        ];
    }
}