<?php

namespace Jeffgreco13\FilamentBreezy\Tests\Fixtures;

use Filament\Http\Middleware\Authenticate;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Jeffgreco13\FilamentBreezy\BreezyCore;

class TestTenantPanelProvider extends PanelProvider
{
    protected string $id = 'tenant-panel';

    protected bool $forceTwoFactor = false;

    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id($this->id)
            ->path($this->id)
            ->login()
            ->profile()
            ->tenant(TestTenant::class)
            ->tenantRegistration(TestRegisterTenant::class)
            ->pages([Dashboard::class])
            ->middleware([
                StartSession::class,
                ShareErrorsFromSession::class,
                SubstituteBindings::class,
            ])
            ->authMiddleware([Authenticate::class])
            ->plugin(
                BreezyCore::make()
                    ->myProfile()
                    ->enableTwoFactorAuthentication(force: $this->forceTwoFactor)
            );
    }
}
