<?php

namespace Jeffgreco13\FilamentBreezy\Tests\Fixtures;

use Filament\Panel;

class TestTenantDomainPanelProvider extends TestTenantPanelProvider
{
    protected string $id = 'tenant-domain-panel';

    public function panel(Panel $panel): Panel
    {
        return parent::panel($panel)
            ->tenant(TestTenant::class, slugAttribute: 'slug')
            ->tenantDomain('{tenant:slug}.example.test');
    }
}
