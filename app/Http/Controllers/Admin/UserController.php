<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Recording;
use App\Models\Subscription;
use App\Models\User;
use App\Support\AdminUserView;
use App\Support\ApiError;
use App\Support\AuthRules;
use App\Support\UserStatus;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserController extends Controller
{
    private const PER_PAGE_OPTIONS = [10, 20, 50, 100];

    private const SEARCH_MAX = 100;

    /** نام فیلد مرتب‌سازی فرانت → ستون دیتابیس */
    private const SORTS = ['createdAt' => 'created_at', 'name' => 'display_name', 'phone' => 'phone'];

    /**
     * فهرست کاربران با جستجو، فیلتر و صفحه‌بندی سمت سرور.
     * query: q (نام/شماره/ایمیل)، status، blocked (1 = فقط مسدودشده‌ها)، plan (premium|free)، sort (createdAt|name|phone)، dir (asc|desc)، page، perPage
     */
    public function index(Request $request): JsonResponse
    {
        $now = DateTimeImmutable::createFromInterface(now());

        $query = User::query()->select(['id', 'phone', 'phone_verified_at', 'display_name', 'email', 'status', 'avatar_path', 'blocked_at', 'created_at']);

        $q = AuthRules::jsTrim(AuthRules::asString($request->query('q')));
        $q = mb_substr($q, 0, self::SEARCH_MAX);
        if ($q !== '') {
            $nameLike = '%'.addcslashes($q, '%_\\').'%';
            $phoneLike = '%'.addcslashes(AuthRules::normalizeDigits($q), '%_\\').'%';
            $query->where(function ($w) use ($nameLike, $phoneLike) {
                $w->where('phone', 'like', $phoneLike)
                    ->orWhere('display_name', 'like', $nameLike)
                    ->orWhere('email', 'like', $nameLike);
            });
        }

        $status = AuthRules::asString($request->query('status'));
        if (UserStatus::isValid($status)) {
            $query->where('status', $status);
        }

        // فقط حساب‌های مسدودشده: ?blocked=1
        if (AuthRules::asString($request->query('blocked')) === '1') {
            $query->whereNotNull('blocked_at');
        }

        $plan = AuthRules::asString($request->query('plan'));
        if ($plan === 'premium' || $plan === 'free') {
            $premiumIds = Subscription::select('user_id')->where('expires_at', '>', $now);
            $plan === 'premium' ? $query->whereIn('id', $premiumIds) : $query->whereNotIn('id', $premiumIds);
        }

        $sort = self::SORTS[AuthRules::asString($request->query('sort'))] ?? 'created_at';
        $dir = AuthRules::asString($request->query('dir')) === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sort, $dir)->orderBy('id', $dir);

        $perPage = (int) $request->query('perPage');
        $perPage = in_array($perPage, self::PER_PAGE_OPTIONS, true) ? $perPage : 20;

        $page = $query->paginate($perPage);
        $users = collect($page->items());
        $subs = Subscription::whereIn('user_id', $users->pluck('id'))->get()->keyBy('user_id');

        return response()->json([
            'data' => $users->map(fn (User $u) => AdminUserView::row($u, $subs->get($u->id), $now))->all(),
            'meta' => [
                'page' => $page->currentPage(),
                'perPage' => $page->perPage(),
                'total' => $page->total(),
                'lastPage' => max(1, $page->lastPage()),
            ],
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $user = User::find($id);
        if ($user === null) {
            return ApiError::response(AuthRules::ref('admin.errors.userNotFound'), 404);
        }

        // کد ملی و آدرس فقط برای ادمین (پشتیبان خالی می‌بینه)
        return response()->json(['user' => AdminUserView::detailFor($user, $request->user()->isAdmin())]);
    }

    /** عکس پروفایل کاربر برای پنل (ادمین و پشتیبان). فایل روی دیسک private می‌مونه و فقط از این مسیر خونده می‌شه */
    public function avatar(int $id): StreamedResponse
    {
        $path = User::whereKey($id)->value('avatar_path');
        $disk = Storage::disk('local');
        if ($path === null || $path === '' || ! $disk->exists($path)) {
            abort(404);
        }

        return $disk->response($path, null, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** حذف عکس پروفایل کاربر (مثلاً عکس نامناسب)؛ فقط ادمین */
    public function removeAvatar(int $id): JsonResponse
    {
        $user = User::find($id);
        if ($user === null) {
            return ApiError::response(AuthRules::ref('admin.errors.userNotFound'), 404);
        }

        $path = $user->avatar_path;
        $user->avatar_path = null;
        $user->save();
        if ($path !== null && $path !== '') {
            Storage::disk('local')->delete($path);
        }

        return response()->json(['user' => AdminUserView::detailFor($user)]);
    }

    /** ویرایش پروفایل و نقش (فقط ادمین). همیشه هر چهار فیلد displayName/email/country/status فرستاده می‌شه */
    public function update(Request $request, int $id): JsonResponse
    {
        $user = User::find($id);
        if ($user === null) {
            return ApiError::response(AuthRules::ref('admin.errors.userNotFound'), 404);
        }

        $input = $request->json()->all();
        // ConvertEmptyStringsToNull رشته‌ی خالی JSON رو null می‌کنه؛ برای این فیلدها همون «خالی» حسابه
        foreach (['displayName', 'email', 'country'] as $field) {
            if (array_key_exists($field, $input) && $input[$field] === null) {
                $input[$field] = '';
            }
        }
        foreach (['displayName', 'email', 'country', 'status'] as $field) {
            if (! isset($input[$field]) || ! is_string($input[$field])) {
                return ApiError::response(AuthRules::ref('admin.errors.invalid'), 422);
            }
        }

        $invalid = AuthRules::ref('admin.errors.invalid');
        $error = AuthRules::validateDisplayName($input['displayName'])
            ?? AuthRules::validateEmail($input['email'])
            ?? (AuthRules::length(AuthRules::jsTrim($input['country'])) > AuthRules::COUNTRY_MAX ? $invalid : null)
            ?? (UserStatus::isValid($input['status']) ? null : $invalid);
        if ($error !== null) {
            return ApiError::response($error, 422);
        }

        // جلوی قفل‌شدن بیرون از پنل: ادمین نقش خودش رو عوض نمی‌کنه
        if ((int) $user->id === (int) $request->user()->id && $input['status'] !== $user->status) {
            return ApiError::response(AuthRules::ref('admin.errors.cannotChangeOwnStatus'), 422);
        }

        $orNull = static fn (string $v): ?string => $v === '' ? null : $v;
        $user->fill([
            'display_name' => AuthRules::jsTrim($input['displayName']),
            'email' => $orNull(AuthRules::jsTrim($input['email'])),
            'country' => $orNull(AuthRules::jsTrim($input['country'])),
        ]);
        // status عمداً توی fillable نیست (جلوی mass-assignment)
        $user->status = $input['status'];
        $user->save();

        Cache::forget('admin:stats');

        return response()->json(['user' => AdminUserView::detailFor($user)]);
    }

    /** حذف کامل کاربر و داده‌هاش (فقط ادمین). حساب ادمین حذف نمی‌شه؛ اول باید نقشش عوض بشه */
    public function destroy(int $id): JsonResponse|Response
    {
        $user = User::find($id);
        if ($user === null) {
            return ApiError::response(AuthRules::ref('admin.errors.userNotFound'), 404);
        }
        if ($user->status === UserStatus::ADMIN) {
            return ApiError::response(AuthRules::ref('admin.errors.cannotDeleteAdmin'), 422);
        }

        // فایل‌های روی دیسک (صدای ضبط‌ها و عکس پروفایل)؛ ردیف‌های دیتابیس با cascade پاک می‌شن
        $files = Recording::where('user_id', $user->id)->whereNotNull('audio_path')->pluck('audio_path')->all();
        if ($user->avatar_path !== null && $user->avatar_path !== '') {
            $files[] = $user->avatar_path;
        }

        DB::transaction(function () use ($user) {
            DB::table('sessions')->where('user_id', $user->id)->delete(); // خروج از همه‌ی دستگاه‌ها
            $user->delete();
        });

        Storage::disk('local')->delete($files);
        Cache::forget('admin:stats');

        return response()->noContent();
    }
}