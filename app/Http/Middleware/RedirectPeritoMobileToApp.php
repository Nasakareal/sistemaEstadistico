<?php

namespace App\Http\Middleware;

use App\Models\Role;
use App\Support\MobileAppPlatform;
use Closure;
use Illuminate\Http\Request;

class RedirectPeritoMobileToApp
{
    public function handle(Request $request, Closure $next)
    {
        if (!$this->isEligibleRequest($request)) {
            return $next($request);
        }

        $user = $request->user();

        if (
            !$user
            || (int) ($user->unidad_id ?? 0) !== Role::UNIDAD_SINIESTROS_ID
            || !$user->hasRole('Perito')
        ) {
            return $next($request);
        }

        $response = redirect()->route('mobile_app.open');
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('Vary', 'User-Agent, Cookie');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    private function isEligibleRequest(Request $request): bool
    {
        if (!config('mobile_app.force_perito_siniestros', false)) {
            return false;
        }

        if (
            !$request->isMethod('GET')
            || $request->expectsJson()
            || $request->ajax()
            || $request->is('api/*')
            || $request->is('abrir-app')
            || $request->routeIs('mobile_app.open')
        ) {
            return false;
        }

        return MobileAppPlatform::detect($request) !== null;
    }
}
