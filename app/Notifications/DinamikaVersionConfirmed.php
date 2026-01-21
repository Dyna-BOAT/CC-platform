<?php

namespace App\Notifications;

use App\Models\DinamikaIzvodjenja;
use App\Models\Project;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DinamikaVersionConfirmed extends Notification
{
    use Queueable;

    protected $project;
    protected $verzija;
    protected $dinamikaCount;
    protected $potvrdioUser;

    public function __construct(Project $project, int $verzija, int $dinamikaCount, $potvrdioUser)
    {
        $this->project = $project;
        $this->verzija = $verzija;
        $this->dinamikaCount = $dinamikaCount;
        $this->potvrdioUser = $potvrdioUser;
    }

    public function via($notifiable)
    {
        return ['database', 'mail'];
    }

    public function toArray($notifiable)
    {
        return [
            'type' => 'dinamika_version_confirmed',
            'project_id' => $this->project->id,
            'project_name' => $this->project->name,
            'verzija' => $this->verzija,
            'dinamika_count' => $this->dinamikaCount,
            'potvrdio_user_name' => $this->potvrdioUser->name ?? 'Nepoznato',
            'potvrdio_user_id' => $this->potvrdioUser->id ?? null,
            'confirmed_at' => now()->toDateTimeString(),
            'url' => route('dinamika.manage', ['project' => $this->project->id, 'verzija' => $this->verzija]),
        ];
    }

    public function toMail($notifiable)
    {
        return (new MailMessage)
            ->subject("Potvrđena verzija {$this->verzija} dinamike izvođenja - {$this->project->name}")
            ->greeting("Zdravo {$notifiable->name}!")
            ->line("Potvrđena je nova verzija dinamike izvođenja za projekat **{$this->project->name}**.")
            ->line("**Verzija:** {$this->verzija}")
            ->line("**Broj stavki:** {$this->dinamikaCount}")
            ->line("**Potvrdio:** {$this->potvrdioUser->name}")
            ->line("**Datum potvrde:** " . now()->format('d.m.Y H:i'))
            ->action('Pogledaj dinamiku', route('dinamika.manage', ['project' => $this->project->id, 'verzija' => $this->verzija]))
            ->line('Molimo vas da pregledate izmene i ažurirate plan ugovaranja ako je potrebno.');
    }
}
