<?php

declare(strict_types=1);

namespace App\Tests\Integration\Security;

use App\Entity\User;
use App\Security\OAuthAuthenticator;
use App\Security\OAuthUserResolver;
use Doctrine\ORM\EntityManagerInterface;
use KnpU\OAuth2ClientBundle\Client\ClientRegistry;
use KnpU\OAuth2ClientBundle\Client\OAuth2ClientInterface;
use League\OAuth2\Client\Provider\ResourceOwnerInterface;
use League\OAuth2\Client\Token\AccessToken;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\SecurityRequestAttributes;

#[CoversClass(OAuthAuthenticator::class)]
final class OAuthAuthenticatorTest extends KernelTestCase
{
    private EntityManagerInterface $em;

    protected function setUp(): void
    {
        self::bootKernel();

        $this->em = self::getContainer()->get(EntityManagerInterface::class);
        $this->em->createQuery('DELETE FROM App\Entity\User')->execute();
    }

    public function testSupportsOnlyCallbackRoute(): void
    {
        $authenticator = $this->authenticator();

        $this->assertTrue($authenticator->supports($this->request('auth_oauth_callback')));
        $this->assertFalse($authenticator->supports($this->request('auth_oauth')));
    }

    public function testAuthenticatesLinkedUserByEmail(): void
    {
        $user = $this->createUser();

        $passport = $this->authenticator($this->owner('g-1', ['email' => 'maks@example.com', 'email_verified' => true]))
            ->authenticate($this->request('auth_oauth_callback', 'google'));

        $this->assertSame($user, $passport->getUser());
    }

    public function testDoesNotLinkByEmailForProviderWithoutTrustedEmail(): void
    {
        $this->createUser();

        $passport = $this->authenticator($this->owner(1, ['email' => 'maks@example.com']))
            ->authenticate($this->request('auth_oauth_callback', 'github'));

        $this->expectException(CustomUserMessageAuthenticationException::class);

        $passport->getUser();
    }

    public function testRejectsUnverifiedEmail(): void
    {
        $this->expectExceptionMessageIsOrContains('auth.oauth.unverified_email');

        $this->authenticator($this->owner('g-1', ['email' => 'maks@example.com']))
            ->authenticate($this->request('auth_oauth_callback', 'google'));
    }

    public function testRejectsOwnerWithoutScalarId(): void
    {
        $this->expectExceptionMessageIsOrContains('auth.oauth.failed');

        $this->authenticator($this->owner(null, []))
            ->authenticate($this->request('auth_oauth_callback', 'google'));
    }

    public function testRejectsFailedTokenExchange(): void
    {
        $client = $this->createStub(OAuth2ClientInterface::class);
        $client->method('getAccessToken')->willThrowException(new \RuntimeException('boom'));

        $this->expectExceptionMessageIsOrContains('auth.oauth.failed');

        $this->authenticator(client: $client)->authenticate($this->request('auth_oauth_callback', 'google'));
    }

    public function testSuccessRedirectsToAdmin(): void
    {
        $response = $this->authenticator()->onAuthenticationSuccess(
            new Request(),
            $this->createStub(TokenInterface::class),
            'main',
        );

        $this->assertSame('/admin', $response->getTargetUrl());
    }

    public function testFailureStoresErrorAndRedirectsToLogin(): void
    {
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        $exception = new AuthenticationException();

        $response = $this->authenticator()->onAuthenticationFailure($request, $exception);

        $this->assertSame('/login', $response->getTargetUrl());
        $this->assertSame($exception, $request->getSession()->get(SecurityRequestAttributes::AUTHENTICATION_ERROR));
    }

    private function authenticator(?ResourceOwnerInterface $owner = null, ?OAuth2ClientInterface $client = null): OAuthAuthenticator
    {
        if (!$client instanceof OAuth2ClientInterface) {
            $client = $this->createStub(OAuth2ClientInterface::class);
            $client->method('getAccessToken')->willReturn(new AccessToken(['access_token' => 'token']));
            $client->method('fetchUserFromToken')->willReturn($owner);
        }

        $registry = $this->createStub(ClientRegistry::class);
        $registry->method('getClient')->willReturn($client);

        $container = self::getContainer();

        return new OAuthAuthenticator(
            $registry,
            $container->get(OAuthUserResolver::class),
            $container->get(UrlGeneratorInterface::class),
        );
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function owner(string|int|null $id, array $claims): ResourceOwnerInterface
    {
        $owner = $this->createStub(ResourceOwnerInterface::class);
        $owner->method('getId')->willReturn($id);
        $owner->method('toArray')->willReturn($claims);

        return $owner;
    }

    private function request(string $route, string $provider = 'google'): Request
    {
        return new Request(attributes: ['_route' => $route, 'provider' => $provider]);
    }

    private function createUser(): User
    {
        $user = new User();
        $user->username = 'maks';
        $user->email = 'maks@example.com';

        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }
}
