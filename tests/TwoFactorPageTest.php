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

it('shows a translated message when too many codes are submitted', function () {
    $this->freezeTime();

    auth()->user()->enableTwoFactorAuthentication();

    $component = Livewire::test(TwoFactorPage::class);

    foreach (range(1, 6) as $attempt) {
        $component->set('data.code', '000000')->call('authenticate');
    }

    expect($component->errors()->get('data.code'))->toBe([
        __('filament-panels::auth/pages/login.notifications.throttled.body', ['seconds' => 60]),
    ]);
});
