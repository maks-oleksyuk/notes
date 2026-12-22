<?php

declare(strict_types=1);

use App\Services\ReCaptchaService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Http;

covers(ReCaptchaService::class);

describe('Services | ReCaptcha', function (): void {
    beforeEach(function (): void {
        $this->service = App::make(ReCaptchaService::class);
        config(['recaptcha.secret_key' => 'test-secret', 'recaptcha.min_score' => 0.5]);
    });

    it('returns false for blank token without calling Google', function (string $token): void {
        Http::fake();

        expect($this->service->verify($token, 'login'))->toBeFalse();

        Http::assertNothingSent();
    })->with(['', '   ']);

    it('returns false for invalid response', function (array $body, int $status = 200): void {
        Http::fake(['*' => Http::response($body, $status)]);

        expect($this->service->verify('token', 'login'))->toBeFalse();
    })->with([
        'http failure' => [[], 500],
        'http failure with valid-looking body' => [['success' => true, 'score' => 0.9, 'action' => 'login'], 500],
        'success false' => [['success' => false, 'score' => 0.9, 'action' => 'login']],
        'success key absent' => [['score' => 0.9, 'action' => 'login']],
        'score below minimum' => [['success' => true, 'score' => 0.4, 'action' => 'login']],
        'score key absent, min above zero' => [['success' => true, 'action' => 'login']],
        'action mismatch' => [['success' => true, 'score' => 0.9, 'action' => 'register']],
    ]);

    it('returns true for valid response', function (array $body, string $action = 'login', float $minScore = 0.5): void {
        config(['recaptcha.min_score' => $minScore]);
        Http::fake(['*' => Http::response($body)]);

        expect($this->service->verify('token', $action))->toBeTrue();
    })->with([
        'full response' => [['success' => true, 'score' => 0.9, 'action' => 'login']],
        'score at minimum' => [['success' => true, 'score' => 0.5, 'action' => 'login']],
        'score key absent, min zero' => [['success' => true, 'action' => 'login'], 'login', 0.0],
        'action key absent, empty action expected' => [['success' => true, 'score' => 0.9], ''],
    ]);

    it('returns false when Google is unreachable', function (): void {
        Http::fake(['*' => Http::failedConnection()]);

        expect($this->service->verify('token', 'login'))->toBeFalse();
    });

    it('sends secret, token and remote ip to google siteverify', function (): void {
        Http::fake(['*' => Http::response(['success' => true, 'score' => 0.9, 'action' => 'login'])]);

        $this->service->verify('my-token', 'login');

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), 'siteverify')
            && $request['secret'] === 'test-secret'
            && $request['response'] === 'my-token'
            && isset($request['remoteip'])
        );
    });
});
