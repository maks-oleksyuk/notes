<?php

declare(strict_types=1);

namespace App\Controller;

use App\Enum\OAuthProvider;
use App\EventListener\LoginRecaptchaListener;
use Karser\Recaptcha3Bundle\Form\Recaptcha3Type;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

final class SecurityController extends AbstractController
{
    /**
     * @param array<string, list<string>> $oauthKeys client id and secret per OAuthProvider value
     */
    public function __construct(
        private readonly AuthenticationUtils $authenticationUtils,
        #[Autowire([
            'google' => ['%env(GOOGLE_CLIENT_ID)%', '%env(GOOGLE_CLIENT_SECRET)%'],
            'facebook' => ['%env(FACEBOOK_CLIENT_ID)%', '%env(FACEBOOK_CLIENT_SECRET)%'],
            'github' => ['%env(GITHUB_CLIENT_ID)%', '%env(GITHUB_CLIENT_SECRET)%'],
            'telegram' => ['%env(TELEGRAM_CLIENT_ID)%', '%env(TELEGRAM_CLIENT_SECRET)%'],
        ])]
        private readonly array $oauthKeys,
    ) {}

    #[Route(path: '/login', name: 'app_login')]
    public function login(): Response
    {
        if ($this->getUser() instanceof UserInterface) {
            return $this->redirectToRoute('admin');
        }

        $error = $this->authenticationUtils->getLastAuthenticationError();
        $lastUsername = $this->authenticationUtils->getLastUsername();

        return $this->render('security/login.html.twig', [
            'oauth_providers' => array_filter(
                OAuthProvider::cases(),
                fn (OAuthProvider $provider): bool => !\in_array('', $this->oauthKeys[$provider->value], true),
            ),

            // parameters usually defined in Symfony login forms
            'error' => $error,
            'last_username' => $lastUsername,

            // OPTIONAL parameters to customize the login form:

            // the translation_domain to use (define this option only if you are
            // rendering the login template in a regular Symfony controller; when
            // rendering it from an EasyAdmin Dashboard this is automatically set to
            // the same domain as the rest of the Dashboard)
            'translation_domain' => 'admin',

            // by default EasyAdmin displays a black square as its default favicon;
            // use this method to display a custom favicon: the given path is passed
            // "as is" to the Twig asset() function:
            // <link rel="shortcut icon" href="{{ asset('...') }}">
            'favicon_path' => '/favicon.ico',

            // the title visible above the login form (define this option only if you are
            // rendering the login template in a regular Symfony controller; when rendering
            // it from an EasyAdmin Dashboard this is automatically set as the Dashboard title)
            'page_title' => 'Sign in',

            // the string used to generate the CSRF token. If you don't define
            // this parameter, the login form won't include a CSRF token
            'csrf_token_intention' => 'authenticate',

            // the URL users are redirected to after the login (default: '/admin')
            'target_path' => $this->generateUrl('admin'),

            // the label displayed for the username form field (the |trans filter is applied to it)
            'username_label' => 'Username',

            // the label displayed for the password form field (the |trans filter is applied to it)
            'password_label' => 'Password',

            // the label displayed for the Sign In form button (the |trans filter is applied to it)
            'sign_in_label' => 'Sign in',

            // whether to enable or not the "forgot password?" link (default: false)
            // 'forgot_password_enabled' => true,

            // the path (i.e. a relative or absolute URL) to visit when clicking the "forgot password?" link (default: '#')
            // 'forgot_password_path' => $this->generateUrl('...', ['...' => '...']),

            // the label displayed for the "forgot password?" link (the |trans filter is applied to it)
            // 'forgot_password_label' => 'Forgot your password?',

            // whether to enable or not the "remember me" checkbox (default: false)
            'remember_me_enabled' => true,

            // whether to check by default the "remember me" checkbox (default: false)
            'remember_me_checked' => true,

            // the label displayed for the remember me checkbox (the |trans filter is applied to it)
            'remember_me_label' => 'Remember me',

            // standalone reCAPTCHA field (form_login is not a Symfony Form); verified by LoginRecaptchaListener
            'recaptcha' => $this->container->get('form.factory')->createNamed(
                LoginRecaptchaListener::TOKEN_FIELD,
                Recaptcha3Type::class,
                options: ['action_name' => LoginRecaptchaListener::ACTION],
            )->createView(),
        ]);
    }

    #[Route(path: '/logout', name: 'app_logout')]
    public function logout(): never
    {
        throw new \LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }
}
