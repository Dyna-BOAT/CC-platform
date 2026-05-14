<?php

namespace App\Notifications;

use App\Models\DinamikaIzvodjenja;
use App\Models\Project;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class DinamikaDopunskaPonudaNotification extends Notification
{
    use Queueable;

    protected Project $project;
    protected DinamikaIzvodjenja $stavka;
    protected ?string $kreirao;

    public function __construct(Project $project, DinamikaIzvodjenja $stavka, ?string $kreirao = null)
    {
        $this->project = $project;
        $this->stavka = $stavka;
        $this->kreirao = $kreirao;
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toArray($notifiable)
    {
        $opis = trim((string) ($this->stavka->opis_radova ?? ''));
        if ($opis === '' && $this->stavka->grupaRadova) {
            $opis = trim(($this->stavka->grupaRadova->sifra ?? '') . ' ' . ($this->stavka->grupaRadova->naziv ?? ''));
        }

        $message = 'Projekat: ' . $this->project->name;
        if ($opis !== '') {
            $message .= ' · Stavka: ' . \Illuminate\Support\Str::limit($opis, 140);
        }
        if ($this->kreirao) {
            $message .= ' · Označio: ' . $this->kreirao;
        }

        return [
            'type' => 'dinamika_dopunska_ponuda',
            'title' => 'Nova dopunska ponuda na dinamici – potrebno je poslati ponudu Investitoru',
            'message' => $message,
            'project_id' => $this->project->id,
            'project_name' => $this->project->name,
            'dinamika_id' => $this->stavka->id,
            'verzija' => $this->stavka->verzija_br,
            'url' => route('projects.communication.mail', $this->project) . '?dopunska_ponuda=1&dinamika_ids%5B%5D=' . $this->stavka->id,
        ];
    }
}
