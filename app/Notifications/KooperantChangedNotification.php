<?php

namespace App\Notifications;

use App\Models\Project;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class KooperantChangedNotification extends Notification
{
    use Queueable;

    protected $projectId;
    protected $projectName;
    protected $plan;
    protected $newKooperant;

    public function __construct($projectId, $projectName, $plan, $newKooperant)
    {
        $this->projectId = $projectId;
        $this->projectName = $projectName;
        $this->plan = $plan;
        // $this->oldKooperant = $oldKooperant;
        $this->newKooperant = $newKooperant;
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toArray($notifiable)
    {
        $title = 'Za projekat: ' . $this->projectName . ' je odobrena ponuda kooperanta: ' . $this->newKooperant;
        $data = [
            'title' => $title,
            'message' => '',
            'plan_id' => $this->plan->id,
            'url' => route('plan-ugovaranja-projekta', ['project' => $this->projectId]),
        ];

        return $data;
    }
}
