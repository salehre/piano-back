<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CatalogSong;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\CatalogSongRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** مدیریت آهنگ‌های تمرین (فقط ادمین) */
class CatalogSongController extends Controller
{
    /** همه‌ی آهنگ‌ها به ترتیب نمایش (تعدادشون محدوده، پس صفحه‌بندی نداره) */
    public function index(): JsonResponse
    {
        $songs = CatalogSong::query()->orderBy('sort_order')->orderBy('id')->get();

        return response()->json(['data' => $songs->map(fn (CatalogSong $s) => $this->row($s))->all()]);
    }

    public function show(int $id): JsonResponse
    {
        $song = CatalogSong::find($id);
        if ($song === null) {
            return ApiError::response(AuthRules::ref('admin.errors.songs.notFound'), 404);
        }

        return response()->json(['item' => $this->detail($song)]);
    }

    public function store(Request $request): JsonResponse
    {
        if (CatalogSong::count() >= CatalogSongRules::SONGS_MAX) {
            return ApiError::response(AuthRules::ref('admin.errors.songs.tooMany', ['max' => CatalogSongRules::SONGS_MAX]), 422);
        }
        [$data, $error] = CatalogSongRules::validate($request->json()->all());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        $song = CatalogSong::create($data + ['sort_order' => (int) CatalogSong::max('sort_order') + 1]);

        return response()->json(['item' => $this->detail($song)], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $song = CatalogSong::find($id);
        if ($song === null) {
            return ApiError::response(AuthRules::ref('admin.errors.songs.notFound'), 404);
        }
        [$data, $error] = CatalogSongRules::validate($request->json()->all());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        $song->update($data);

        return response()->json(['item' => $this->detail($song)]);
    }

    public function destroy(int $id): JsonResponse|Response
    {
        $song = CatalogSong::find($id);
        if ($song === null) {
            return ApiError::response(AuthRules::ref('admin.errors.songs.notFound'), 404);
        }
        $song->delete();

        return response()->noContent();
    }

    /** ترتیب جدید: {"ids": [3, 1, 2]} باید دقیقاً همه‌ی آهنگ‌ها رو (هرکدوم یک بار) داشته باشه */
    public function reorder(Request $request): JsonResponse|Response
    {
        $ids = $request->json('ids');
        if (! is_array($ids) || array_filter($ids, static fn ($i) => ! is_int($i)) !== []) {
            return ApiError::response(AuthRules::ref('admin.errors.songs.invalidOrder'), 422);
        }
        $existing = array_map('intval', CatalogSong::query()->pluck('id')->all());
        $sent = $ids;
        sort($sent);
        sort($existing);
        if ($sent !== $existing) {
            return ApiError::response(AuthRules::ref('admin.errors.songs.invalidOrder'), 422);
        }

        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $position => $id) {
                CatalogSong::where('id', $id)->update(['sort_order' => $position + 1]);
            }
        });

        return response()->noContent();
    }

    /** @return array<string, mixed> */
    private function row(CatalogSong $s): array
    {
        $titles = (array) $s->titles;
        $title = '';
        foreach (CatalogSongRules::LOCALES as $locale) {
            if (($titles[$locale] ?? '') !== '') {
                $title = $titles[$locale];
                break;
            }
        }

        return [
            'id' => (int) $s->id,
            'sortOrder' => (int) $s->sort_order,
            'isPublished' => (bool) $s->is_published,
            'title' => $title,
            'composer' => (string) $s->composer,
            'level' => (int) $s->level,
            'category' => (string) $s->category,
            'bpm' => (int) $s->bpm,
            'noteCount' => (CatalogSongRules::countNotes((string) $s->right_track) ?? 0) + (CatalogSongRules::countNotes((string) $s->left_track) ?? 0),
        ];
    }

    /** @return array<string, mixed> */
    private function detail(CatalogSong $s): array
    {
        return $this->row($s) + [
            'titles' => (object) (array) $s->titles,
            'beatsPerBar' => (int) $s->beats_per_bar,
            'pickup' => (float) $s->pickup,
            'right' => (string) $s->right_track,
            'left' => (string) $s->left_track,
        ];
    }
}
