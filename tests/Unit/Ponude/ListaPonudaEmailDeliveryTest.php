<?php

namespace Tests\Unit\Ponude;

use App\Models\ListaPonuda;
use Tests\TestCase;

class ListaPonudaEmailDeliveryTest extends TestCase
{
    public function test_email_delivery_recipients_normalizes_snapshot(): void
    {
        $lista = new ListaPonuda([
            'email_status' => ListaPonuda::EMAIL_STATUS_DELIMICNO,
            'email_error' => 'Email ka a@x.rs: Gmail greška',
            'emails_sent_count' => 1,
            'email_recipients' => [[
                'id' => 10,
                'naziv' => 'Partner A',
                'selected_emails' => ['a@x.rs', 'b@x.rs'],
                'primary' => 'a@x.rs',
                'actual_to' => 'a@x.rs',
                'actual_cc' => ['b@x.rs'],
                'send_status' => 'sent',
                'send_error' => null,
                'sent_at' => '2026-07-21T10:00:00+02:00',
            ], [
                'id' => 11,
                'naziv' => 'Partner B',
                'selected_emails' => ['c@y.rs'],
                'primary' => 'c@y.rs',
                'actual_to' => 'c@y.rs',
                'actual_cc' => [],
                'send_status' => 'failed',
                'send_error' => 'Gmail nalog nije povezan',
                'sent_at' => null,
            ]],
        ]);

        $rows = $lista->emailDeliveryRecipients();

        $this->assertCount(2, $rows);
        $this->assertSame('Poslato', $rows[0]['send_status_label']);
        $this->assertSame('Greška pri slanju', $rows[1]['send_status_label']);
        $this->assertSame('Gmail nalog nije povezan', $rows[1]['send_error']);
    }
}
