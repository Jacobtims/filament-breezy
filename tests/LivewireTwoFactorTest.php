<?php

use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Jeffgreco13\FilamentBreezy\Tests\Fixtures\TestTenant;
use Jeffgreco13\FilamentBreezy\Tests\Fixtures\TestTenantUser;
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
    $this->user = createPersistentTwoFactorUser('test@example.com');
    $this->actingAs($this->user);
});

function createPersistentTwoFactorUser(string $email): TestTenantUser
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

function sendLivewireUpdate(object $test, string $html, string $component): TestResponse
{
    preg_match_all('/wire:snapshot="([^"]*)"/', $html, $matches);

    $snapshot = collect($matches[1])
        ->map(fn (string $snapshot): string => html_entity_decode($snapshot, ENT_QUOTES))
        ->first(fn (string $snapshot): bool => json_decode($snapshot, true)['memo']['name'] === $component);

    return $test->withHeaders(['X-Livewire' => 'true'])->postJson(Livewire::getUpdateUri(), [
        'components' => [['snapshot' => $snapshot, 'updates' => [], 'calls' => []]],
    ]);
}

it('challenges livewire updates until two factor has been passed', function () {
    $path = "/tenant-panel/{$this->tenant->id}/my-profile";

    $this->user->setTwoFactorSession();
    $html = $this->get($path)->assertOk()->getContent();

    sendLivewireUpdate($this, $html, 'personal_info')->assertOk();

    // Livewire remembers the last checked route until the end of a request.
    Livewire::flushState();
    session()->forget('breezy_session_id');

    expect(sendLivewireUpdate($this, $html, 'personal_info')->assertRedirect()->headers->get('Location'))
        ->toContain('two-factor-authentication');
});
