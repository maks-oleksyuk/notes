<?php

declare(strict_types=1);

namespace App\Enums;

use Laravel\Socialite\Two\User as SocialiteUser;

enum SocialProvider: string
{
    case Google = 'google';
    case Facebook = 'facebook';
    case GitHub = 'github';
    case Telegram = 'telegram';

    public function label(): string
    {
        return match ($this) {
            self::Google => 'Google',
            self::Facebook => 'Facebook',
            self::GitHub => 'GitHub',
            self::Telegram => 'Telegram',
        };
    }

    public function isConfigured(): bool
    {
        return filled(config('services.'.$this->value.'.client_secret'));
    }

    /**
     * Extra query parameters for the authorization page. Facebook has no account picker to ask for.
     *
     * @return array<string, string>
     */
    public function redirectParameters(): array
    {
        return match ($this) {
            self::Google, self::GitHub => ['prompt' => 'select_account'],
            self::Telegram => ['lang' => app()->getLocale()],
            self::Facebook => [],
        };
    }

    /**
     * Without an email an account can only be matched by the provider id, never linked on first login.
     */
    public function providesEmail(): bool
    {
        return $this !== self::Telegram;
    }

    /**
     * Google flags verification in its payload. Socialite's GitHub driver only returns the primary
     * verified address, and Facebook only returns a confirmed one, so a present email is enough there.
     */
    public function hasVerifiedEmail(SocialiteUser $user): bool
    {
        return match ($this) {
            self::Google => ($user->getRaw()['email_verified'] ?? false) === true,
            self::Facebook, self::GitHub => filled($user->getEmail()),
            self::Telegram => false,
        };
    }
}
