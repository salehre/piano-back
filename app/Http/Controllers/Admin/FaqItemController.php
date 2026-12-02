<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FaqItem;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\BlogRules;
use App\Support\FaqRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/** مدیریت سؤال‌های متداول (فقط ادمین) */
class FaqItemController extends Controller
{
    /** همه‌ی سؤال‌ها به ترتیب نمایش. تعدادشون کمه، پس صفحه‌بندی ندارن */
    public function index(): JsonResponse
    {
        $items = FaqItem::query()
            ->with('translations:id,faq_item_id,locale,question')
            ->orderBy('sort_order')->orderBy('id')->get();

        return response()->json(['data' => $items->map(fn (FaqItem $i) => $this->row($i))->all()]);
    }

    public function show(int $id): JsonResponse
    {
        $item = FaqItem::with('translations')->find($id);
        if ($item === null) {
            return ApiError::response(AuthRules::ref('admin.errors.faq.notFound'), 404);
        }

        return response()->json(['item' => $this->detail($item)]);
    }

    /** ساخت سؤال. body: {isPublished: bool, translations: {fa: {question, answer}, en: {...}, ...}}. آخر لیست اضافه می‌شه */
    public function store(Request $request): JsonResponse
    {
        if (FaqItem::count() >= FaqRules::ITEMS_MAX) {
            return ApiError::response(AuthRules::ref('admin.errors.faq.tooMany', ['max' => FaqRules::ITEMS_MAX]), 422);
        }

        [$data, $error] = $this->parse($request->json()->all());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        $item = DB::transaction(function () use ($data) {
            $item = FaqItem::create([
                'sort_order' => (int) FaqItem::max('sort_order') + 1,
                'is_published' => $data['is_published'],
            ]);
            $this->syncTranslations($item, $data['translations']);

            return $item;
        });

        return response()->json(['item' => $this->detail($item->load('translations'))], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $item = FaqItem::find($id);
        if ($item === null) {
            return ApiError::response(AuthRules::ref('admin.errors.faq.notFound'), 404);
        }

        [$data, $error] = $this->parse($request->json()->all());
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        DB::transaction(function () use ($item, $data) {
            $item->update(['is_published' => $data['is_published']]);
            $this->syncTranslations($item, $data['translations']);
        });

        return response()->json(['item' => $this->detail($item->load('translations'))]);
    }

    public function destroy(int $id): JsonResponse|Response
    {
        $item = FaqItem::find($id);
        if ($item === null) {
            return ApiError::response(AuthRules::ref('admin.errors.faq.notFound'), 404);
        }

        $item->delete(); // ترجمه‌ها با cascade پاک می‌شن

        return response()->noContent();
    }

    /** ترتیب جدید: {"ids": [3, 1, 2]} باید دقیقاً همه‌ی سؤال‌های موجود رو (هرکدوم یک بار) داشته باشه */
    public function reorder(Request $request): JsonResponse|Response
    {
        $ids = $request->json('ids');
        if (! is_array($ids)) {
            return ApiError::response(AuthRules::ref('admin.errors.faq.invalidOrder'), 422);
        }
        foreach ($ids as $id) {
            if (! is_int($id)) {
                return ApiError::response(AuthRules::ref('admin.errors.faq.invalidOrder'), 422);
            }
        }

        $existing = array_map('intval', FaqItem::query()->pluck('id')->all());
        $sentSorted = $ids;
        sort($sentSorted);
        sort($existing);
        if ($sentSorted !== $existing) {
            return ApiError::response(AuthRules::ref('admin.errors.faq.invalidOrder'), 422);
        }

        DB::transaction(function () use ($ids) {
            foreach (array_values($ids) as $position => $id) {
                FaqItem::where('id', $id)->update(['sort_order' => $position + 1]);
            }
        });

        return response()->noContent();
    }

    /**
     * @return array{0: ?array<string, mixed>, 1: ?array<string, mixed>} [داده‌ی تمیز، پیام خطا]
     */
    private function parse(array $input): array
    {
        // ConvertEmptyStringsToNull رشته‌ی خالی JSON رو null می‌کنه؛ همه‌جا null و '' یکی حساب می‌شن
        $str = static fn (mixed $v): string => is_string($v) ? trim($v) : '';
        $fail = static fn (string $key, array $params = []): array => [null, AuthRules::ref($key, $params)];

        $isPublished = $input['isPublished'] ?? null;
        if (! is_bool($isPublished)) {
            return $fail('admin.errors.invalid');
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
            $question = $str($t['question'] ?? null);
            $answer = $str($t['answer'] ?? null);
            if ($question === '' && $answer === '') {
                continue; // زبان کاملاً خالی = بدون ترجمه
            }
            if ($question === '' || mb_strlen($question) > FaqRules::QUESTION_MAX
                || $answer === '' || mb_strlen($answer) > FaqRules::ANSWER_MAX) {
                return $fail('admin.errors.faq.translationInvalid', ['locale' => strtoupper($locale)]);
            }
            $translations[$locale] = ['question' => $question, 'answer' => $answer];
        }
        if ($translations === []) {
            return $fail('admin.errors.faq.noTranslation');
        }

        return [['is_published' => $isPublished, 'translations' => $translations], null];
    }

    /** ترجمه‌های فرستاده‌شده رو می‌سازه/به‌روز می‌کنه و زبان‌هایی که نیومدن رو حذف می‌کنه */
    private function syncTranslations(FaqItem $item, array $translations): void
    {
        foreach (BlogRules::LOCALES as $locale) {
            if (isset($translations[$locale])) {
                $item->translations()->updateOrCreate(['locale' => $locale], $translations[$locale]);
            } else {
                $item->translations()->where('locale', $locale)->delete();
            }
        }
    }

    private function row(FaqItem $item): array
    {
        $questions = $item->translations->pluck('question', 'locale');
        $question = '';
        foreach (BlogRules::LOCALES as $locale) {
            if (($questions[$locale] ?? '') !== '') {
                $question = $questions[$locale];
                break;
            }
        }

        return [
            'id' => (int) $item->id,
            'sortOrder' => (int) $item->sort_order,
            'isPublished' => (bool) $item->is_published,
            'question' => $question,
            'locales' => array_values(array_filter(BlogRules::LOCALES, fn (string $l) => $questions->has($l))),
        ];
    }

    private function detail(FaqItem $item): array
    {
        $translations = [];
        foreach ($item->translations as $t) {
            $translations[$t->locale] = ['question' => $t->question, 'answer' => $t->answer];
        }

        return $this->row($item) + ['translations' => (object) $translations];
    }
}