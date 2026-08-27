<?php

namespace Tests\Unit\Meeting;

use App\Models\MeetingZapisnik;
use App\Models\User;
use App\Services\Meeting\ZapisnikNotificationSender;
use Tests\TestCase;

class ZapisnikNotificationSenderTest extends TestCase
{
    public function test_skips_when_participants_have_no_email(): void
    {
        $sender = $this->app->make(ZapisnikNotificationSender::class);
        $zapisnik = new MeetingZapisnik([
            'title' => 'Interni',
            'participants' => 'Samo ime bez mejla',
        ]);
        $user = new User(['name' => 'Ana', 'email' => 'ana@example.com']);

        $result = $sender->send($zapisnik, $user);

        $this->assertSame(0, $result['email']);
        $this->assertSame(0, $result['in_app']);
        $this->assertSame('nema_primalaca', $result['skipped_reason']);
    }

    public function test_notification_body_includes_title_and_drive_link(): void
    {
        $zapisnik = new MeetingZapisnik([
            'title' => 'Koordinacija',
            'drive_web_view_link' => 'https://drive.google.com/file/d/abc',
        ]);

        $body = $zapisnik->notificationBody();

        $this->assertStringContainsString('Koordinacija', $body);
        $this->assertStringContainsString('Dokument:', $body);
        $this->assertStringContainsString('https://drive.google.com/file/d/abc', $body);
        $this->assertStringNotContainsString('Pregled u aplikaciji', $body);
        $this->assertSame('Zapisnik sastanka — Koordinacija', $zapisnik->notificationSubject());
        $this->assertSame('https://drive.google.com/file/d/abc', $zapisnik->sharedDocumentUrl());
    }
}
