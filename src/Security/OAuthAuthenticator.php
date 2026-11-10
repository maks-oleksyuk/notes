<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Enum\OAuthProvider;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Security\Authenticator\OAuth2Authenticator;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

final class OAuthAuthenticator extends OAuth2Authenticator
{
    public function __construct(
        private readonly ClientRegistry $clientRegistry,
        private readonly OAuthUserResolver $resolver,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function supports(Request $request): bool
    {
        return 'auth_oauth_callback' === $request->attributes->get('_route');
    }

    public function authenticate(Request $request): SelfValidatingPassport
    {
        $provider = OAuthProvider::from($request->attributes->getString('provider'));
        $client = $this->clientRegistry->getClient($provider->value);

        try {
            $owner = $client->fetchUserFromToken($this->fetchAccessToken($client));
        } catch (\Throwable $throwable) {
            throw $this->resolver->error('failed', $provider, $throwable);
        }

        $id = $owner->getId();
        if (!\is_string($id) && !\is_int($id)) {
            throw $this->resolver->error('failed', $provider);
        }

        $claims = $owner->toArray();
        if (!$provider->isEmailVerified($claims)) {
            throw $this->resolver->error('unverified_email', $provider);
        }

        $email = $provider->linksByEmail() && \is_string($claims['email'] ?? null) ? $claims['email'] : null;

        return new SelfValidatingPassport(
            new UserBadge((string) $id, fn (): User => $this->resolver->resolve($provider, (string) $id, $email)),
            [new RememberMeBadge()],
        );
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): RedirectResponse
    {
        return new RedirectResponse($this->urlGenerator->generate('admin'));
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): RedirectResponse
    {
        $request->getSession()->set(SecurityRequestAttributes::AUTHENTICATION_ERROR, $exception);

        return new RedirectResponse($this->urlGenerator->generate('app_login'));
    }
}
