<?php

use App\Http\Middleware\EnsureStudentPasswordChanged;
use App\Http\Middleware\EnsureTwoFactorEnabled;
use App\Http\Middleware\EnsureUserHasRole;
use App\Http\Middleware\EnsureUserIsSuperAdmin;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\LockToKiosk;
use App\Http\Middleware\SecureStudentSession;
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
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        // First, so a kiosk PC turns other pages away before any login redirect.
        $middleware->web(prepend: [
            LockToKiosk::class,
        ]);

        // No AddLinkHeadersForPreloadedAssets: @vite already puts the preload
        // tags in the page, and the extra Link header pushed responses past
        // Hostinger's ~8 KB header limit (500 errors on / , /maps, /login).
        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
        ]);

        $middleware->alias([
            'super_admin' => EnsureUserIsSuperAdmin::class,
            'role' => EnsureUserHasRole::class,
            'two_factor' => EnsureTwoFactorEnabled::class,
            'student.password_changed' => EnsureStudentPasswordChanged::class,
            'student.secure' => SecureStudentSession::class,
        ]);

        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('student', 'student/*')
            ? route('student.login', $request->boolean('kiosk') ? ['kiosk' => 1] : [])
            : route('login'));

        $middleware->redirectUsersTo(fn (Request $request) => $request->is('student', 'student/*')
            ? route('student.grades')
            : route('dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
