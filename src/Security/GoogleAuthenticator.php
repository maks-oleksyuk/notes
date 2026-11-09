<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Security\Authenticator\OAuth2Authenticator;
use League\OAuth2\Client\Provider\GoogleUser;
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

/**
 * Login-only: Google is a credential for accounts provisioned elsewhere, never a way to create them.
 */
final class GoogleAuthenticator extends OAuth2Authenticator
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
        return 'auth_google_callback' === $request->attributes->get('_route');
    }

    public function authenticate(Request $request): SelfValidatingPassport
    {
        $client = $this->clientRegistry->getClient('google');

        try {
            $googleUser = $client->fetchUserFromToken($this->fetchAccessToken($client));
        } catch (\Throwable $throwable) {
            throw new CustomUserMessageAuthenticationException('auth.google.failed', [], 0, $throwable);
        }

        \assert($googleUser instanceof GoogleUser);

        if (true !== ($googleUser->toArray()['email_verified'] ?? false)) {
            throw new CustomUserMessageAuthenticationException('auth.google.unverified_email');
        }

        return new SelfValidatingPassport(
            new UserBadge((string) $googleUser->getId(), fn (): User => $this->resolveUser($googleUser)), // @phpstan-ignore cast.string
            [new RememberMeBadge()],
        );
    }

    /**
     * Match on the Google id first, so an email change on the Google side still resolves to the same account.
     * Fall back to email only to link an account on its first Google login; the local email is never overwritten.
     */
    private function resolveUser(GoogleUser $googleUser): User
    {
        $googleId = (string) $googleUser->getId(); // @phpstan-ignore cast.string

        $user = $this->users->findOneByGoogleId($googleId);
        if ($user instanceof User) {
            return $user;
        }

        $email = $googleUser->getEmail();
        $user = null !== $email ? $this->users->findOneByEmail($email) : null;
        if (!$user instanceof User) {
            throw new CustomUserMessageAuthenticationException('auth.google.no_account');
        }

        if (null !== $user->googleId) {
            throw new CustomUserMessageAuthenticationException('auth.google.identity_mismatch');
        }

        $user->googleId = $googleId;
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
