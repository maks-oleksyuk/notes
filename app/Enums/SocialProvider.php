<?php

declare(strict_types=1);

namespace App\Enums;

use Laravel\Socialite\Two\User as SocialiteUser;

enum SocialProvider: string
{
    case Google = 'google';
    case Facebook = 'facebook';
    case GitHub = 'github';

    // Telegram (OIDC) waits for https://github.com/SocialiteProviders/Providers/pull/1495 (icon: resources/icons/telegram.svg).
    // It returns no email, so on enabling it accounts must match by provider id only (the old `providesEmail()` guard).
    // case Telegram = 'telegram';

    public function label(): string
    {
        return match ($this) {
            self::Google => 'Google',
            self::Facebook => 'Facebook',
            self::GitHub => 'GitHub',
            // self::Telegram = 'Telegram';
        };
    }

    public function isConfigured(): bool
    {
        return filled(config('services.'.$this->value.'.client_secret'));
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
        };
    }
}
