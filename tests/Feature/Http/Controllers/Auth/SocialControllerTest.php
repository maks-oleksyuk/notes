<?php

declare(strict_types=1);

use App\Actions\Auth\AuthenticateWithSocialAction;
use App\Enums\SocialProvider;
use App\Exceptions\SocialSignInException;
use App\Http\Controllers\Auth\SocialController;
use App\Models\SocialAccount;
use App\Models\User;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GithubProvider;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use SocialiteProviders\OpenIDConnect\Providers\TelegramProvider;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;

covers(AuthenticateWithSocialAction::class, SocialController::class, SocialSignInException::class, SocialProvider::class);

/**
 * @param  array<mixed>|null  $raw  Defaults to a payload the provider counts as a verified email.
 */
function mockSocialiteCallback(SocialProvider $provider, ?string $email, string $socialId, ?array $raw = null): void
{
    $socialiteUser = (new SocialiteUser)
        ->setRaw($raw ?? ($provider === SocialProvider::Google ? ['email_verified' => true] : []))
        ->map(['id' => $socialId, 'name' => 'Social Name', 'email' => $email]);

    $driver = Mockery::mock(Provider::class);
    $driver->shouldReceive('user')->once()->andReturn($socialiteUser);

    Socialite::shouldReceive('driver')->with($provider->value)->once()->andReturn($driver);
}

function callbackUrl(SocialProvider $provider): string
{
    return route('auth.callback', $provider);
}

dataset('email providers', [
    'google' => SocialProvider::Google,
    'facebook' => SocialProvider::Facebook,
    'github' => SocialProvider::GitHub,
]);

