<?php

namespace Jeffgreco13\FilamentBreezy\Middleware;

use Closure;
use Illuminate\Http\Request;
use Jeffgreco13\FilamentBreezy\BreezyCore;
use Symfony\Component\HttpFoundation\Response;

class MustTwoFactor
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request):Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (
            filament()->auth()->check() &&
            ! str($request->route()->getName())->contains('logout')
        ) {
            /** @var BreezyCore $breezy */
            $breezy = filament('filament-breezy');
            $panel = filament()->getCurrentOrDefaultPanel();
            $user = filament()->auth()->user();

            $myProfileRouteName = $panel->generateRouteName('pages.'.$breezy->slug());

            if ($breezy->shouldForceTwoFactor() && ! $request->routeIs($myProfileRouteName)) {
                if (! $panel->hasTenancy()) {
                    return redirect()->route($myProfileRouteName);
                }

                $tenant = $request->route()->parameter('tenant') ?? filament()->getUserDefaultTenant($user);

                // The profile page lives under a tenant, so a user without one must be able to register a tenant first.
                if (! $tenant) {
                    return $next($request);
                }

                return redirect()->route($myProfileRouteName, ['tenant' => $tenant]);
            }

            if ($user->hasConfirmedTwoFactor() && ! $user->hasValidTwoFactorSession()) {
                return redirect()->route($panel->generateRouteName('auth.two-factor'), ['next' => $request->getRequestUri()]);
            }
        }

        // Fall through
        return $next($request);
    }
}
