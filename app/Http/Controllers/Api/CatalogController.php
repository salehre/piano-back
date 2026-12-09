<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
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
}
