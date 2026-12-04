<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\StatefulGuard;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class HideSecondaryAuthenticationRoutes
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if($request->routeIs('passkey.login', 'passkey.login-options'), 404);

        if ($request->routeIs('two-factor.login', 'two-factor.login.store')) {
            $userId = $request->session()->get('login.id');
            $model = app(StatefulGuard::class)->getProvider()->getModel();

            abort_unless($userId && $model::query()->whereKey($userId)->exists(), 404);
        }

        return $next($request);
    }
}
