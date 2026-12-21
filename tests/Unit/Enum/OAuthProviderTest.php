<?php

declare(strict_types=1);

namespace App\Tests\Unit\Enum;

use App\Enum\OAuthProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OAuthProvider::class)]
final class OAuthProviderTest extends TestCase
{
    public function testScopes(): void
    {
        $this->assertSame(['openid', 'email', 'profile'], OAuthProvider::Google->scopes());
        $this->assertSame(['public_profile', 'email'], OAuthProvider::Facebook->scopes());
        $this->assertSame(['user:email'], OAuthProvider::GitHub->scopes());
        $this->assertSame(['openid'], OAuthProvider::Telegram->scopes());
    }

    public function testEmailVerification(): void
    {
        $this->assertFalse(OAuthProvider::Google->isEmailVerified([]));
        $this->assertTrue(OAuthProvider::Google->isEmailVerified(['email_verified' => true]));
        $this->assertTrue(OAuthProvider::Facebook->isEmailVerified([]));
        $this->assertTrue(OAuthProvider::GitHub->isEmailVerified([]));
        $this->assertTrue(OAuthProvider::Telegram->isEmailVerified([]));
    }

    public function testLinksByEmail(): void
    {
        $this->assertTrue(OAuthProvider::Google->linksByEmail());
        $this->assertTrue(OAuthProvider::Facebook->linksByEmail());
        $this->assertFalse(OAuthProvider::GitHub->linksByEmail());
        $this->assertFalse(OAuthProvider::Telegram->linksByEmail());
    }
}
