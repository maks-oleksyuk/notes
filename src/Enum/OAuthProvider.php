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

    /**
     * @return list<string>
     */
    public function scopes(): array
    {
        return match ($this) {
            self::Google => ['openid', 'email', 'profile'],
            self::Facebook => ['public_profile', 'email'],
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
        };
    }
}
