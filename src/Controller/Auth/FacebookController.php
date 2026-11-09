<?php

declare(strict_types=1);

namespace App\Controller\Auth;

use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class FacebookController extends AbstractController
{
    #[Route('/auth/facebook', name: 'auth_facebook')]
    public function connect(ClientRegistry $clientRegistry): Response
    {
        return $clientRegistry->getClient('facebook')->redirect(['public_profile', 'email'], []);
    }

    /** Handled by FacebookAuthenticator. */
    #[Route('/auth/facebook/callback', name: 'auth_facebook_callback')]
    public function check(): never
    {
        throw new \LogicException('Intercepted by FacebookAuthenticator.');
    }
}
