<?php

declare(strict_types=1);

use App\Enums\SocialProvider;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Database\QueryException;

covers(SocialAccount::class);

describe('Model | SocialAccount', function (): void {
    it('has correct fillable attributes', function (): void {
        expect(SocialAccount::factory()->make()->getFillable())->toBe(['provider', 'provider_id']);
    });

    it('casts the provider to the enum', function (): void {
        $account = SocialAccount::factory()->create(['provider' => 'github']);

        expect($account->provider)->toBe(SocialProvider::GitHub);
    });

    it('belongs to a user', function (): void {
        $user = User::factory()->create();
        $account = SocialAccount::factory()->for($user)->create();

        expect($account->user_id)->toBe($user->id);
    });

    it('allows a provider identity to be linked only once', function (): void {
        SocialAccount::factory()->create(['provider' => SocialProvider::GitHub, 'provider_id' => '1']);

        SocialAccount::factory()->create(['provider' => SocialProvider::GitHub, 'provider_id' => '1']);
    })->throws(QueryException::class);

    it('allows one account per provider for a user', function (): void {
        $user = User::factory()->create();
        SocialAccount::factory()->for($user)->create(['provider' => SocialProvider::Google]);

        SocialAccount::factory()->for($user)->create(['provider' => SocialProvider::Google]);
    })->throws(QueryException::class);

    it('is removed together with the user', function (): void {
        $user = User::factory()->create();
        SocialAccount::factory()->for($user)->create();

        $user->delete();

        expect(SocialAccount::query()->count())->toBe(0);
    });
});
