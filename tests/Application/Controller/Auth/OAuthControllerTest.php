<?php

declare(strict_types=1);

namespace App\Tests\Application\Controller\Auth;

use App\Controller\Auth\OAuthController;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(OAuthController::class)]
final class OAuthControllerTest extends WebTestCase
{
    #[DataProvider('providerProvider')]
    public function testLoginPageHasProviderButton(string $provider): void
    {
        $client = self::createClient();
        $client->request(Request::METHOD_GET, '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists(\sprintf('a[href="/auth/%s"]', $provider));
    }

    public function testLoginPageHidesButtonOfProviderWithoutKeys(): void
    {
        $env = [$_ENV, $_SERVER];
        $telegramId = getenv('TELEGRAM_CLIENT_ID');
        // One variable is empty and one is missing.
        $_ENV['GITHUB_CLIENT_SECRET'] = '';
        unset($_ENV['TELEGRAM_CLIENT_ID'], $_SERVER['TELEGRAM_CLIENT_ID']);
        putenv('TELEGRAM_CLIENT_ID');

        try {
            $client = self::createClient();
            $client->request(Request::METHOD_GET, '/login');

            self::assertSelectorNotExists('a[href="/auth/github"]');
            self::assertSelectorNotExists('a[href="/auth/telegram"]');
            self::assertSelectorExists('a[href="/auth/google"]');
        } finally {
            [$_ENV, $_SERVER] = $env;
            if (false !== $telegramId) {
                putenv('TELEGRAM_CLIENT_ID='.$telegramId);
            }
        }
    }

    /**
     * @param non-empty-string $authorizationUrl
     */
    #[DataProvider('authorizationUrlProvider')]
    public function testConnectRedirectsToProvider(string $provider, string $authorizationUrl): void
    {
        $client = self::createClient();
        $client->request(Request::METHOD_GET, '/auth/'.$provider);

        self::assertResponseRedirects();
        $this->assertStringStartsWith($authorizationUrl, (string) $client->getResponse()->headers->get('Location'));
    }

    #[DataProvider('providerProvider')]
    public function testCallbackWithoutCodeFailsBackToLogin(string $provider): void
    {
        $client = self::createClient();
        $client->request(Request::METHOD_GET, \sprintf('/auth/%s/callback', $provider));

        self::assertResponseRedirects('/login');
    }

    public function testCheckIsInterceptedByAuthenticator(): void
    {
        $this->expectException(\LogicException::class);

        new OAuthController()->check();
    }

    public function testUnknownProviderIsNotFound(): void
    {
        $client = self::createClient();
        $client->request(Request::METHOD_GET, '/auth/gitlab');

        self::assertResponseStatusCodeSame(404);
    }

    /**
     * @return \Iterator<string, array{string}>
     */
    public static function providerProvider(): \Iterator
    {
        yield 'google' => ['google'];
        yield 'facebook' => ['facebook'];
        yield 'github' => ['github'];
        yield 'telegram' => ['telegram'];
    }

    /**
     * @return \Iterator<string, array{string, string}>
     */
    public static function authorizationUrlProvider(): \Iterator
    {
        yield 'google' => ['google', 'https://accounts.google.com/o/oauth2/v2/auth'];
        yield 'facebook' => ['facebook', 'https://www.facebook.com/'];
        yield 'github' => ['github', 'https://github.com/login/oauth/authorize'];
        yield 'telegram' => ['telegram', 'https://oauth.telegram.org/auth'];
    }
}
