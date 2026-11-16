<?php

declare(strict_types=1);

namespace App\EventListener;

use Karser\Recaptcha3Bundle\ReCaptcha\ReCaptcha;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;

/**
 * Verifies the reCAPTCHA v3 token on password logins of the main firewall (OAuth logins are skipped).
 * Runs after the CSRF check (512) and before the password check (0).
 */
#[AsEventListener(dispatcher: 'security.event_dispatcher.main', priority: 256)]
final readonly class LoginRecaptchaListener
{
    public const string ACTION = 'login';

    public const string TOKEN_FIELD = 'recaptcha_token';

    public function __construct(
        #[Autowire(service: 'karser_recaptcha3.google.recaptcha')]
        private ReCaptcha $recaptcha,
        private RequestStack $requestStack,
        #[Autowire(param: 'karser_recaptcha3.enabled')]
        private bool $enabled,
    ) {
    }

    public function __invoke(CheckPassportEvent $event): void
    {
        if (!$this->enabled || !$event->getPassport()->hasBadge(PasswordCredentials::class)) {
            return;
        }

        $request = $this->requestStack->getMainRequest();
        $response = $this->recaptcha->verify(
            (string) $request?->request->getString(self::TOKEN_FIELD),
            $request?->getClientIp(),
        );

        if (!$response->isSuccess() || self::ACTION !== $response->getAction()) {
            throw new CustomUserMessageAuthenticationException('Our robot detector is suspicious. Try again.');
        }
    }
}
