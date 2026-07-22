<?php

namespace Tests\Unit;

use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class UserGmailConnectionTest extends TestCase
{
    public function test_access_token_status_when_not_connected(): void
    {
        $user = new User([
            'google_refresh_token' => null,
        ]);

        $this->assertFalse($user->hasGmailConnected());
        $this->assertNull($user->isGmailAccessTokenExpired());
        $this->assertSame('Nije povezan', $user->gmailAccessTokenStatus()['label']);
    }

    public function test_access_token_status_when_expired(): void
    {
        $user = new User([
            'google_refresh_token' => str_repeat('x', 40),
            'google_token_expires_at' => Carbon::now()->subHour(),
        ]);

        $this->assertTrue($user->isGmailAccessTokenExpired());
        $this->assertSame('Istekao', $user->gmailAccessTokenStatus()['label']);
    }

    public function test_access_token_status_when_valid(): void
    {
        $user = new User([
            'google_refresh_token' => str_repeat('x', 40),
            'google_token_expires_at' => Carbon::now()->addHour(),
        ]);

        $this->assertFalse($user->isGmailAccessTokenExpired());
        $this->assertSame('Važeći', $user->gmailAccessTokenStatus()['label']);
    }
}
