<?php

declare(strict_types=1);

namespace App\Controller\Auth;

use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class GoogleController extends AbstractController
{
    #[Route('/auth/google', name: 'auth_google')]
    public function connect(ClientRegistry $clientRegistry): Response
    {
        return $clientRegistry->getClient('google')->redirect(['openid', 'email', 'profile'], []);
    }

    /** Handled by GoogleAuthenticator. */
    #[Route('/auth/google/callback', name: 'auth_google_callback')]
    public function check(): never
    {
        throw new \LogicException('Intercepted by GoogleAuthenticator.');
    }
}
