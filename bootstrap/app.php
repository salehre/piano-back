<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // احراز هویت SPA با کوکی (Sanctum): درخواست‌هایی که از دامنه‌های SANCTUM_STATEFUL_DOMAINS میان نشست و CSRF دارن
        $middleware->statefulApi();

        // دسترسی بر اساس نقش: ->middleware('status:admin,support')
        $middleware->alias(['status' => \App\Http\Middleware\EnsureUserStatus::class]);

        // کاربر مسدودشده (از پنل ادمین) به هیچ مسیر API دسترسی نداره؛ و حالت تعمیر (از پنل ادمین) API رو برای همه به‌جز ادمین/پشتیبان می‌بنده
        $middleware->api(append: [\App\Http\Middleware\EnsureNotBlocked::class, \App\Http\Middleware\MaintenanceMode::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();