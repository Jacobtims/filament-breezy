<?php

namespace Jeffgreco13\FilamentBreezy\Tests\Fixtures;

use Filament\Pages\Tenancy\RegisterTenant;

class TestRegisterTenant extends RegisterTenant
{
    public static function getLabel(): string
    {
        return 'Register tenant';
    }
}
