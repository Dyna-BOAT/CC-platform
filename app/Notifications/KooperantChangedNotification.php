<?php

namespace App\Notifications;

use App\Models\Project;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class KooperantChangedNotification extends Notification
{
    use Queueable;

    public $project;
    public $plan;
    public $newKooperant;

    public function __construct($project, $plan, $newKooperant)
    {
        $this->project = $project->name;
        $this->plan = $plan;
        // $this->oldKooperant = $oldKooperant;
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
            'project' => $this->project?->name ?? 'Nepoznat projekat',
            'message' => sprintf(
                'Projekat: %s Odobrena je ponuda za Kooperanta za stavku (ID %s) promenjen: "%s" → "%s"',
                $this->project->name ?? 'Nepoznat projekat',
                $this->plan->id,
                $this->newKooperant ?? '-'
            ),
            'plan_id' => $this->plan->id,
            'new' => $this->newKooperant,
            'href' => "/projects/{$this->plan->project_id}/plan-ugovaranja"
        ];
    }
}
