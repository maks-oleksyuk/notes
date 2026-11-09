<?php

declare(strict_types=1);

namespace App\Tests\Application\Controller\Auth;

use App\Controller\Auth\FacebookController;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Request;

#[CoversClass(FacebookController::class)]
final class FacebookControllerTest extends WebTestCase
{
    public function testLoginPageHasFacebookButton(): void
    {
        $client = self::createClient();
        $client->request(Request::METHOD_GET, '/login');

        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/auth/facebook"]');
    }

    public function testConnectRedirectsToFacebook(): void
    {
        $client = self::createClient();
        $client->request(Request::METHOD_GET, '/auth/facebook');

        self::assertResponseRedirects();
        $this->assertStringStartsWith('https://www.facebook.com/', (string) $client->getResponse()->headers->get('Location'));
    }

    public function testCallbackWithoutCodeFailsBackToLogin(): void
    {
        $client = self::createClient();
        $client->request(Request::METHOD_GET, '/auth/facebook/callback');

        self::assertResponseRedirects('/login');
    }
}
