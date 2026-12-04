<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\HideSecondaryAuthenticationRoutes;
use App\Http\Middleware\EnsureRecruitmentPermission;
use App\Http\Middleware\EnsureRecruitmentUser;
use App\Http\Middleware\SetTeamUrlDefaults;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'recruitment.user' => EnsureRecruitmentUser::class,
            'recruitment.permission' => EnsureRecruitmentPermission::class,
        ]);

        // Derrière Caddy (TLS) : faire confiance aux en-têtes X-Forwarded-*.
        $middleware->trustProxies(at: '*');

        // Cookies écrits par le navigateur (pas par Laravel) : non chiffrés.
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'dym_cookie_consent']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            SetTeamUrlDefaults::class,
            HideSecondaryAuthenticationRoutes::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Throwable $exception, Request $request) {
            $isNotFound = $exception instanceof HttpExceptionInterface
                && $exception->getStatusCode() === 404;

            if (! $request->expectsJson()
                && ($exception instanceof AuthenticationException || $isNotFound)) {
                return Inertia::render('errors/404')
                    ->toResponse($request)
                    ->setStatusCode(404);
            }

            return null;
        });

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
