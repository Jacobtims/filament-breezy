<?php

use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentView;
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

it('does not navigate when switching to a recovery code in SPA mode', function (bool $hasPrefetching) {
    FilamentView::spa(hasPrefetching: $hasPrefetching);

    Livewire::test(TwoFactorPage::class)
        ->assertSeeHtml('wire:click="toggleRecoveryCode()"')
        ->assertDontSeeHtml('wire:navigate')
        ->assertDontSeeHtml('href="#"');
})->with([
    'without prefetching' => false,
    'with prefetching' => true,
]);

it('clears the code and its error when switching to a recovery code', function () {
    auth()->user()->enableTwoFactorAuthentication();

    Livewire::test(TwoFactorPage::class)
        ->set('data.code', invalidTwoFactorCode())
        ->call('authenticate')
        ->assertHasErrors('data.code')
        ->call('toggleRecoveryCode')
        ->assertHasNoErrors()
        ->assertSet('usingRecoveryCode', true)
        ->assertSet('data.code', null);
});

it('shows the recovery code field when a code was already typed', function () {
    Livewire::test(TwoFactorPage::class)
        ->update(calls: [['method' => 'toggleRecoveryCode', 'params' => [], 'path' => '']], updates: ['data.code' => '123456'])
        ->assertSee(__('filament-breezy::default.fields.2fa_recovery_code'))
        ->assertSee(__('filament-breezy::default.two_factor.recovery_code_placeholder'));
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