describe('Http | Controllers | Auth | Social', function (): void {
    it('redirects to the provider', function (SocialProvider $provider): void {
        $driver = Mockery::mock(Provider::class);
        $driver->shouldReceive('redirect')
            ->once()
            ->andReturn(new SymfonyRedirectResponse('https://provider.example/oauth'));

        Socialite::shouldReceive('driver')->with($provider->value)->once()->andReturn($driver);

        $this->get(route('auth.redirect', $provider))->assertRedirect('https://provider.example/oauth');
    })->with(SocialProvider::cases());

    it('resolves the Telegram driver from the OIDC connection', function (): void {
        expect(Socialite::driver(SocialProvider::Telegram->value))->toBeInstanceOf(TelegramProvider::class);
    });

    it('passes extra parameters to the authorization page', function (SocialProvider $provider, string $driverClass, array $parameters): void {
        $driver = Mockery::mock($driverClass);
        $driver->shouldReceive('with')->with($parameters)->once()->andReturnSelf();
        $driver->shouldReceive('redirect')->once()->andReturn(new RedirectResponse('https://provider.example/oauth'));

        Socialite::shouldReceive('driver')->with($provider->value)->once()->andReturn($driver);

        $this->get(route('auth.redirect', $provider))->assertRedirect('https://provider.example/oauth');
    })->with([
        'google asks for an account' => [SocialProvider::Google, GoogleProvider::class, ['prompt' => 'select_account']],
        'github asks for an account' => [SocialProvider::GitHub, GithubProvider::class, ['prompt' => 'select_account']],
        'telegram gets the app locale' => [SocialProvider::Telegram, TelegramProvider::class, ['lang' => 'en']],
    ]);

    it('logs in a Telegram user linked by provider id', function (): void {
        $user = User::factory()->linkedTo(SocialProvider::Telegram, '42')->create();

        mockSocialiteCallback(SocialProvider::Telegram, null, '42');

        $this->get(callbackUrl(SocialProvider::Telegram))->assertRedirect(url('/admin'));

        $this->assertAuthenticatedAs($user);
    });

    it('never links a Telegram account by email', function (): void {
        User::factory()->create(['email' => 'member@example.com']);

        mockSocialiteCallback(SocialProvider::Telegram, 'member@example.com', '42');

        $this->get(callbackUrl(SocialProvider::Telegram))->assertRedirect(route('filament.admin.auth.login'));

        Notification::assertNotified(__('auth/social.no_account', ['provider' => 'Telegram']));

        $this->assertGuest();
        $this->assertDatabaseCount(SocialAccount::class, 0);
    });

    it('returns 404 for an unknown provider', function (): void {
        $this->get('/auth/myspace')->assertNotFound();
        $this->get('/auth/myspace/callback')->assertNotFound();
    });

    it('logs in a user already linked by provider id', function (SocialProvider $provider): void {
        $user = User::factory()->linkedTo($provider, 'social-1')->create(['email' => 'member@example.com']);

        mockSocialiteCallback($provider, 'member@example.com', 'social-1');

        $this->get(callbackUrl($provider))
            ->assertRedirect(url('/admin'))
            // proves `login(remember: true)` — no recaller cookie is queued otherwise
            ->assertCookie(Auth::guard()->getRecallerName());

        $this->assertAuthenticatedAs($user);
    })->with('email providers');

    it('still logs the user in after their provider email changed', function (SocialProvider $provider): void {
        $user = User::factory()->linkedTo($provider, 'social-1')->create([
            'name' => 'Stable Name',
            'email' => 'old@example.com',
        ]);

        mockSocialiteCallback($provider, 'new@example.com', 'social-1');

        $this->get(callbackUrl($provider))->assertRedirect(url('/admin'));

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas(User::class, ['id' => $user->id, 'email' => 'old@example.com', 'name' => 'Stable Name']);
        $this->assertDatabaseCount(SocialAccount::class, 1);
    })->with('email providers');

    it('links the provider id on the first login of an existing account', function (SocialProvider $provider): void {
        $user = User::factory()->create([
            'name' => 'Stable Name',
            'email' => 'member@example.com',
        ]);

        mockSocialiteCallback($provider, 'member@example.com', 'social-2');

        $this->get(callbackUrl($provider))->assertRedirect(url('/admin'));

        $this->assertAuthenticatedAs($user);
        $this->assertDatabaseHas(User::class, ['id' => $user->id, 'email' => 'member@example.com', 'name' => 'Stable Name']);
        $this->assertDatabaseHas(SocialAccount::class, [
            'user_id' => $user->id,
            'provider' => $provider->value,
            'provider_id' => 'social-2',
        ]);
    })->with('email providers');

    it('rejects login when no account matches the provider email', function (SocialProvider $provider): void {
        mockSocialiteCallback($provider, 'ghost@example.com', 'social-x');

        $this->get(callbackUrl($provider))->assertRedirect(route('filament.admin.auth.login'));

        Notification::assertNotified(__('auth/social.no_account', ['provider' => $provider->label()]));

        $this->assertGuest();
        $this->assertDatabaseCount(User::class, 0);
    })->with('email providers');

    it('rejects login when the email is linked to a different provider account', function (SocialProvider $provider): void {
        $user = User::factory()->linkedTo($provider, 'social-original')->create(['email' => 'member@example.com']);

        mockSocialiteCallback($provider, 'member@example.com', 'social-impostor');

        $this->get(callbackUrl($provider))->assertRedirect(route('filament.admin.auth.login'));

        Notification::assertNotified(__('auth/social.identity_mismatch', ['provider' => $provider->label()]));

        $this->assertGuest();
        $this->assertDatabaseHas(SocialAccount::class, [
            'user_id' => $user->id,
            'provider' => $provider->value,
            'provider_id' => 'social-original',
        ]);
        $this->assertDatabaseMissing(SocialAccount::class, ['provider_id' => 'social-impostor']);
    })->with('email providers');

    it('rejects an unverified email without linking the account', function (SocialProvider $provider, ?string $email, array $raw): void {
        User::factory()->create(['email' => 'member@example.com']);

        mockSocialiteCallback($provider, $email, 'social-evil', $raw);

        $this->get(callbackUrl($provider))->assertRedirect(route('filament.admin.auth.login'));

        Notification::assertNotified(__('auth/social.unverified_email', ['provider' => $provider->label()]));

        $this->assertGuest();
        $this->assertDatabaseCount(SocialAccount::class, 0);
    })->with([
        'google flag false' => [SocialProvider::Google, 'member@example.com', ['email_verified' => false]],
        'google flag missing' => [SocialProvider::Google, 'member@example.com', []],
        'facebook without email' => [SocialProvider::Facebook, null, []],
        'github without email' => [SocialProvider::GitHub, null, []],
    ]);

    it('redirects to login with an error when Socialite throws', function (SocialProvider $provider): void {
        $driver = Mockery::mock(Provider::class);
        $driver->shouldReceive('user')->once()->andThrow(new RuntimeException('denied'));

        Socialite::shouldReceive('driver')->with($provider->value)->once()->andReturn($driver);

        $this->get(callbackUrl($provider))->assertRedirect(route('filament.admin.auth.login'));

        Notification::assertNotified(__('auth/social.failed', ['provider' => $provider->label()]));

        $this->assertGuest();
    })->with(SocialProvider::cases());

    it('rejects a Socialite user that is not an OAuth2 user', function (): void {
        $minimalUser = new class implements Laravel\Socialite\Contracts\User
        {
            public function getId()
            {
                return 'google-minimal';
            }

            public function getNickname()
            {
                return null;
            }

            public function getName(): string
            {
                return 'Minimal';
            }

            public function getEmail(): string
            {
                return 'minimal@example.com';
            }

            public function getAvatar()
            {
                return null;
            }
        };

        $driver = Mockery::mock(Provider::class);
        $driver->shouldReceive('user')->once()->andReturn($minimalUser);
        Socialite::shouldReceive('driver')->with('google')->once()->andReturn($driver);

        $this->get(callbackUrl(SocialProvider::Google))->assertRedirect(route('filament.admin.auth.login'));

        Notification::assertNotified(__('auth/social.failed', ['provider' => 'Google']));

        $this->assertGuest();
        $this->assertDatabaseMissing(User::class, ['email' => 'minimal@example.com']);
    });
});
