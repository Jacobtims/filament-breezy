<?php

namespace Jeffgreco13\FilamentBreezy\Middleware;

use Closure;
use Filament\Panel;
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

            $hasTenancy = filament()->hasTenancy();
            $tenant = $hasTenancy ? $request->route()->parameter('tenant') : null;

            $myProfileRouteName = 'filament.'.$panel->getId().'.pages.'.$breezy->slug();

            if ($breezy->shouldForceTwoFactor() && ! $request->routeIs($myProfileRouteName)) {
                $profileTenant = $hasTenancy ? ($tenant ?? filament()->getUserDefaultTenant($user)) : null;

                // The profile page lives under a tenant, so a user without one must be able to register a tenant first.
                if ($hasTenancy && ! $profileTenant) {
                    return $next($request);
                }

                return redirect()->route($myProfileRouteName, $hasTenancy ? ['tenant' => $profileTenant] : []);
            }

            if ($user->hasConfirmedTwoFactor() && ! $user->hasValidTwoFactorSession()) {
                return redirect($this->getTwoFactorUrl($request, $panel, $tenant));
            }
        }

        // Fall through
        return $next($request);
    }

    protected function getTwoFactorUrl(Request $request, Panel $panel, mixed $tenant): string
    {
        $next = $request->getRequestUri();

        if ($panel->hasTenancy() && ! $tenant) {
            return route($panel->generateRouteName('auth.two-factor.tenantless'), ['next' => $next]);
        }

        return route('filament.'.$panel->getId().'.auth.two-factor', [
            ...($tenant ? ['tenant' => $tenant] : []),
            'next' => $next,
        ]);
    }
}
