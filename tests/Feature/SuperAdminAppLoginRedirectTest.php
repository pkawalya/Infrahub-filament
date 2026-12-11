<?php

use App\Filament\App\Pages\Auth\Login as AppLogin;
use App\Models\Company;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('redirects a super_admin logging in from /app to /admin', function () {
    $superAdmin = User::factory()->create([
        'email' => 'super@example.com',
        'password' => Hash::make('SecretPass123!'),
        'user_type' => 'super_admin',
        'company_id' => null,
        'is_active' => true,
        'bypass_2fa' => true,
    ]);

    Filament::setCurrentPanel('app');
    session()->put('url.intended', url('/app/cde-projects'));

    Livewire::test(AppLogin::class)
        ->fillForm([
            'email' => $superAdmin->email,
            'password' => 'SecretPass123!',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect(Filament::getPanel('admin')->getUrl());

    expect(auth()->id())->toBe($superAdmin->id);
});

it('does not log in a super_admin with invalid credentials on /app', function () {
    $superAdmin = User::factory()->create([
        'email' => 'super-bad@example.com',
        'password' => Hash::make('SecretPass123!'),
        'user_type' => 'super_admin',
        'company_id' => null,
        'is_active' => true,
        'bypass_2fa' => true,
    ]);

    Filament::setCurrentPanel('app');

    Livewire::test(AppLogin::class)
        ->fillForm([
            'email' => $superAdmin->email,
            'password' => 'WrongPassword!',
        ])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    expect(auth()->check())->toBeFalse();
});

it('keeps regular company users redirecting to /app', function () {
    $company = Company::create([
        'name' => 'Acme '.uniqid(),
        'slug' => 'acme-'.uniqid(),
        'is_active' => true,
    ]);
    $member = User::factory()->create([
        'email' => 'member@example.com',
        'password' => Hash::make('SecretPass123!'),
        'user_type' => 'member',
        'company_id' => $company->id,
        'is_active' => true,
        'bypass_2fa' => true,
    ]);

    Filament::setCurrentPanel('app');

    Livewire::test(AppLogin::class)
        ->fillForm([
            'email' => $member->email,
            'password' => 'SecretPass123!',
        ])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect(Filament::getPanel('app')->getUrl());

    expect(auth()->id())->toBe($member->id);
});

it('redirects an already authenticated super_admin visiting /app/login to /admin', function () {
    $superAdmin = User::factory()->create([
        'email' => 'super-authed@example.com',
        'password' => Hash::make('SecretPass123!'),
        'user_type' => 'super_admin',
        'company_id' => null,
        'is_active' => true,
        'bypass_2fa' => true,
    ]);

    $this->actingAs($superAdmin);

    Filament::setCurrentPanel('app');

    Livewire::test(AppLogin::class)
        ->assertRedirect(Filament::getPanel('admin')->getUrl());
});
