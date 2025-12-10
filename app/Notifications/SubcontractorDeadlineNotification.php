<?php

namespace App\Notifications;

use App\Models\Project;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;

class SubcontractorDeadlineNotification extends Notification
{
    use Queueable;

    public $planItem;

    public function __construct($planItem)
    {
        $this->planItem = $planItem;
    }

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $project = Project::find($this->planItem->project_id);

        if (!$project) {
            Log::warning("Projekat nije pronađen za PlanUgovaranja ID {$this->planItem->id}");
        }

        return [
            'project' => $project?->name ?? 'Nepoznat projekat',
            'opis' => sprintf(
                'Za grupu radova: %s nije ugovoren podizvođač. Rok odobrenja podizvođača: %s',
                $this->planItem->grupa_radova ?? '-',
                $this->planItem->krajnji_datum_odobrenje_podizvodjaca
                    ? Carbon::parse($this->planItem->krajnji_datum_odobrenje_podizvodjaca)->format('d.m.Y.')
                    : '-'
            ),
            'href' => "/plan-ugovaranja-projekata/{$this->planItem->project_id}",
            'grupa_radova' => $this->planItem->grupa_radova,
            'pocetak_ir' => $this->planItem->pocetak_ir,
            'krajnji_datum_odobrenje_podizvodjaca' => $this->planItem->krajnji_datum_odobrenje_podizvodjaca
        ];
    }

    /**
     * Get the mail representation of the notification.
     */
    // public function toMail(object $notifiable): MailMessage
    // {
    //     return (new MailMessage)
    //         ->line("Rok za odobrenje podizvođača se približava: {$this->planItem->vrsta_radova}")
    //         ->action('Pogledaj plan ugovaranja', url("/projects/{$this->planItem->project_id}/plan-ugovaranja"))
    //         ->line('Molimo Vas da preduzmete odgovarajuće akcije.');
    // }


}
