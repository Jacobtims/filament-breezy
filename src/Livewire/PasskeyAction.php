<?php

namespace Jeffgreco13\FilamentBreezy\Livewire;

use Filament\Facades\Filament;
use Illuminate\Auth\SessionGuard;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Session;
use Illuminate\View\View;
use Jeffgreco13\FilamentBreezy\BreezyCore;
use Jeffgreco13\FilamentBreezy\Events\PasskeyUsedToAuthenticate;
use Jeffgreco13\FilamentBreezy\Models\Passkey;
use Livewire\Component;
use Livewire\Features\SupportRedirects\Redirector;

class PasskeyAction extends Component
{
    public bool $autoPrompt = false;

    public function mount(): void
    {
        $this->autoPrompt = filament('filament-breezy')->autoPromptPasskeys();
    }

    public function authenticateWithPasskey(): void
    {
        /** @var BreezyCore $plugin */
        $plugin = filament('filament-breezy');

        $options = $plugin->generatePasskeyAuthenticationOptions();

        // Kept on the server, so that the browser cannot choose or reuse a challenge.
        session()->put('passkey-authentication-options', $options);

        $this->dispatch('authenticate-with-passkey', $options);
    }

    public function login(array $startAuthenticationResponse): RedirectResponse|Redirector
    {
        $options = session()->pull('passkey-authentication-options');

        if (! $options) {
            return $this->invalidPasskeyResponse();
        }

        $startAuthenticationResponse = json_encode($startAuthenticationResponse);

        /** @var BreezyCore $plugin */
        $plugin = filament('filament-breezy');

        $passkey = $plugin->findPasskeyToAuthenticate(
            $startAuthenticationResponse,
            $options,
        );

        if (! $passkey || ! $this->belongsToPanelGuard($passkey)) {
            return $this->invalidPasskeyResponse();
        }

        // Authenticate using Filament's panel auth guard
        Filament::auth()->login($passkey->authenticatable);
        Session::regenerate();

        event(new PasskeyUsedToAuthenticate($passkey));

        return redirect()->intended(Filament::getUrl());
    }

    // The session only stores the user ID, which can belong to a different user in another user model.
    protected function belongsToPanelGuard(Passkey $passkey): bool
    {
        /** @var (Authenticatable&Model)|null $user */
        $user = $passkey->authenticatable;

        if (! $user) {
            return false;
        }

        /** @var SessionGuard $guard */
        $guard = Filament::auth();

        $guardUser = $guard->getProvider()->retrieveById($user->getAuthIdentifier());

        return $guardUser instanceof Model && $guardUser->is($user);
    }

    protected function invalidPasskeyResponse(): RedirectResponse|Redirector
    {
        return back()->with('authenticatePasskey::message', __('filament-breezy::default.passkeys.invalid'));
    }

    public function render(): View
    {
        return view('filament-breezy::livewire.passkey-action');
    }
}
