<?php

declare(strict_types=1);

namespace App\Actions\Auth;

use App\Enums\SocialProvider;
use App\Exceptions\SocialSignInException;
use App\Models\User;
use Illuminate\Auth\AuthManager;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

final readonly class AuthenticateWithSocialAction
{
    public function __construct(
        private AuthManager $authManager,
    ) {}

    /**
     * Log a user in through a social provider. Accounts are never created here — they are
     * provisioned elsewhere (seeder, admin) and the provider is only a credential.
     *
     * @throws SocialSignInException
     */
    public function __invoke(SocialProvider $provider): void
    {
        $socialUser = $this->fetchSocialUser($provider);

        if ($provider->providesEmail() && ! $provider->hasVerifiedEmail($socialUser)) {
            throw SocialSignInException::unverifiedEmail($provider);
        }

        $this->authManager->login($this->resolveExistingUser($provider, $socialUser), remember: true);
    }

    /**
     * @throws SocialSignInException
     */
    private function fetchSocialUser(SocialProvider $provider): SocialiteUser
    {
        try {
            $socialUser = Socialite::driver($provider->value)->user();
        } catch (\Throwable $throwable) {
            throw SocialSignInException::failed($provider, $throwable);
        }

        if (! $socialUser instanceof SocialiteUser) {
            throw SocialSignInException::failed($provider, new \RuntimeException('Unexpected Socialite user type.'));
        }

        return $socialUser;
    }

    /**
     * Match on the provider identifier first, so a later email change on the provider side still resolves to the same account.
     * Fall back to email only to link an account on its first login with that provider; the local email is never overwritten.
     *
     * @throws SocialSignInException
     */
    private function resolveExistingUser(SocialProvider $provider, SocialiteUser $socialUser): User
    {
        $providerId = $socialUser->getId();

        $user = User::query()
            ->whereHas('socialAccounts', fn (Builder $query) => $query
                ->where('provider', $provider)
                ->where('provider_id', $providerId))
            ->first();

        if ($user instanceof User) {
            return $user;
        }

        if (! $provider->providesEmail()) {
            throw SocialSignInException::noAccount($provider);
        }

        $user = User::query()->firstWhere('email', $socialUser->getEmail());

        if (! $user instanceof User) {
            throw SocialSignInException::noAccount($provider);
        }

        if ($user->socialAccounts()->where('provider', $provider)->exists()) {
            throw SocialSignInException::identityMismatch($provider);
        }

        $user->socialAccounts()->create(['provider' => $provider, 'provider_id' => $providerId]);

        return $user;
    }
}
