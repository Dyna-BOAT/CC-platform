<?php

namespace Tests\Feature;

use App\Models\MeetingZapisnik;
use App\Models\User;
use App\Support\EmailNotificationTypes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class MeetingZapisnikReadyForSendTest extends TestCase
{
    use RefreshDatabase;

    public function test_cannot_send_email_until_zapisnik_is_marked_ready(): void
    {
        $user = User::factory()->create();
        $zapisnik = $this->makeZapisnik($user);

        $this->actingAs($user)
            ->from(route('meeting.zapisnik.show', $zapisnik))
            ->post(route('notifications.email.send'), [
                'type' => EmailNotificationTypes::ZAPISNIK_SASTANKA,
                'zapisnik_id' => $zapisnik->id,
                'recipients' => ['ana@example.com'],
                'subject' => 'Zapisnik',
                'body' => 'Tekst',
            ])
            ->assertRedirect(route('meeting.zapisnik.show', $zapisnik))
            ->assertSessionHas('error', 'Prvo označite zapisnik kao spreman za slanje (pročitajte dokument, sačuvajte Word na Drive ili otpremite fajl).');
    }

    public function test_author_can_mark_zapisnik_ready_without_project_drive(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $zapisnik = $this->makeZapisnik($user);

        $this->actingAs($user)
            ->post(route('meeting.zapisnik.ready', $zapisnik), [
                'confirmed' => '1',
            ])
            ->assertRedirect(route('meeting.zapisnik.show', $zapisnik))
            ->assertSessionHas('success');

        $zapisnik->refresh();
        $this->assertTrue($zapisnik->isReadyForSend());
        $this->assertSame($user->id, (int) $zapisnik->ready_for_send_by);
        $this->assertNotEmpty($zapisnik->ready_docx_path);
        Storage::disk('local')->assertExists($zapisnik->ready_docx_path);
    }

    public function test_saving_format_clears_ready_for_send(): void
    {
        Storage::fake('local');
        $user = User::factory()->create();
        $zapisnik = $this->makeZapisnik($user);

        $this->actingAs($user)
            ->post(route('meeting.zapisnik.ready', $zapisnik), ['confirmed' => '1'])
            ->assertRedirect();

        $this->actingAs($user)
            ->post(route('meeting.zapisnik.format', $zapisnik), [
                'title' => 'Izmenjen naslov',
                'meeting_type' => 'interni',
                'export_format' => 'docx',
                'transcript' => 'Novi tok sastanka',
                'conclusions' => 'Novi zaključak',
            ])
            ->assertRedirect(route('meeting.zapisnik.show', $zapisnik));

        $zapisnik->refresh();
        $this->assertFalse($zapisnik->isReadyForSend());
        $this->assertSame('Izmenjen naslov', $zapisnik->title);
    }

    public function test_mark_ready_requires_confirmation(): void
    {
        $user = User::factory()->create();
        $zapisnik = $this->makeZapisnik($user);

        $this->actingAs($user)
            ->from(route('meeting.zapisnik.show', $zapisnik))
            ->post(route('meeting.zapisnik.ready', $zapisnik), [])
            ->assertRedirect(route('meeting.zapisnik.show', $zapisnik))
            ->assertSessionHasErrors('confirmed');
    }

    private function makeZapisnik(User $user): MeetingZapisnik
    {
        return MeetingZapisnik::query()->create([
            'user_id' => $user->id,
            'title' => 'Interni sastanak',
            'meeting_type' => 'interni',
            'status' => 'draft',
            'export_format' => 'docx',
            'transcript' => 'Tok sastanka.',
            'conclusions' => 'Zaključak.',
            'agenda' => 'Agenda.',
        ]);
    }
}
