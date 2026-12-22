<?php

declare(strict_types=1);

use App\Enums\SocialProvider;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Panel;
use Illuminate\Contracts\Translation\HasLocalePreference;

covers(User::class);

describe('Model | User', function (): void {
    arch('implements HasLocalePreference')
        ->expect(User::class)
        ->toImplement(HasLocalePreference::class);

    it('can create a user', function (): void {
        $user = User::factory()->create([
            'name' => 'John Doe',
            'email' => 'johndoe@example.com',
        ]);

        expect($user->name)->toBe('John Doe')
            ->and($user->email)->toBe('johndoe@example.com');

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'name' => 'John Doe',
            'email' => 'johndoe@example.com',
        ]);
    });

    it('has correct fillable attributes', function (): void {
        $user = User::factory()->make();

        expect($user->getFillable())->toBe([
            'name',
            'email',
            'password',
        ]);
    });

    it('has correct casts attributes', function (): void {
        $user = User::factory()->make();

        expect($user->getCasts())->toBe([
            'id' => 'int',
            'password' => 'hashed',
            'email_verified_at' => 'datetime',
        ]);
    });

    it('hashes the password', function (): void {
        $user = User::factory()->create(['password' => 'plain-text-password']);

        expect($user->password)->not->toBe('plain-text-password');
    });

    it('hides sensitive attributes', function (): void {
        $user = User::factory()->make();
        $array = $user->toArray();

        expect($array)->not->toHaveKeys(['password', 'remember_token']);
    });

    it('casts email_verified_at as datetime', function (): void {
        $user = User::factory()->create(['email_verified_at' => now()]);
        expect($user->email_verified_at)->toBeInstanceOf(CarbonImmutable::class);
    });

    it('grants Filament access only to an admin', function (): void {
        $panel = Mockery::mock(Panel::class);

        expect(User::factory()->create()->canAccessPanel($panel))->toBeFalse()
            ->and(User::factory()->superAdmin()->create()->canAccessPanel($panel))->toBeTrue();
    });

    it('has many social accounts', function (): void {
        $user = User::factory()->linkedTo(SocialProvider::GitHub, '42')->create();

        expect($user->socialAccounts)->toHaveCount(1)
            ->and($user->socialAccounts->first()?->provider)->toBe(SocialProvider::GitHub);
    });

    it('returns null preferred locale by default', function (): void {
        $user = User::factory()->make();

        expect($user->preferredLocale())->toBeNull();
    });
});
