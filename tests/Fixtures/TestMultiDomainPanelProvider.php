<?php

namespace Jeffgreco13\FilamentBreezy\Tests\Fixtures;

use Filament\Panel;

class TestMultiDomainPanelProvider extends TestForcedTenantPanelProvider
{
    protected string $id = 'multi-domain-panel';

    public function panel(Panel $panel): Panel
    {
        return parent::panel($panel)
            ->domains(['one.example.test', 'two.example.test']);
    }
}
