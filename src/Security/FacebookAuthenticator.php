<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Security\Authenticator\OAuth2Authenticator;
use League\OAuth2\Client\Provider\FacebookUser;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\RememberMeBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

final class FacebookAuthenticator extends OAuth2Authenticator
{
    public function __construct(
        private readonly ClientRegistry $clientRegistry,
        private readonly UserRepository $users,
        private readonly EntityManagerInterface $em,
        private readonly UrlGeneratorInterface $urlGenerator,
    ) {
    }

    public function supports(Request $request): bool
    {
        return 'auth_facebook_callback' === $request->attributes->get('_route');
    }

    public function authenticate(Request $request): SelfValidatingPassport
    {
        $client = $this->clientRegistry->getClient('facebook');

        try {
            $facebookUser = $client->fetchUserFromToken($this->fetchAccessToken($client));
        } catch (\Throwable $throwable) {
            throw new CustomUserMessageAuthenticationException('auth.facebook.failed', [], 0, $throwable);
        }

        \assert($facebookUser instanceof FacebookUser);

        $facebookId = $facebookUser->getId();
        if (null === $facebookId) {
            throw new CustomUserMessageAuthenticationException('auth.facebook.failed');
        }

        return new SelfValidatingPassport(
            new UserBadge($facebookId, fn (): User => $this->resolveUser($facebookUser, $facebookId)),
            [new RememberMeBadge()],
        );
    }

    /**
     * Match on the Facebook id first, so an email change on the Facebook side still resolves to the same account.
     * Fall back to email only to link an account on its first Facebook login; the local email is never overwritten.
     */
    private function resolveUser(FacebookUser $facebookUser, string $facebookId): User
    {
        $user = $this->users->findOneByFacebookId($facebookId);
        if ($user instanceof User) {
            return $user;
        }

        $email = $facebookUser->getEmail();
        $user = null !== $email ? $this->users->findOneByEmail($email) : null;
        if (!$user instanceof User) {
            throw new CustomUserMessageAuthenticationException('auth.facebook.no_account');
        }

        if (null !== $user->facebookId) {
            throw new CustomUserMessageAuthenticationException('auth.facebook.identity_mismatch');
        }

        $user->facebookId = $facebookId;
        $this->em->flush();

        return $user;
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
