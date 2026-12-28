<?php

use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Jeffgreco13\FilamentBreezy\Livewire\PasskeyAction;
use Jeffgreco13\FilamentBreezy\Livewire\Passkeys;
use Jeffgreco13\FilamentBreezy\Models\Passkey;
use Jeffgreco13\FilamentBreezy\Tests\Fixtures\SoftwareAuthenticator;
use Jeffgreco13\FilamentBreezy\Tests\Fixtures\TestOtherUser;
use Jeffgreco13\FilamentBreezy\Tests\Fixtures\TestUser;
use Livewire\Livewire;

beforeEach(function () {
    $this->loadLaravelMigrations();

    (include __DIR__.'/../database/migrations/create_breezy_sessions_table.php.stub')->up();
    (include __DIR__.'/../database/migrations/create_passkeys_table.php.stub')->up();

    Schema::create('other_users', function (Blueprint $table) {
        $table->id();
        $table->string('name');
        $table->string('email');
        $table->string('password');
        $table->rememberToken();
        $table->timestamps();
    });

    filament('filament-breezy')->enablePasskeys(relyingPartyName: 'Test', relyingPartyId: 'localhost');

    $attributes = ['name' => 'Test', 'email' => 'test@example.com', 'password' => bcrypt('password')];

    $this->user = TestUser::forceCreate($attributes);
    $this->otherUser = TestOtherUser::forceCreate($attributes);
    $this->authenticator = new SoftwareAuthenticator;
});

function registerPasskey(Authenticatable $user, SoftwareAuthenticator $authenticator): Passkey
{
    test()->actingAs($user);

    Livewire::test(Passkeys::class)
        ->callTableAction('createPasskey', data: ['current_password' => 'password'])
        ->assertHasNoTableActionErrors()
        ->assertActionMounted('namePasskey')
        ->setActionData(['name' => 'My passkey'])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertDispatched('passkeyPropertiesValidated')
        ->call('storePasskey', json_encode($authenticator->register(json_decode(session('passkey-registration-options'), true))));

    Filament::auth()->logout();

    return Passkey::sole();
}

function signInWithPasskey(SoftwareAuthenticator $authenticator): void
{
    $component = Livewire::test(PasskeyAction::class)->call('authenticateWithPasskey');

    $component->call('login', $authenticator->authenticate(json_decode(session('passkey-authentication-options'), true)));

    // Forces the guard to load the user from the session, like a new request.
    auth()->forgetGuards();
}

it('only listens for passkey events on its own component', function () {
    $this->actingAs($this->user);

    // Global listeners stay active after navigating away in SPA mode.
    expect(json_encode(Livewire::test(Passkeys::class)->effects['scripts']))
        ->toContain('$wire.on(')
        ->not->toContain('Livewire.on(');
});

it('does not continue to the passkey name without the correct password', function (array $data) {
    $this->actingAs($this->user);

    Livewire::test(Passkeys::class)
        ->callTableAction('createPasskey', data: $data)
        ->assertHasTableActionErrors(['current_password'])
        ->assertNotDispatched('passkeyPropertiesValidated');

    expect(session()->has('auth.password_confirmed_at'))->toBeFalse();
})->with([
    'missing' => [[]],
    'incorrect' => [['current_password' => 'incorrect']],
]);

it('asks for the password when the browser skips to the passkey name', function () {
    $this->actingAs($this->user);

    Livewire::test(Passkeys::class)
        ->callAction('namePasskey', data: ['name' => 'My passkey'])
        ->assertActionMounted([TestAction::make('createPasskey')->table()])
        ->assertNotDispatched('passkeyPropertiesValidated')
        ->call('storePasskey', json_encode($this->authenticator->register(['rp' => ['id' => 'localhost'], 'challenge' => 'x'])));

    expect(session()->has('passkey-registration-options'))->toBeFalse()
        ->and(Passkey::count())->toBe(0);
});

it('does not ask for the password again after a recent confirmation', function () {
    $this->actingAs($this->user);
    session(['auth.password_confirmed_at' => time()]);

    Livewire::test(Passkeys::class)
        ->mountTableAction('createPasskey')
        ->assertActionMounted('namePasskey');
});

it('adds a passkey with the current password and signs in with it', function () {
    $passkey = registerPasskey($this->user, $this->authenticator);

    expect($passkey->name)->toBe('My passkey')
        ->and($passkey->authenticatable->is($this->user))->toBeTrue();

    signInWithPasskey($this->authenticator);

    expect(Filament::auth()->user()?->is($this->user))->toBeTrue();
});

it('does not sign in with a passkey of a user the panel guard does not know', function () {
    expect($this->otherUser->getKey())->toBe($this->user->getKey());

    registerPasskey($this->otherUser, $this->authenticator);
    signInWithPasskey($this->authenticator);

    expect(Filament::auth()->user())->toBeNull();
});
