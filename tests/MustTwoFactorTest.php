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
        $table->string('slug')->nullable();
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
        route('filament.tenant-panel.auth.two-factor', ['next' => $path])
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
        route('filament.tenant-panel.auth.two-factor', ['next' => "/tenant-panel/{$tenant->id}"])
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

it('redirects guests from the challenge to the login page', function (string $panelId) {
    auth()->logout();

    $this->get("/{$panelId}/two-factor-authentication")->assertRedirect("/{$panelId}/login");
})->with([
    'without tenancy' => 'admin',
    'with tenancy' => 'tenant-panel',
    'with a tenant route prefix' => 'prefixed-tenant-panel',
]);

it('supports a tenant route prefix and slug', function () {
    Filament::setCurrentPanel(Filament::getPanel('prefixed-tenant-panel'));
    TestTenant::create(['name' => 'Tenant', 'slug' => 'acme']);

    $path = '/prefixed-tenant-panel/team/acme';

    $this->get($path)->assertRedirect("{$path}/my-profile");
    $this->get('/prefixed-tenant-panel/new')->assertRedirect("{$path}/my-profile");

    confirmTwoFactorWithoutSession($this->user);

    $this->get($path)->assertRedirect('/prefixed-tenant-panel/two-factor-authentication?next='.urlencode($path));
});

it('keeps the tenant domain when challenging', function () {
    Filament::setCurrentPanel(Filament::getPanel('tenant-domain-panel'));
    TestTenant::create(['name' => 'Tenant', 'slug' => 'acme']);
    confirmTwoFactorWithoutSession($this->user);

    $url = 'http://acme.example.test/tenant-domain-panel';

    $this->get("{$url}/my-profile")
        ->assertRedirect("{$url}/two-factor-authentication?next=".urlencode('/tenant-domain-panel/my-profile'));
    $this->get("{$url}/two-factor-authentication")->assertOk();
});

it('keeps the domain of panels with multiple domains', function () {
    Filament::setCurrentPanel(Filament::getPanel('multi-domain-panel'));
    $tenant = TestTenant::create(['name' => 'Tenant']);

    $url = 'http://one.example.test/multi-domain-panel';

    $this->get("{$url}/{$tenant->id}")->assertRedirect("{$url}/{$tenant->id}/my-profile");
    $this->get("{$url}/{$tenant->id}/my-profile")->assertOk();

    confirmTwoFactorWithoutSession($this->user);

    $this->get("{$url}/{$tenant->id}")
        ->assertRedirect("{$url}/two-factor-authentication?next=".urlencode("/multi-domain-panel/{$tenant->id}"));
});
