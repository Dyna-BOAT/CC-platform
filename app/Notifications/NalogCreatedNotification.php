<?php

namespace App\Notifications;

use App\Models\Nalog;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class NalogCreatedNotification extends Notification
{
    use Queueable;

    protected $nalog;
    protected $projectName;
    protected $creatorName;

    public function __construct(Nalog $nalog, string $projectName, string $creatorName)
    {
        $this->nalog = $nalog;
        $this->projectName = $projectName;
        $this->creatorName = $creatorName;
    }

    public function via($notifiable)
    {
        return ['database'];
    }

    public function toArray($notifiable)
    {
        return [
            'title' => 'Novi nalog: ' . $this->nalog->nalog,
            'message' => 'Gradilište: ' . $this->projectName . ' | Kategorija: ' . ($this->nalog->category ?? '-') . ' | Kreirao: ' . $this->creatorName,
            'url' => route('nabavke.nalozi'),
        ];
    }
}
