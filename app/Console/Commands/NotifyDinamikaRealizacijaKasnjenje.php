<?php

namespace App\Console\Commands;

use App\Services\Dinamika\DinamikaRealizacijaKasnjenjeNotifier;
use Illuminate\Console\Command;

class NotifyDinamikaRealizacijaKasnjenje extends Command
{
    protected $signature = 'notify:dinamika-realizacija-kasnjenje';

    protected $description = 'Obaveštenje koordinatoru projekta, direktoru, izvršnom i tehničkom direktoru kad završetak radova kasni 10+ dana od ugovorenog roka';

    public function handle(DinamikaRealizacijaKasnjenjeNotifier $notifier): int
    {
        $sent = $notifier->notifyAllProjects();
        $this->info('Poslato obaveštenja (korisnici): '.$sent);

        return self::SUCCESS;
    }
}
