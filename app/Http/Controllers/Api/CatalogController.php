<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CatalogLesson;
use App\Models\CatalogSong;
use Illuminate\Http\JsonResponse;

/** آهنگ‌های تمرینی که ادمین منتشر کرده (عمومی، بدون ورود) */
class CatalogController extends Controller
{
    public function songs(): JsonResponse
    {
        $songs = CatalogSong::query()
            ->where('is_published', true)
            ->orderBy('sort_order')->orderBy('id')
            ->get()
            ->map(fn (CatalogSong $s) => [
                'id' => $s->publicId(),
                'titles' => (object) (array) $s->titles,
                'composer' => (string) $s->composer,
                'level' => (int) $s->level,
                'category' => (string) $s->category,
                'bpm' => (int) $s->bpm,
                'beatsPerBar' => (int) $s->beats_per_bar,
                'pickup' => (float) $s->pickup,
                'right' => (string) $s->right_track,
                'left' => (string) $s->left_track,
            ])->all();

        // ادمین فهرست رو عوض می‌کنه؛ کش مرورگر نباید قدیمی نگهش داره
        return response()->json(['songs' => $songs])->header('Cache-Control', 'no-store');
    }

    /**
     * درس‌های مسیر یادگیری که منتشر شدن، به ترتیب مسیر (ترتیب = قفل‌گشایی درس‌ها و سقف رایگان پلن).
     * مرحله‌ها همون شکلی‌ان که ادمین ذخیره کرده: {kind, text, notes, staff, quiz} و گزینه‌ی اول آزمون همیشه جواب درسته.
     */
    public function lessons(): JsonResponse
    {
        $lessons = CatalogLesson::query()
            ->where('is_published', true)
            ->orderBy('sort_order')->orderBy('id')
            ->get()
            ->map(fn (CatalogLesson $l) => [
                'id' => $l->publicId(),
                'titles' => (object) (array) $l->titles,
                'descs' => (object) (array) $l->descs,
                'steps' => array_values((array) $l->steps),
            ])->all();

        return response()->json(['lessons' => $lessons])->header('Cache-Control', 'no-store');
    }
}
