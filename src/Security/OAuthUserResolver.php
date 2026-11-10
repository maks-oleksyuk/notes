<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\User;
use App\Entity\UserIdentity;
use App\Enum\OAuthProvider;
use App\Repository\UserIdentityRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

/**
 * Login-only: an OAuth identity is a credential for an account provisioned elsewhere, never a way to create one.
 *
 * Matches on the provider user id first, so an email change on the provider side still resolves to the same account.
 * Falls back to email only to link an identity on its first login; the local email is never overwritten.
 */
final readonly class OAuthUserResolver
{
    public function __construct(
        private UserIdentityRepository $identities,
        private UserRepository $users,
        private EntityManagerInterface $em,
    ) {
    }

    public function resolve(OAuthProvider $provider, string $providerUserId, ?string $email): User
    {
        $identity = $this->identities->findOneByProviderUserId($provider, $providerUserId);
        if ($identity instanceof UserIdentity) {
            return $identity->user;
        }

        $user = null !== $email ? $this->users->findOneByEmail($email) : null;
        if (!$user instanceof User) {
            throw $this->error('no_account', $provider);
        }

        if ($this->identities->findOneBy(['user' => $user, 'provider' => $provider]) instanceof UserIdentity) {
            throw $this->error('identity_mismatch', $provider);
        }

        $this->em->persist(new UserIdentity($user, $provider, $providerUserId));
        $this->em->flush();

        return $user;
    }

    public function error(string $key, OAuthProvider $provider, ?\Throwable $previous = null): CustomUserMessageAuthenticationException
    {
        return new CustomUserMessageAuthenticationException('auth.oauth.'.$key, ['%provider%' => $provider->name], 0, $previous);
    }
}
