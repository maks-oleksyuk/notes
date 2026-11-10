<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Entity\User;
use App\Entity\UserIdentity;
use App\Enum\OAuthProvider;
use App\Security\OAuthUserResolver;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;

#[CoversClass(OAuthUserResolver::class)]
#[CoversClass(OAuthProvider::class)]
final class OAuthUserResolverTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    private OAuthUserResolver $resolver;

    protected function setUp(): void
    {
        self::bootKernel();
        $container = self::getContainer();

        $this->em = $container->get(EntityManagerInterface::class);
        $this->resolver = $container->get(OAuthUserResolver::class);

        $this->em->createQuery('DELETE FROM App\Entity\User')->execute();
    }

    public function testResolvesByLinkedIdentityEvenIfEmailDiffers(): void
    {
        $user = $this->createUser('maks', 'maks@example.com');
        $this->em->persist(new UserIdentity($user, OAuthProvider::Google, 'g-1'));
        $this->em->flush();

        $resolved = $this->resolver->resolve(OAuthProvider::Google, 'g-1', 'changed@example.com');

        $this->assertSame($user, $resolved);
    }

    public function testLinksIdentityByEmailOnFirstLogin(): void
    {
        $user = $this->createUser('maks', 'maks@example.com');

        $resolved = $this->resolver->resolve(OAuthProvider::Facebook, 'f-1', 'maks@example.com');

        $this->assertSame($user, $resolved);
        $this->assertSame($user, $this->resolver->resolve(OAuthProvider::Facebook, 'f-1', null));
    }

    public function testOneUserCanHaveIdentitiesFromDifferentProviders(): void
    {
        $user = $this->createUser('maks', 'maks@example.com');

        $this->resolver->resolve(OAuthProvider::Google, 'g-1', 'maks@example.com');
        $this->resolver->resolve(OAuthProvider::Facebook, 'f-1', 'maks@example.com');

        $this->assertSame($user, $this->resolver->resolve(OAuthProvider::Google, 'g-1', null));
        $this->assertSame($user, $this->resolver->resolve(OAuthProvider::Facebook, 'f-1', null));
    }

    public function testRejectsUnknownEmailWithoutCreatingAccount(): void
    {
        $this->expectException(CustomUserMessageAuthenticationException::class);
        $this->expectExceptionMessageIsOrContains('auth.oauth.no_account');

        try {
            $this->resolver->resolve(OAuthProvider::Google, 'g-1', 'nobody@example.com');
        } finally {
            $this->assertSame(0, $this->em->getRepository(User::class)->count([]));
        }
    }

    public function testRejectsMissingEmailForUnlinkedIdentity(): void
    {
        $this->createUser('maks', 'maks@example.com');

        $this->expectExceptionMessageIsOrContains('auth.oauth.no_account');

        $this->resolver->resolve(OAuthProvider::Facebook, 'f-1', null);
    }

    public function testRejectsUserLinkedToDifferentProfileOfSameProvider(): void
    {
        $user = $this->createUser('maks', 'maks@example.com');
        $this->em->persist(new UserIdentity($user, OAuthProvider::Google, 'g-1'));
        $this->em->flush();

        $this->expectExceptionMessageIsOrContains('auth.oauth.identity_mismatch');

        $this->resolver->resolve(OAuthProvider::Google, 'g-2', 'maks@example.com');
    }

    public function testGoogleRequiresVerifiedEmailFacebookDoesNot(): void
    {
        $this->assertFalse(OAuthProvider::Google->isEmailVerified(['email' => 'a@b.c']));
        $this->assertFalse(OAuthProvider::Google->isEmailVerified(['email_verified' => 'true']));
        $this->assertTrue(OAuthProvider::Google->isEmailVerified(['email_verified' => true]));
        $this->assertTrue(OAuthProvider::Facebook->isEmailVerified([]));
    }

    public function testOnlyProvidersWithTrustedEmailLinkByEmail(): void
    {
        $this->assertTrue(OAuthProvider::Google->linksByEmail());
        $this->assertTrue(OAuthProvider::Facebook->linksByEmail());
        $this->assertFalse(OAuthProvider::GitHub->linksByEmail());
        $this->assertFalse(OAuthProvider::Telegram->linksByEmail());
    }

    /**
     * @param non-empty-string $username
     */
    private function createUser(string $username, string $email): User
    {
        $user = new User();
        $user->username = $username;
        $user->email = $email;

        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }
}
