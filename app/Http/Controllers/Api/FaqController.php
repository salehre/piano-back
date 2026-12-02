<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FaqItem;
use App\Support\AuthRules;
use App\Support\BlogRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** سؤال‌های متداول عمومی (بدون ورود): فقط سؤال‌های منتشرشده‌ی دارای ترجمه‌ی زبان خواسته‌شده، به ترتیب نمایش */
class FaqController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $locale = AuthRules::asString($request->query('locale'));
        $locale = in_array($locale, BlogRules::LOCALES, true) ? $locale : 'en';

        $items = FaqItem::query()
            ->where('is_published', true)
            ->whereHas('translations', fn ($t) => $t->where('locale', $locale))
            ->with(['translations' => fn ($t) => $t->where('locale', $locale)])
            ->orderBy('sort_order')->orderBy('id')
            ->get();

        $data = $items->map(function (FaqItem $item) {
            $t = $item->translations->first();

            return ['id' => (int) $item->id, 'question' => (string) $t->question, 'answer' => (string) $t->answer];
        })->all();

        return response()->json($data)->header('Cache-Control', 'public, max-age=60');
    }
}