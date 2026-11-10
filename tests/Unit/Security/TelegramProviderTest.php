<?php

declare(strict_types=1);

namespace App\Tests\Unit\Security;

use App\Security\TelegramProvider;
use Firebase\JWT\ExpiredException;
use Firebase\JWT\JWT;
use Firebase\JWT\SignatureInvalidException;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Token\AccessToken;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(TelegramProvider::class)]
final class TelegramProviderTest extends TestCase
{
    private const string CLIENT_ID = '123456';

    private const string ISSUER = 'https://oauth.telegram.org';

    private \OpenSSLAsymmetricKey $key;

    protected function setUp(): void
    {
        $this->key = $this->generateKey();
    }

    public function testResourceOwnerIsTheVerifiedIdToken(): void
    {
        $owner = $this->provider()->getResourceOwner($this->token($this->claims(), $this->key));

        $this->assertSame('777', $owner->getId());
        $this->assertSame('maks', $owner->toArray()['preferred_username']);
    }

    public function testAudienceMayBeAList(): void
    {
        $owner = $this->provider()->getResourceOwner($this->token($this->claims(['aud' => ['other', self::CLIENT_ID]]), $this->key));

        $this->assertSame('777', $owner->getId());
    }

    public function testRejectsTokenForAnotherClient(): void
    {
        $this->expectException(IdentityProviderException::class);

        $this->provider()->getResourceOwner($this->token($this->claims(['aud' => '999']), $this->key));
    }

    public function testRejectsUnexpectedIssuer(): void
    {
        $this->expectException(IdentityProviderException::class);

        $this->provider()->getResourceOwner($this->token($this->claims(['iss' => 'https://evil.example']), $this->key));
    }

    public function testRejectsExpiredToken(): void
    {
        $this->expectException(ExpiredException::class);

        $this->provider()->getResourceOwner($this->token($this->claims(['exp' => time() - 3600, 'iat' => time() - 7200]), $this->key));
    }

    public function testRejectsTokenSignedWithAnotherKey(): void
    {
        $this->expectException(SignatureInvalidException::class);

        $this->provider()->getResourceOwner($this->token($this->claims(), $this->generateKey()));
    }

    public function testRejectsMissingIdToken(): void
    {
        $this->expectException(IdentityProviderException::class);

        $this->provider()->getResourceOwner(new AccessToken(['access_token' => 'x']));
    }

    public function testScopesAreSpaceSeparated(): void
    {
        $url = $this->provider()->getAuthorizationUrl(['scope' => ['openid', 'profile']]);

        $this->assertStringStartsWith(self::ISSUER.'/auth?', $url);
        $this->assertStringContainsString('scope=openid%20profile', $url);
    }

    private function provider(): TelegramProvider
    {
        $details = openssl_pkey_get_details($this->key);
        \assert(\is_array($details) && \is_array($details['rsa']));
        $jwks = ['keys' => [[
            'kty' => 'RSA',
            'use' => 'sig',
            'alg' => 'RS256',
            'kid' => 'test',
            'n' => $this->base64Url($details['rsa']['n']),
            'e' => $this->base64Url($details['rsa']['e']),
        ]]];

        $http = new Client(['handler' => HandlerStack::create(new MockHandler([
            new Response(200, ['Content-Type' => 'application/json'], json_encode($jwks, \JSON_THROW_ON_ERROR)),
        ]))]);

        return new TelegramProvider(
            ['clientId' => self::CLIENT_ID, 'clientSecret' => 'secret', 'redirectUri' => 'https://example.test/auth/telegram/callback'],
            ['httpClient' => $http],
        );
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function token(array $claims, \OpenSSLAsymmetricKey $signWith): AccessToken
    {
        $pem = '';
        openssl_pkey_export($signWith, $pem);
        \assert(\is_string($pem));

        return new AccessToken(['access_token' => 'x', 'id_token' => JWT::encode($claims, $pem, 'RS256', 'test')]);
    }

    /**
     * @param array<string, mixed> $override
     *
     * @return array<string, mixed>
     */
    private function claims(array $override = []): array
    {
        return $override + [
            'iss' => self::ISSUER,
            'aud' => self::CLIENT_ID,
            'sub' => '777',
            'preferred_username' => 'maks',
            'iat' => time(),
            'exp' => time() + 600,
        ];
    }

    private function base64Url(mixed $binary): string
    {
        \assert(\is_string($binary));

        return mb_rtrim(strtr(base64_encode($binary), '+/', '-_'), '=');
    }

    private function generateKey(): \OpenSSLAsymmetricKey
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => \OPENSSL_KEYTYPE_RSA]);
        $this->assertInstanceOf(\OpenSSLAsymmetricKey::class, $key);

        return $key;
    }
}
