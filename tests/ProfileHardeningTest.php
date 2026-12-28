<?php

use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Jeffgreco13\FilamentBreezy\Livewire\Passkeys;
use Jeffgreco13\FilamentBreezy\Livewire\PersonalInfo;
use Jeffgreco13\FilamentBreezy\Livewire\TwoFactorAuthentication;
use Jeffgreco13\FilamentBreezy\Livewire\UpdatePassword;
use Jeffgreco13\FilamentBreezy\Tests\Fixtures\TestTenant;
use Jeffgreco13\FilamentBreezy\Tests\Fixtures\TestTenantUser;
use Livewire\Exceptions\MethodNotFoundException;
use Livewire\Features\SupportComputed\CannotCallComputedDirectlyException;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    config()->set('auth.providers.users.model', TestTenantUser::class);

    $this->loadLaravelMigrations();

    (include __DIR__.'/../database/migrations/create_breezy_sessions_table.php.stub')->up();
    (include __DIR__.'/../database/migrations/create_passkeys_table.php.stub')->up();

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
    [TwoFactorAuthentication::class, 'user', 2],
    [UpdatePassword::class, 'user', 2],
    [Passkeys::class, 'user', 2],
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

it('does not let the browser call the methods that return two factor secrets', function (string $method) {
    Livewire::test(TwoFactorAuthentication::class)->call($method);
})->with(['twoFactorSecret', 'recoveryCodes'])->throws(CannotCallComputedDirectlyException::class);

it('does not expose legacy getters for two factor secrets', function (string $method) {
    Livewire::test(TwoFactorAuthentication::class)->call($method);
})->with(['getTwoFactorSecretProperty', 'getRecoveryCodesProperty'])->throws(MethodNotFoundException::class);

it('shows the setup key and recovery codes while setting up two factor', function () {
    $this->user->enableTwoFactorAuthentication();

    Livewire::test(TwoFactorAuthentication::class)
        ->assertSee($this->user->breezySession->two_factor_secret)
        ->assertSee($this->user->breezySession->two_factor_recovery_codes);
});

it('supports the snake case secret property in published views', function () {
    $component = Livewire::test(TwoFactorAuthentication::class)->instance();

    expect($component->two_factor_secret)->toBe($this->user->breezySession->two_factor_secret);
});

it('does not treat a missing or different session marker as a valid two factor session', function () {
    expect($this->user->hasValidTwoFactorSession())->toBeFalse();

    session(['breezy_session_id' => md5('other')]);
    expect($this->user->hasValidTwoFactorSession())->toBeFalse();

    $this->user->setTwoFactorSession();
    expect($this->user->hasValidTwoFactorSession())->toBeTrue();
});
