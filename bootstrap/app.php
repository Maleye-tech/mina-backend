<?php

use App\Http\Middleware\AddEtagHeader;
use App\Http\Middleware\EnsureProfessionalIsVerified;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;
use Modules\Auth\Http\Middleware\EnsureUserHasCurrentConsent;
use Modules\Auth\Http\Middleware\EnsureUserHasRole;
use Modules\Library\Http\Middleware\EnsureLibraryEnabled;
use Modules\Subscriptions\Http\Middleware\EnsureSubscribed;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_PROTO,
        );

        $middleware->alias([
            'abilities' => CheckAbilities::class,
            'consent' => EnsureUserHasCurrentConsent::class,
            'role' => EnsureUserHasRole::class,
            'professional.verified' => EnsureProfessionalIsVerified::class,
            'subscribed' => EnsureSubscribed::class,
            'etag' => AddEtagHeader::class,
        ]);

        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: EnsureLibraryEnabled::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
