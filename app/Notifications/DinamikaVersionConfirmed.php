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
    protected $izmene;
    protected $izImporta;
    protected $importFileName;

    public function __construct(Project $project, int $verzija, int $dinamikaCount, $potvrdioUser, $izmene = [], $izImporta = false, $importFileName = null)
    {
        $this->project = $project;
        $this->verzija = $verzija;
        $this->dinamikaCount = $dinamikaCount;
        $this->potvrdioUser = $potvrdioUser;
        $this->izmene = $izmene;
        $this->izImporta = $izImporta;
        $this->importFileName = $importFileName;
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toArray($notifiable)
    {
        $izvorVerzije = 'Ručne izmene u dinamici';
        $title = 'Potvrđena verzija ' . $this->verzija . ' dinamike izvođenja (' . $izvorVerzije . ')';
        
        $data = [
            'type' => 'dinamika_version_confirmed',
            'title' => $title,
            'message' => 'Projekat: ' . $this->project->name,
            'izvor_verzije' => $izvorVerzije,
            'iz_importa' => $this->izImporta,
            'import_file_name' => $this->importFileName,
            'project_id' => $this->project->id,
            'project_name' => $this->project->name,
            'verzija' => $this->verzija,
            'dinamika_count' => $this->dinamikaCount,
            'potvrdio_user_name' => $this->potvrdioUser->name ?? 'Nepoznato',
            'potvrdio_user_id' => $this->potvrdioUser->id ?? null,
            'confirmed_at' => now()->toDateTimeString(),
            'url' => route('dinamika.manage', ['project' => $this->project->id, 'verzija' => $this->verzija]),
        ];

        // Dodaj informacije o izmenama ako postoje
        if (!empty($this->izmene)) {
            $data['izmene'] = $this->izmene;
            $data['izmene_count'] = count($this->izmene);
        }

        return $data;
    }

    public function toMail($notifiable)
    {
        $mail = (new MailMessage)
            ->subject("Potvrđena verzija {$this->verzija} dinamike izvođenja - {$this->project->name}")
            ->greeting("Zdravo {$notifiable->name}!")
            ->line("Potvrđena je nova verzija dinamike izvođenja za projekat **{$this->project->name}**.")
            ->line("**Verzija:** {$this->verzija}")
            ->line("**Broj stavki:** {$this->dinamikaCount}")
            ->line("**Potvrdio:** {$this->potvrdioUser->name}")
            ->line("**Datum potvrde:** " . now()->format('d.m.Y H:i'));

        // Dodaj informacije o izmenama
        if (!empty($this->izmene)) {
            $mail->line("**Izmenjeno stavki:** " . count($this->izmene));
            foreach (array_slice($this->izmene, 0, 5) as $izmena) {
                $mail->line("• {$izmena['sifra']} - {$izmena['opis']} - {$izmena['izmena']}");
            }
            if (count($this->izmene) > 5) {
                $mail->line("... i još " . (count($this->izmene) - 5) . " stavki");
            }
        }

        $mail->action('Pogledaj dinamiku', route('dinamika.manage', ['project' => $this->project->id, 'verzija' => $this->verzija]))
            ->line('Molimo vas da pregledate izmene i ažurirate plan ugovaranja ako je potrebno.');

        return $mail;
    }
}
