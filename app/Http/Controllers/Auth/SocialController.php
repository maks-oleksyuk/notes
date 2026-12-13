<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\AuthenticateWithSocialAction;
use App\Enums\SocialProvider;
use App\Exceptions\SocialSignInException;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Redirector;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

final readonly class SocialController
{
    public function __construct(
        private Redirector $redirector,
        private AuthenticateWithSocialAction $authenticateWithSocial,
    ) {}

    public function redirect(SocialProvider $provider): SymfonyRedirectResponse
    {
        $driver = Socialite::driver($provider->value);

        if ($driver instanceof AbstractProvider) {
            $driver->with($provider->redirectParameters());
        }

        return $driver->redirect();
    }

    public function callback(SocialProvider $provider): RedirectResponse
    {
        try {
            ($this->authenticateWithSocial)($provider);
        } catch (SocialSignInException $socialSignInException) {
            Notification::make()
                ->title($socialSignInException->getMessage())
                ->danger()
                ->send();

            return $this->redirector->route('filament.admin.auth.login');
        }

        return $this->redirector->intended(
            filament()->getDefaultPanel()->getUrl(),
        );
    }
}
