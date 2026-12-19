<?php

use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Jeffgreco13\FilamentBreezy\Tests\Fixtures\TestTenant;
use Jeffgreco13\FilamentBreezy\Tests\Fixtures\TestTenantUser;

beforeEach(function () {
    config()->set('auth.providers.users.model', TestTenantUser::class);

    $this->loadLaravelMigrations();

    (include __DIR__.'/../database/migrations/create_breezy_sessions_table.php.stub')->up();

    Schema::create('tenants', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->timestamps();
    });

    Filament::setCurrentPanel(Filament::getPanel('tenant-panel'));

    $this->user = TestTenantUser::forceCreate([
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => bcrypt('password'),
    ]);

    $this->actingAs($this->user);
});

function confirmTwoFactorWithoutSession(TestTenantUser $user): void
{
    $user->enableTwoFactorAuthentication();
    $user->breezySession->confirm();
}

it('challenges routes without a tenant', function (string $path) {
    TestTenant::create(['name' => 'Tenant']);
    confirmTwoFactorWithoutSession($this->user);

    $this->get($path)->assertRedirect(
        route('filament.tenant-panel.auth.two-factor.tenantless', ['next' => $path])
    );
})->with([
    'tenant registration' => '/tenant-panel/new',
    'profile' => '/tenant-panel/profile',
    'panel root' => '/tenant-panel',
]);

it('challenges routes with a tenant', function () {
    $tenant = TestTenant::create(['name' => 'Tenant']);
    confirmTwoFactorWithoutSession($this->user);

    $this->get("/tenant-panel/{$tenant->id}")->assertRedirect(
        route('filament.tenant-panel.auth.two-factor', ['tenant' => $tenant->id, 'next' => "/tenant-panel/{$tenant->id}"])
    );
});

it('renders the challenge without a tenant', function () {
    confirmTwoFactorWithoutSession($this->user);

    $this->get('/tenant-panel/two-factor-authentication?next=/tenant-panel/new')
        ->assertOk()
        ->assertSee(__('filament-breezy::default.two_factor.heading'));
});

it('allows routes without a tenant once the challenge has been passed', function () {
    confirmTwoFactorWithoutSession($this->user);
    $this->user->setTwoFactorSession();

    $this->get('/tenant-panel/new')->assertOk();
});

it('allows routes without a tenant when two factor is not enabled', function () {
    $this->get('/tenant-panel/new')->assertOk();
});

it('enforces enrollment on routes without a tenant', function (string $path) {
    $tenant = TestTenant::create(['name' => 'Tenant']);

    $this->get($path)->assertRedirect("/forced-tenant-panel/{$tenant->id}/my-profile");
})->with([
    'tenant registration' => '/forced-tenant-panel/new',
    'profile' => '/forced-tenant-panel/profile',
]);

it('lets a user without tenants register one before enforcing enrollment', function () {
    $this->get('/forced-tenant-panel/new')->assertOk();
});
