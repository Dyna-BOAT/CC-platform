<?php

namespace App\Notifications;

use App\Models\MeetingZapisnik;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class WhisperTranscriptionDoneNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public MeetingZapisnik $zapisnik,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $title = $this->displayTitle();
        $date = $this->zapisnik->meeting_date?->format('d.m.Y');
        $project = $this->zapisnik->project?->name;

        $message = 'Whisper transkripcija je završena.';
        if ($date) {
            $message .= " Datum: {$date}.";
        }
        if ($project) {
            $message .= " Projekat: {$project}.";
        }

        return [
            'type' => 'whisper_transcription_done',
            'title' => 'Transkript spreman — '.$title,
            'message' => trim($message),
            'url' => route('meeting.zapisnik.show', $this->zapisnik),
            'action_label' => 'Otvori zapisnik',
            'zapisnik_id' => $this->zapisnik->id,
            'project_id' => $this->zapisnik->project_id,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $title = $this->displayTitle();
        $date = $this->zapisnik->meeting_date?->format('d.m.Y');
        $project = $this->zapisnik->project?->name;
        $excerpt = $this->transcriptExcerpt();

        $mail = (new MailMessage)
            ->subject('Transkript spreman — '.$title)
            ->greeting('Zdravo '.$notifiable->name.'!')
            ->line('Whisper je završio transkripciju audio snimka za zapisnik sastanka.')
            ->line('**'.$title.'**');

        if ($date) {
            $mail->line('Datum sastanka: '.$date);
        }
        if ($project) {
            $mail->line('Projekat: '.$project);
        }
        if ($excerpt !== '') {
            $mail->line('Početak transkripta:')
                ->line('„'.$excerpt.'“');
        }

        return $mail
            ->action('Otvori zapisnik', route('meeting.zapisnik.show', $this->zapisnik))
            ->line('Možete nastaviti sa AI obradom ili ručnim uređivanjem zapisnika.');
    }

    private function displayTitle(): string
    {
        return $this->zapisnik->title ?: ('Zapisnik #'.$this->zapisnik->id);
    }

    private function transcriptExcerpt(): string
    {
        $text = trim((string) ($this->zapisnik->transcript_raw ?: $this->zapisnik->transcript));
        if ($text === '') {
            return '';
        }

        return Str::limit(preg_replace('/\s+/u', ' ', $text) ?: $text, 280);
    }
}
