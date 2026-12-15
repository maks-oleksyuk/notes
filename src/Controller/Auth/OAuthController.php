<?php

declare(strict_types=1);

namespace App\Controller\Auth;

use App\Enum\OAuthProvider;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;

final class OAuthController extends AbstractController
{
    #[Route(
        path: '/auth/{provider}',
        name: 'auth_oauth',
        requirements: ['provider' => new EnumRequirement(OAuthProvider::class)],
    )]
    public function connect(OAuthProvider $provider, ClientRegistry $clientRegistry, Request $request): Response
    {
        $options = match ($provider) {
            OAuthProvider::Google => ['prompt' => 'select_account', 'hl' => $request->getLocale()],
            OAuthProvider::GitHub => ['prompt' => 'select_account'],
            OAuthProvider::Telegram => ['lang' => $request->getLocale()],
            default => [],
        };

        return $clientRegistry->getClient($provider->value)->redirect($provider->scopes(), $options);
    }

    /** Handled by OAuthAuthenticator. */
    #[Route(
        path: '/auth/{provider}/callback',
        name: 'auth_oauth_callback',
        requirements: ['provider' => new EnumRequirement(OAuthProvider::class)],
    )]
    public function check(): never
    {
        throw new \LogicException('Intercepted by OAuthAuthenticator.');
    }
}
