<?php

declare(strict_types=1);

namespace App\Tests\Application\Controller\Auth;

use App\Controller\Auth\GoogleController;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(GoogleController::class)]
final class GoogleControllerTest extends WebTestCase
{
    public function testLoginPageHasGoogleButton(): void
    {
        $client = self::createClient();
        $client->request(Request::METHOD_GET, '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/auth/google"]');
    }

    public function testConnectRedirectsToGoogle(): void
    {
        $client = self::createClient();
        $client->request(Request::METHOD_GET, '/auth/google');

        self::assertResponseRedirects();
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth', (string) $client->getResponse()->headers->get('Location'));
    }

    public function testCallbackWithoutCodeFailsBackToLogin(): void
    {
        $client = self::createClient();
        $client->request(Request::METHOD_GET, '/auth/google/callback');

        self::assertResponseRedirects('/login');
    }
}
