<?php

namespace Tests\Unit;

use App\Models\MeetingZapisnik;
use Tests\TestCase;

class MeetingZapisnikParticipantRecipientsTest extends TestCase
{
    public function test_parses_name_angle_email_and_skips_duplicates(): void
    {
        $zapisnik = new MeetingZapisnik([
            'participants' => "Ana Anić <ana@example.com>; Marko <marko@example.com>; ana@example.com",
        ]);

        $this->assertSame([
            ['email' => 'ana@example.com', 'label' => 'Ana Anić'],
            ['email' => 'marko@example.com', 'label' => 'Marko'],
        ], $zapisnik->participantRecipients());
    }

    public function test_parses_bare_email_and_parenthesized_email(): void
    {
        $zapisnik = new MeetingZapisnik([
            'participants' => "ivan@firma.rs\nPetar Petrović (petar@firma.rs)",
        ]);

        $this->assertSame([
            ['email' => 'ivan@firma.rs', 'label' => 'ivan@firma.rs'],
            ['email' => 'petar@firma.rs', 'label' => 'Petar Petrović'],
        ], $zapisnik->participantRecipients());
    }

    public function test_skips_names_without_email(): void
    {
        $zapisnik = new MeetingZapisnik([
            'participants' => 'Samo ime bez mejla;  ',
        ]);

        $this->assertSame([], $zapisnik->participantRecipients());
    }
}
