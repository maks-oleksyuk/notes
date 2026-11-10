<?php

declare(strict_types=1);

namespace App\Security;

use Firebase\JWT\JWK;
use Firebase\JWT\JWT;
use League\OAuth2\Client\OptionProvider\HttpBasicAuthOptionProvider;
use League\OAuth2\Client\Provider\AbstractProvider;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Provider\GenericResourceOwner;
use League\OAuth2\Client\Provider\ResourceOwnerInterface;
use League\OAuth2\Client\Token\AccessToken;
use League\OAuth2\Client\Tool\BearerAuthorizationTrait;
use Psr\Http\Message\ResponseInterface;

/**
 * Log in with Telegram (OpenID Connect, https://core.telegram.org/widgets/login).
 *
 * Telegram has no UserInfo endpoint: the resource owner is the verified ID token itself.
 */
final class TelegramProvider extends AbstractProvider
{
    use BearerAuthorizationTrait;

    private const string ISSUER = 'https://oauth.telegram.org';

    /**
     * @param array<string, mixed> $options
     * @param array<string, mixed> $collaborators
     */
    public function __construct(array $options = [], array $collaborators = [])
    {
        // Telegram expects client credentials in the Authorization header of the token request.
        $collaborators += ['optionProvider' => new HttpBasicAuthOptionProvider()];

        parent::__construct($options, $collaborators);
    }

    public function getBaseAuthorizationUrl(): string
    {
        return self::ISSUER.'/auth';
    }

    /**
     * @param array<mixed> $params
     */
    public function getBaseAccessTokenUrl(array $params): string
    {
        return self::ISSUER.'/token';
    }

    public function getResourceOwnerDetailsUrl(AccessToken $token): string
    {
        throw new \LogicException('Telegram has no UserInfo endpoint, the ID token is the resource owner.');
    }

    /**
     * @return list<string>
     */
    protected function getDefaultScopes(): array
    {
        return ['openid'];
    }

    protected function getScopeSeparator(): string
    {
        return ' ';
    }

    /**
     * @param array<mixed>|string $data
     */
    protected function checkResponse(ResponseInterface $response, $data): void
    {
        if ($response->getStatusCode() >= 400) {
            throw new IdentityProviderException($response->getReasonPhrase(), $response->getStatusCode(), $data);
        }
    }

    /**
     * @return array<mixed>
     */
    protected function fetchResourceOwnerDetails(AccessToken $token): array
    {
        $idToken = $token->getValues()['id_token'] ?? null;
        if (!\is_string($idToken) || '' === $idToken) {
            throw new IdentityProviderException('Telegram did not return an ID token.', 0, '');
        }

        // ponytail: JWKS is fetched on every login, cache it if logins ever become frequent.
        /** @var array{keys: array<array<string, mixed>>} $jwks */
        $jwks = $this->getParsedResponse($this->getRequest(self::METHOD_GET, self::ISSUER.'/.well-known/jwks.json'));

        // Verifies the signature (RS256, Telegram's default) and exp/nbf/iat.
        $claims = (array) JWT::decode($idToken, JWK::parseKeySet($jwks, 'RS256'));

        if (self::ISSUER !== ($claims['iss'] ?? null)) {
            throw new IdentityProviderException('Unexpected ID token issuer.', 0, $claims);
        }

        $audiences = array_map(static fn (mixed $aud): string => \is_scalar($aud) ? (string) $aud : '', (array) ($claims['aud'] ?? []));
        if (!\in_array($this->clientId, $audiences, true)) {
            throw new IdentityProviderException('ID token audience does not match the client id.', 0, $claims);
        }

        return $claims;
    }

    /**
     * @param array<mixed> $response
     */
    protected function createResourceOwner(array $response, AccessToken $token): ResourceOwnerInterface
    {
        return new GenericResourceOwner($response, 'sub');
    }
}
