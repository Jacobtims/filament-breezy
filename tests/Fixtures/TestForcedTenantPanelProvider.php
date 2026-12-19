<?php

namespace Jeffgreco13\FilamentBreezy\Tests\Fixtures;

class TestForcedTenantPanelProvider extends TestTenantPanelProvider
{
    protected string $id = 'forced-tenant-panel';

    protected bool $forceTwoFactor = true;
}
