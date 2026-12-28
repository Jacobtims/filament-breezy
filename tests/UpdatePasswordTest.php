<?php

use Illuminate\Support\Facades\Hash;
use Jeffgreco13\FilamentBreezy\Livewire\UpdatePassword;
use Livewire\Livewire;
use Orchestra\Testbench\Factories\UserFactory;

beforeEach(function () {
    $this->loadLaravelMigrations();

    $this->user = UserFactory::new()->create();

    $this->actingAs($this->user);
});

it('clears the inputs after updating the password', function () {
    $emptyState = [
        'current_password' => null,
        'new_password' => null,
        'new_password_confirmation' => null,
    ];

    Livewire::test(UpdatePassword::class)
        ->assertSet('data', $emptyState)
        ->fillForm([
            'current_password' => 'password',
            'new_password' => 'new-password',
            'new_password_confirmation' => 'new-password',
        ])
        ->call('submit')
        ->assertHasNoFormErrors()
        ->assertSet('data', $emptyState);

    expect(Hash::check('new-password', $this->user->refresh()->password))->toBeTrue();
});
