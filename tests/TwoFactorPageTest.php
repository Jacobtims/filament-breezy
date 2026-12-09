<?php

use Jeffgreco13\FilamentBreezy\Pages\TwoFactorPage;
use Jeffgreco13\FilamentBreezy\Tests\Fixtures\TestUser;
use Livewire\Livewire;

beforeEach(function () {
    $this->loadLaravelMigrations();

    (include __DIR__.'/../database/migrations/create_breezy_sessions_table.php.stub')->up();

    $this->actingAs(TestUser::forceCreate([
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => bcrypt('password'),
    ]));
});

it('labels the submit button with the authenticate action label', function () {
    app()->setLocale('pt_BR');

    Livewire::test(TwoFactorPage::class)
        ->assertActionExists('authenticate')
        ->assertActionHasLabel('authenticate', __('filament-panels::auth/pages/login.form.actions.authenticate.label'))
        ->assertSee(__('filament-panels::auth/pages/login.form.actions.authenticate.label'))
        ->assertDontSee(__('filament-breezy::default.fields.login'))
        ->assertDontSee('filament-panels::');
});

it('submits the form to the authenticate method', function () {
    Livewire::test(TwoFactorPage::class)
        ->assertSeeHtml('wire:submit="authenticate"');
});

function invalidTwoFactorCode(): string
{
    $engine = filament('filament-breezy')->getEngine();
    $secret = auth()->user()->breezySession->two_factor_secret;

    $code = 0;

    while ($engine->verifyKey($secret, $candidate = str_pad((string) $code, 6, '0', STR_PAD_LEFT), 4)) {
        $code++;
    }

    return $candidate;
}

it('shows a translated message when too many codes are submitted', function () {
    $this->freezeTime();

    auth()->user()->enableTwoFactorAuthentication();

    $code = invalidTwoFactorCode();

    $component = Livewire::test(TwoFactorPage::class);

    foreach (range(1, 6) as $attempt) {
        $component->set('data.code', $code)->call('authenticate');
    }

    expect($component->errors()->get('data.code'))->toBe(['Please try again in 60 seconds.']);

    $component
        ->assertSee('Please try again in 60 seconds.')
        ->assertDontSee('The code you have entered is invalid.');
});

it('does not fail when the throttle translation is a plain string', function () {
    $this->freezeTime();

    __('filament-panels::auth/pages/login.notifications.throttled');

    app('translator')->addLines([
        'auth/pages/login.notifications.throttled' => 'Too many attempts.',
    ], 'en', 'filament-panels');

    auth()->user()->enableTwoFactorAuthentication();

    $code = invalidTwoFactorCode();

    $component = Livewire::test(TwoFactorPage::class);

    foreach (range(1, 6) as $attempt) {
        $component->set('data.code', $code)->call('authenticate');
    }

    $component->assertHasErrors('data.code');

    expect($component->errors()->get('data.code'))
        ->not->toContain('The code you have entered is invalid.');
});
