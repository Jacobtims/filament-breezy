<?php

use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Jeffgreco13\FilamentBreezy\Livewire\PersonalInfo;
use Jeffgreco13\FilamentBreezy\Livewire\TwoFactorAuthentication;
use Jeffgreco13\FilamentBreezy\Tests\Fixtures\TestTenant;
use Jeffgreco13\FilamentBreezy\Tests\Fixtures\TestTenantUser;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    config()->set('auth.providers.users.model', TestTenantUser::class);

    $this->loadLaravelMigrations();

    (include __DIR__.'/../database/migrations/create_breezy_sessions_table.php.stub')->up();

    Schema::create('tenants', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('slug')->nullable();
        $table->timestamps();
    });

    Filament::setCurrentPanel(Filament::getPanel('tenant-panel'));

    $this->tenant = TestTenant::create(['name' => 'Tenant']);
    $this->user = createHardeningUser('test@example.com');
    $this->actingAs($this->user);
});

function createHardeningUser(string $email): TestTenantUser
{
    $user = TestTenantUser::forceCreate([
        'name' => 'Test User',
        'email' => $email,
        'password' => bcrypt('password'),
    ]);

    $user->enableTwoFactorAuthentication();
    $user->breezySession->confirm();

    return $user;
}

it('does not let the browser change internal properties', function (string $component, string $property, mixed $value) {
    Livewire::test($component)->set($property, $value);
})->with([
    [PersonalInfo::class, 'userClass', 'Other'],
    [PersonalInfo::class, 'only', ['name', 'password']],
    [TwoFactorAuthentication::class, 'showRecoveryCodes', true],
])->throws(CannotUpdateLockedPropertyException::class);

it('only shows recovery codes after confirming the password', function () {
    Livewire::test(TwoFactorAuthentication::class)
        ->call('toggleRecoveryCodes')
        ->assertSet('showRecoveryCodes', false);

    session(['auth.password_confirmed_at' => time()]);

    Livewire::test(TwoFactorAuthentication::class)
        ->call('toggleRecoveryCodes')
        ->assertSet('showRecoveryCodes', true);
});

it('does not return the qr code once two factor is confirmed', function () {
    Livewire::test(TwoFactorAuthentication::class)->call('getTwoFactorQrCode')->assertForbidden();
});
