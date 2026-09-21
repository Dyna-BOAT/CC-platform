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
     * @param  'contract_slip'|'cascade'  $kind
     */
    public function __construct(
        protected Project $project,
        protected array $izmene,
        protected array $fingerprints,
        protected ?int $verzija = null,
        protected string $kind = 'contract_slip'
    ) {
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        $n = count($this->izmene);
        $isCascade = $this->kind === 'cascade';
        $title = $isCascade
            ? 'Pomerene stavke dinamike izvođenja'
            : 'Završetak radova odstupa od ugovorenog roka 10 ili više dana';

        $first = $this->izmene[0]['izmena'] ?? '';
        $message = 'Projekat: '.$this->project->name;
        if ($isCascade) {
            $related = max(0, $n - 1);
            $message .= ' · Krajnji rok projekta nije pomeren';
            if ($related > 0) {
                $message .= ' · još '.$related.' povezanih stavki';
            }
        }
        if ($first !== '') {
            $message .= ' · '.Str::limit($first, 160);
        }

        $url = route('dinamika.manage', array_filter([
            'project' => $this->project->id,
            'verzija' => $this->verzija,
            'dinamika_id' => $this->izmene[0]['dinamika_id'] ?? null,
        ]));
        if ($isCascade) {
            $url = $this->izmene[0]['gantt_url']
                ?? route('plan-ugovaranja.gantt-view', $this->project->id);
        }

        return [
            'type' => $isCascade ? 'dinamika_pomerene_stavke' : 'dinamika_realizacija_kasnjenje',
            'title' => $title,
            'message' => $message,
            'project_id' => $this->project->id,
            'project_name' => $this->project->name,
            'verzija' => $this->verzija,
            'url' => $url,
            'izmene' => $this->izmene,
            'izmene_count' => $n,
            'fingerprints' => $this->fingerprints,
            'level' => $isCascade ? 'info' : 'danger',
        ];
    }
}
