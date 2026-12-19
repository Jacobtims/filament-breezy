<?php

use Filament\Facades\Filament;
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

function redirectAfterTwoFactor(array $queryParams): ?string
{
    $user = auth()->user();
    $user->enableTwoFactorAuthentication();
    $user->breezySession->confirm();

    return Livewire::withQueryParams($queryParams)
        ->test(TwoFactorPage::class)
        ->call('toggleRecoveryCode')
        ->set('data.code', $user->breezySession->two_factor_recovery_codes[0])
        ->call('authenticate')
        ->assertHasNoErrors()
        ->effects['redirect'];
}

it('redirects to a path within the application after authenticating', function () {
    expect(redirectAfterTwoFactor(['next' => '/admin/my-profile?tab=2fa']))
        ->toBe(url('/admin/my-profile?tab=2fa'));
});

it('redirects home when next is missing', function () {
    expect(redirectAfterTwoFactor([]))->toBe(Filament::getHomeUrl() ?? url('/'));
});

it('redirects home when next is not a path within the application', function (string $next) {
    expect(redirectAfterTwoFactor(['next' => $next]))->toBe(Filament::getHomeUrl() ?? url('/'));
})->with([
    'absolute url' => 'https://evil.example/phish',
    'protocol-relative url' => '//evil.example/phish',
    'backslash url' => '/\\evil.example/phish',
    'control character' => "/\t/evil.example/phish",
    'leading whitespace' => ' https://evil.example/phish',
    'javascript url' => 'javascript://x/%0aalert(document.domain)',
    'relative path' => 'evil.example',
    'empty' => '',
]);
