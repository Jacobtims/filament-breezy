<?php

namespace Jeffgreco13\FilamentBreezy\Tests\Fixtures;

use Filament\Panel;

class TestPrefixedTenantPanelProvider extends TestForcedTenantPanelProvider
{
    protected string $id = 'prefixed-tenant-panel';

    public function panel(Panel $panel): Panel
    {
        return parent::panel($panel)
            ->tenant(TestTenant::class, slugAttribute: 'slug')
            ->tenantRoutePrefix('team');
    }
}
