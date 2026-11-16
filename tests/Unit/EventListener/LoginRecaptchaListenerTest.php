<?php

declare(strict_types=1);

namespace App\Tests\Unit\EventListener;

use App\EventListener\LoginRecaptchaListener;
use Karser\Recaptcha3Bundle\ReCaptcha\ReCaptcha;
use Karser\Recaptcha3Bundle\ReCaptcha\RequestMethod;
use Karser\Recaptcha3Bundle\ReCaptcha\RequestParameters;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AuthenticatorInterface;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;

#[CoversClass(LoginRecaptchaListener::class)]
final class LoginRecaptchaListenerTest extends TestCase
{
    private const string VALID = '{"success": true, "score": 0.9, "action": "login"}';

    public function testPassesWithValidToken(): void
    {
        $this->expectNotToPerformAssertions();

        $this->listener(self::VALID, 'token')($this->passwordLogin());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rejectedProvider(): iterable
    {
        yield 'missing token' => [self::VALID, ''];
        yield 'google says no' => ['{"success": false}', 'token'];
        yield 'low score' => ['{"success": true, "score": 0.1, "action": "login"}', 'token'];
        yield 'token from another action' => ['{"success": true, "score": 0.9, "action": "register"}', 'token'];
    }

    #[DataProvider('rejectedProvider')]
    public function testRejectsInvalidToken(string $googleResponse, string $token): void
    {
        $this->expectException(CustomUserMessageAuthenticationException::class);

        $this->listener($googleResponse, $token)($this->passwordLogin());
    }

    public function testSkipsWhenDisabled(): void
    {
        $this->expectNotToPerformAssertions();

        $this->listener('{"success": false}', '', enabled: false)($this->passwordLogin());
    }

    public function testSkipsNonPasswordLogins(): void
    {
        $this->expectNotToPerformAssertions();

        $event = new CheckPassportEvent(
            $this->createStub(AuthenticatorInterface::class),
            new SelfValidatingPassport(new UserBadge('oauth-user')),
        );

        $this->listener('{"success": false}', '')($event);
    }

    private function listener(string $googleResponse, string $token, bool $enabled = true): LoginRecaptchaListener
    {
        $recaptcha = new ReCaptcha('secret', new readonly class($googleResponse) implements RequestMethod {
            public function __construct(private string $response)
            {
            }

            public function submit(RequestParameters $params): string
            {
                return $this->response;
            }
        });
        $recaptcha->setScoreThreshold(0.5);

        $requestStack = new RequestStack();
        $requestStack->push(Request::create('/login', Request::METHOD_POST, [LoginRecaptchaListener::TOKEN_FIELD => $token]));

        return new LoginRecaptchaListener($recaptcha, $requestStack, $enabled);
    }

    private function passwordLogin(): CheckPassportEvent
    {
        return new CheckPassportEvent(
            $this->createStub(AuthenticatorInterface::class),
            new Passport(new UserBadge('admin'), new PasswordCredentials('admin')),
        );
    }
}
