<?php

use Filament\Facades\Filament;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Jeffgreco13\FilamentBreezy\Pages\TwoFactorPage;
use Jeffgreco13\FilamentBreezy\Tests\Fixtures\TestTenant;
use Jeffgreco13\FilamentBreezy\Tests\Fixtures\TestTenantUser;
use Livewire\Exceptions\MethodNotFoundException;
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
    $this->user = createTwoFactorUser('test@example.com');
    $this->actingAs($this->user);
});

function createTwoFactorUser(string $email): TestTenantUser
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

function currentTwoFactorCode(TestTenantUser $user): string
{
    $breezy = filament('filament-breezy');

    return $breezy->getEngine()->getCurrentOtp($user->breezySession->two_factor_secret);
}

it('accepts a code only once', function () {
    $this->travelTo(now()->startOfMinute());
    $code = currentTwoFactorCode($this->user);

    expect(filament('filament-breezy')->verify($code))->toBeTrue()
        ->and(filament('filament-breezy')->verify($code))->toBeFalse();
});

it('tracks used codes per user', function () {
    $other = createTwoFactorUser('other@example.com');

    expect(filament('filament-breezy')->verify(currentTwoFactorCode($this->user), $this->user))->toBeTrue()
        ->and(filament('filament-breezy')->verify(currentTwoFactorCode($other), $other))->toBeTrue();
});

it('rejects an invalid code and a user without two factor', function () {
    $code = currentTwoFactorCode($this->user);

    expect(filament('filament-breezy')->verify('not-a-code'))->toBeFalse();

    $this->user->disableTwoFactorAuthentication();

    expect(filament('filament-breezy')->verify($code, $this->user))->toBeFalse();
});

it('passes the challenge with a valid code', function () {
    Livewire::test(TwoFactorPage::class)
        ->set('data.code', currentTwoFactorCode($this->user))
        ->call('authenticate')
        ->assertHasNoErrors()
        ->assertRedirect();

    expect($this->user->hasValidTwoFactorSession())->toBeTrue();
});

it('does not expose the code check to the browser', function () {
    Livewire::test(TwoFactorPage::class)->call('hasValidCode');
})->throws(MethodNotFoundException::class);

it('limits attempts per user across ip addresses', function () {
    foreach (range(1, 10) as $attempt) {
        request()->server->set('REMOTE_ADDR', "192.0.2.{$attempt}");
        RateLimiter::hit('filament-breezy.two-factor:'.sha1($this->user->getMorphClass().'|'.$this->user->id), 900);
    }

    Livewire::test(TwoFactorPage::class)
        ->set('data.code', currentTwoFactorCode($this->user))
        ->call('authenticate')
        ->assertHasErrors('data.code')
        ->assertNoRedirect();

    $this->actingAs(createTwoFactorUser('other@example.com'));

    Livewire::test(TwoFactorPage::class)
        ->set('data.code', currentTwoFactorCode(auth()->user()))
        ->call('authenticate')
        ->assertHasNoErrors();
});

it('counts failed attempts and resets them after passing the challenge', function () {
    $key = 'filament-breezy.two-factor:'.sha1($this->user->getMorphClass().'|'.$this->user->id);

    $page = Livewire::test(TwoFactorPage::class)
        ->set('data.code', 'not-a-code')
        ->call('authenticate')
        ->assertHasErrors('data.code');

    expect(RateLimiter::attempts($key))->toBe(1);

    $page->set('data.code', currentTwoFactorCode($this->user))->call('authenticate')->assertRedirect();

    expect(RateLimiter::attempts($key))->toBe(0);
});
