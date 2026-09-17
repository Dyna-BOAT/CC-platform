<?php

namespace Tests\Unit;

use App\Services\Ponude\GmailUpitReplyService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class GmailUpitReplyServiceTest extends TestCase
{
    public function test_removes_gmail_quoted_history_from_reply(): void
    {
        $body = "Nova ponuda je u prilogu.\n\nOn Wed, Sep 16, 2026 at 1:04 PM Marko <marko@example.com> wrote:\n> Poštovani,\n> Pošaljite ponudu.";

        $this->assertSame('Nova ponuda je u prilogu.', $this->stripQuotedHistory($body));
    }

    public function test_removes_outlook_original_message_from_reply(): void
    {
        $body = "Dostavljamo ispravku.\n\n-----Original Message-----\nFrom: Marko <marko@example.com>\nSent: Wednesday, September 16, 2026";

        $this->assertSame('Dostavljamo ispravku.', $this->stripQuotedHistory($body));
    }

    private function stripQuotedHistory(string $body): string
    {
        $method = new ReflectionMethod(GmailUpitReplyService::class, 'stripQuotedHistory');
        $method->setAccessible(true);

        return $method->invoke(new GmailUpitReplyService, $body);
    }
}
