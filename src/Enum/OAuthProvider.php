<?php

declare(strict_types=1);

namespace App\Enum;

/**
 * Case name doubles as the icon name (templates/components/Icon/<Name>.html.twig),
 * value as the knpu_oauth2_client client name, route parameter and translation key suffix.
 */
enum OAuthProvider: string
{
    case Google = 'google';
    case Facebook = 'facebook';
    case GitHub = 'github';
    case Telegram = 'telegram';

    /**
     * @return list<string>
     */
    public function scopes(): array
    {
        return match ($this) {
            self::Google => ['openid', 'email', 'profile'],
            self::Facebook => ['public_profile', 'email'],
            // user:email is needed: the provider always requests /user/emails when the profile email is private
            self::GitHub => ['user:email'],
            self::Telegram => ['openid'],
        };
    }

    /**
     * @param array<mixed> $claims raw resource owner data
     */
    public function isEmailVerified(array $claims): bool
    {
        return match ($this) {
            self::Google => true === ($claims['email_verified'] ?? false),
            // Facebook exposes no verification flag, so its email is trusted as-is.
            // Return false here to forbid linking accounts by Facebook email.
            self::Facebook => true,
            self::GitHub, self::Telegram => true,
        };
    }

    /**
     * Whether an unlinked identity may be linked to the local account with the same email on first login.
     */
    public function linksByEmail(): bool
    {
        return match ($this) {
            self::Google, self::Facebook => true,
            // league/oauth2-github takes the first entry of /user/emails, which may be unverified,
            // so GitHub identities have to be linked by hand (user_identity row with the numeric GitHub id).
            self::GitHub => false,
            // Telegram does not expose an email at all.
            self::Telegram => false,
        };
    }
}
