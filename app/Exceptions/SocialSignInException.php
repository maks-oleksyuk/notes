<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\SocialProvider;

final class SocialSignInException extends \RuntimeException
{
    public static function failed(SocialProvider $provider, \Throwable $previous): self
    {
        return new self(__('auth/social.failed', ['provider' => $provider->label()]), previous: $previous);
    }

    public static function unverifiedEmail(SocialProvider $provider): self
    {
        return new self(__('auth/social.unverified_email', ['provider' => $provider->label()]));
    }

    public static function noAccount(SocialProvider $provider): self
    {
        return new self(__('auth/social.no_account', ['provider' => $provider->label()]));
    }

    public static function identityMismatch(SocialProvider $provider): self
    {
        return new self(__('auth/social.identity_mismatch', ['provider' => $provider->label()]));
    }
}
