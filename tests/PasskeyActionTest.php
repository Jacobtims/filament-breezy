<?php

use Jeffgreco13\FilamentBreezy\Livewire\PasskeyAction;
use Livewire\Livewire;

it('keeps the passkey challenge on the server', function () {
    $component = Livewire::test(PasskeyAction::class)
        ->call('authenticateWithPasskey')
        ->assertDispatched('authenticate-with-passkey');

    expect(session('passkey-authentication-options'))->toBeJson()
        ->and($component->instance()->all())->not->toHaveKey('passkeyAuthenticationOptions');
});

it('uses the issued passkey challenge only once', function () {
    session()->put('passkey-authentication-options', 'issued-options');

    $plugin = Mockery::mock(filament('filament-breezy'))->makePartial();
    $plugin->shouldReceive('findPasskeyToAuthenticate')->once()->with(Mockery::type('string'), 'issued-options')->andReturnNull();
    filament()->getCurrentOrDefaultPanel()->plugin($plugin);

    Livewire::test(PasskeyAction::class)->call('login', [])->call('login', []);

    expect(session()->has('passkey-authentication-options'))->toBeFalse();
    $this->assertGuest();
});

it('asks for user verification by default when signing in', function () {
    $options = json_decode(filament('filament-breezy')->generatePasskeyAuthenticationOptions(), true);

    expect($options['userVerification'])->toBe('preferred');
});
