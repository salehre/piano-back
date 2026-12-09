<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CatalogLesson;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\CatalogLessonRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** مدیریت درس‌های مسیر یادگیری (فقط ادمین). ترتیب فهرست = ترتیب درس‌ها و قفل رایگان/پریمیوم هم از روی همین ترتیب حساب می‌شه */
class CatalogLessonController extends Controller
{
    public function index(): JsonResponse
    {
        $lessons = CatalogLesson::query()->orderBy('sort_order')->orderBy('id')->get();

        return response()->json(['data' => $lessons->map(fn (CatalogLesson $l) => $this->row($l))->all()]);
    }

    public function show(int $id): JsonResponse
    {
        $lesson = CatalogLesson::find($id);
        if ($lesson === null) {
            return ApiError::response(AuthRules::ref('admin.errors.lessons.notFound'), 404);
        }

        return response()->json(['item' => $this->detail($lesson)]);
    }

    public function store(Request $request): JsonResponse
    {
        if (CatalogLesson::count() >= CatalogLessonRules::LESSONS_MAX) {
            return ApiError::response(AuthRules::ref('admin.errors.lessons.tooMany', ['max' => CatalogLessonRules::LESSONS_MAX]), 422);
        }
        [$data, $error] = CatalogLessonRules::validate($request->json()->all());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        $lesson = CatalogLesson::create($data + ['sort_order' => (int) CatalogLesson::max('sort_order') + 1]);

        return response()->json(['item' => $this->detail($lesson)], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $lesson = CatalogLesson::find($id);
        if ($lesson === null) {
            return ApiError::response(AuthRules::ref('admin.errors.lessons.notFound'), 404);
        }
        [$data, $error] = CatalogLessonRules::validate($request->json()->all());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        $lesson->update($data);

        return response()->json(['item' => $this->detail($lesson)]);
    }

    public function destroy(int $id): JsonResponse|Response
    {
        $lesson = CatalogLesson::find($id);
        if ($lesson === null) {
            return ApiError::response(AuthRules::ref('admin.errors.lessons.notFound'), 404);
        }
        $lesson->delete();

        return response()->noContent();
    }

    /** ترتیب جدید: {"ids": [3, 1, 2]} باید دقیقاً همه‌ی درس‌ها رو (هرکدوم یک بار) داشته باشه */
    public function reorder(Request $request): JsonResponse|Response
    {
        $ids = $request->json('ids');
        if (! is_array($ids) || array_filter($ids, static fn ($i) => ! is_int($i)) !== []) {
            return ApiError::response(AuthRules::ref('admin.errors.lessons.invalidOrder'), 422);
        }
        $existing = array_map('intval', CatalogLesson::query()->pluck('id')->all());
        $sent = $ids;
        sort($sent);
        sort($existing);
        if ($sent !== $existing) {
            return ApiError::response(AuthRules::ref('admin.errors.lessons.invalidOrder'), 422);
        }

        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $position => $id) {
                CatalogLesson::where('id', $id)->update(['sort_order' => $position + 1]);
            }
        });

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function row(CatalogLesson $l): array
    {
        $titles = (array) $l->titles;
        $title = '';
        foreach (CatalogLessonRules::LOCALES as $locale) {
            if (($titles[$locale] ?? '') !== '') {
                $title = $titles[$locale];
                break;
            }
        }

        return [
            'id' => (int) $l->id,
            'sortOrder' => (int) $l->sort_order,
            'isPublished' => (bool) $l->is_published,
            'title' => $title,
            'locales' => array_values(array_filter(CatalogLessonRules::LOCALES, fn (string $c) => ($titles[$c] ?? '') !== '')),
            'stepCount' => count((array) $l->steps),
        ];
    }

    /** @return array<string, mixed> */
    private function detail(CatalogLesson $l): array
    {
        return $this->row($l) + [
            'titles' => (object) (array) $l->titles,
            'descs' => (object) (array) $l->descs,
            'steps' => array_values((array) $l->steps),
        ];
    }
}
