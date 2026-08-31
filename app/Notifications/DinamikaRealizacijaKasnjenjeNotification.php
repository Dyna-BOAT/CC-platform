<?php

namespace App\Notifications;

use App\Models\Project;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class DinamikaRealizacijaKasnjenjeNotification extends Notification
{
    use Queueable;

    /**
     * @param  list<array{opis?:string,sifra?:string,izmena:string,dinamika_id?:int,fingerprints?:list<string>}>  $izmene
     * @param  list<string>  $fingerprints
     */
    public function __construct(
        protected Project $project,
        protected array $izmene,
        protected array $fingerprints,
        protected ?int $verzija = null
    ) {
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        $n = count($this->izmene);
        $title = 'Završetak radova odstupa od ugovorenog roka 10 ili više dana';

        $first = $this->izmene[0]['izmena'] ?? '';
        $message = 'Projekat: '.$this->project->name;
        if ($first !== '') {
            $message .= ' · '.Str::limit($first, 160);
        }

        $url = route('dinamika.manage', array_filter([
            'project' => $this->project->id,
            'verzija' => $this->verzija,
            'dinamika_id' => $this->izmene[0]['dinamika_id'] ?? null,
        ]));

        return [
            'type' => 'dinamika_realizacija_kasnjenje',
            'title' => $title,
            'message' => $message,
            'project_id' => $this->project->id,
            'project_name' => $this->project->name,
            'verzija' => $this->verzija,
            'url' => $url,
            'izmene' => $this->izmene,
            'izmene_count' => $n,
            'fingerprints' => $this->fingerprints,
        ];
    }
}
