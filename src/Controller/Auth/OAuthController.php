<?php

declare(strict_types=1);

namespace App\Controller\Auth;

use App\Enum\OAuthProvider;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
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
    public function connect(OAuthProvider $provider, ClientRegistry $clientRegistry): Response
    {
        return $clientRegistry->getClient($provider->value)->redirect($provider->scopes(), []);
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
