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

/**
 * دسته‌بندی‌ها (kind = category) و برچسب‌های (kind = tag) بلاگ (فقط ادمین).
 * هر مقاله یک دسته‌بندی دارد (اسلاگش توی blog_posts.tag) و تا ۸ برچسب.
 */
class BlogTermController extends Controller
{
    public function index(string $kind): JsonResponse
    {
        $terms = BlogTerm::where('kind', $kind)->with('translations')->orderBy('sort_order')->orderBy('id')->get();
        $counts = $this->postCounts($kind);

        return response()->json([
            'data' => $terms->map(fn (BlogTerm $t) => $this->row($t, $counts))->all(),
            'limits' => $this->limits($kind),
        ]);
    }

    /**
     * body: {"slug": "ear-training", "sortOrder": 0, "names": {"fa": "تمرین گوش", "en": "Ear training"}}
     * اسلاگ دسته‌بندی حداکثر ۲۰ و برچسب ۴۰ نویسه (حروف کوچک انگلیسی، رقم و -).
     */
    public function store(Request $request, string $kind): JsonResponse
    {
        [$data, $error] = BlogTermRules::validate($kind, $request->json()->all());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }
        if (BlogTerm::where('kind', $kind)->where('slug', $data['slug'])->exists()) {
            return ApiError::response(AuthRules::ref('admin.errors.blogTerms.slugTaken'), 422);
        }

        try {
            $term = DB::transaction(function () use ($kind, $data) {
                $term = BlogTerm::create(['kind' => $kind, 'slug' => $data['slug'], 'sort_order' => $data['sort_order']]);
                $this->syncNames($term, $data['names']);

                return $term;
            });
        } catch (UniqueConstraintViolationException) {
            return ApiError::response(AuthRules::ref('admin.errors.blogTerms.slugTaken'), 422);
        }

        return response()->json(['item' => $this->row($term->load('translations'), $this->postCounts($kind))], 201);
    }

    /** بدنه مثل store. با عوض‌شدن اسلاگِ یک دسته‌بندی، مقاله‌هاش هم به اسلاگ جدید منتقل می‌شن. */
    public function update(Request $request, string $kind, int $id): JsonResponse
    {
        $term = BlogTerm::where('kind', $kind)->find($id);
        if ($term === null) {
            return ApiError::response(AuthRules::ref('admin.errors.blogTerms.notFound'), 404);
        }

        [$data, $error] = BlogTermRules::validate($kind, $request->json()->all());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }
        if (BlogTerm::where('kind', $kind)->where('slug', $data['slug'])->where('id', '!=', $term->id)->exists()) {
            return ApiError::response(AuthRules::ref('admin.errors.blogTerms.slugTaken'), 422);
        }

        try {
            DB::transaction(function () use ($term, $kind, $data) {
                $oldSlug = (string) $term->slug;
                $term->update(['slug' => $data['slug'], 'sort_order' => $data['sort_order']]);
                if ($kind === BlogTermRules::CATEGORY && $oldSlug !== $data['slug']) {
                    BlogPost::where('tag', $oldSlug)->update(['tag' => $data['slug']]);
                }
                $this->syncNames($term, $data['names']);
            });
        } catch (UniqueConstraintViolationException) {
            return ApiError::response(AuthRules::ref('admin.errors.blogTerms.slugTaken'), 422);
        }

        return response()->json(['item' => $this->row($term->refresh()->load('translations'), $this->postCounts($kind))]);
    }

    /** دسته‌بندیِ دارای مقاله حذف نمی‌شه (اول مقاله‌ها رو جابه‌جا کن)؛ برچسب همیشه حذف می‌شه و از مقاله‌ها برمی‌داره */
    public function destroy(string $kind, int $id): JsonResponse|Response
    {
        $term = BlogTerm::where('kind', $kind)->find($id);
        if ($term === null) {
            return ApiError::response(AuthRules::ref('admin.errors.blogTerms.notFound'), 404);
        }

        if ($kind === BlogTermRules::CATEGORY) {
            $used = BlogPost::where('tag', $term->slug)->count();
            if ($used > 0) {
                return ApiError::response(AuthRules::ref('admin.errors.blogTerms.inUse', ['count' => $used]), 422);
            }
        }

        $term->delete(); // نام‌ها و اتصال به مقاله‌ها با cascade پاک می‌شن

        return response()->noContent();
    }

    /** نام‌های فرستاده‌شده رو می‌سازه/به‌روز می‌کنه و زبان‌هایی که نیومدن رو حذف می‌کنه */
    private function syncNames(BlogTerm $term, array $names): void
    {
        foreach (BlogRules::LOCALES as $locale) {
            if (isset($names[$locale])) {
                $term->translations()->updateOrCreate(['locale' => $locale], ['name' => $names[$locale]]);
            } else {
                $term->translations()->where('locale', $locale)->delete();
            }
        }
    }

    /**
     * تعداد مقاله‌ی هر مورد: دسته‌بندی بر اساس اسلاگ، برچسب بر اساس id.
     *
     * @return \Illuminate\Support\Collection<int|string, int>
     */
    private function postCounts(string $kind)
    {
        if ($kind === BlogTermRules::CATEGORY) {
            return BlogPost::query()->selectRaw('tag, count(*) as c')->groupBy('tag')->pluck('c', 'tag');
        }

        return DB::table('blog_post_term')->selectRaw('blog_term_id, count(*) as c')->groupBy('blog_term_id')->pluck('c', 'blog_term_id');
    }

    /** @return array<string, mixed> */
    private function row(BlogTerm $term, $counts): array
    {
        $names = $term->translations->pluck('name', 'locale')->all();

        return [
            'id' => (int) $term->id,
            'kind' => $term->kind,
            'slug' => $term->slug,
            'sortOrder' => (int) $term->sort_order,
            'names' => (object) $names,
            'label' => BlogTermRules::label($names, 'fa', (string) $term->slug),
            'postCount' => (int) ($term->kind === BlogTermRules::CATEGORY ? ($counts[$term->slug] ?? 0) : ($counts[$term->id] ?? 0)),
        ];
    }

    /** @return array<string, int> */
    private function limits(string $kind): array
    {
        return ['slug' => BlogTermRules::SLUG_MAX[$kind], 'name' => BlogTermRules::NAME_MAX, 'order' => BlogTermRules::ORDER_MAX];
    }
}
