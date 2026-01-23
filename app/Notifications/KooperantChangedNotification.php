<?php

namespace App\Notifications;

use App\Models\Project;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class KooperantChangedNotification extends Notification
{
    use Queueable;

    public $plan;
    public $oldKooperant;
    public $newKooperant;

    public function __construct($plan, $oldKooperant, $newKooperant)
    {
        $this->plan = $plan;
        $this->oldKooperant = $oldKooperant;
        $this->newKooperant = $newKooperant;
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toDatabase($notifiable)
    {
        $project = Project::find($this->plan->project_id);

        return [
            'project' => $project?->name ?? 'Nepoznat projekat',
            'message' => sprintf(
                'Odobrena je ponuda za Kooperanta za stavku (ID %s) promenjen: "%s" → "%s"',
                $this->plan->id,
                $this->oldKooperant ?? '-',
                $this->newKooperant ?? '-'
            ),
            'plan_id' => $this->plan->id,
            'old' => $this->oldKooperant,
            'new' => $this->newKooperant,
            'href' => "/projects/{$this->plan->project_id}/plan-ugovaranja"
        ];
    }
}
