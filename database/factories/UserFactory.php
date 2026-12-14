<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\SocialProvider;
use App\Enums\UserRole;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * @extends Factory<User>
 */
final class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    private static ?string $password = null;

    /**
     * Define the model's default state.
     *
     * @return array<model-property<User>, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => self::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): self
    {
        return $this->state(fn (array $attributes): array => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Link the user to an external provider account.
     */
    public function linkedTo(SocialProvider $provider, string $providerId): self
    {
        return $this->has(
            SocialAccount::factory()->state(['provider' => $provider, 'provider_id' => $providerId]),
            'socialAccounts',
        );
    }

    /**
     * Indicate that the user should hold the `super_admin` role.
     */
    public function superAdmin(): self
    {
        return $this->afterCreating(
            fn (User $user): User => $user->assignRole(Role::findOrCreate(UserRole::SuperAdmin->value, 'web')),
        );
    }
}
