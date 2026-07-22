<?php

namespace App\Console\Commands;

use App\Models\ListaPonuda;
use App\Models\User;
use Illuminate\Console\Command;

class DiagnoseUserEmailCommand extends Command
{
    protected $signature = 'user:diagnose-email
                            {email : Korisnički email (npr. novicic@structuraconcept.com)}
                            {--recent=5 : Broj poslednjih upita za prikaz}';

    protected $description = 'Provera Gmail povezivanja i poslednjih grešaka pri slanju upita';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user) {
            $this->error("Korisnik nije pronađen: {$email}");

            return self::FAILURE;
        }

        $this->info("Korisnik #{$user->id}: {$user->name} <{$user->email}>");

        $hasRefresh = filled($user->google_refresh_token);
        $this->line('Gmail refresh token: '.($hasRefresh ? 'DA' : 'NE — mora Poveži Gmail u profilu'));
        if ($hasRefresh) {
            $this->line('Token expires at: '.($user->google_token_expires_at ?? 'n/a'));
            $this->line('Access token: '.(filled($user->google_access_token) ? 'postoji' : 'prazan'));
        }

        $this->newLine();
        $this->info('Poslednji upiti (email_status):');

        $recent = max(1, (int) $this->option('recent'));
        $listas = ListaPonuda::query()
            ->where('user_id', $user->id)
            ->whereNotNull('email_status')
            ->orderByDesc('id')
            ->limit($recent)
            ->get(['id', 'tender_id', 'email_status', 'email_error', 'emails_sent_count', 'email_sent_at', 'email_recipients', 'created_at']);

        if ($listas->isEmpty()) {
            $this->warn('Nema upisa sa email_status.');

            return self::SUCCESS;
        }

        foreach ($listas as $lista) {
            $this->line("--- Upit #{$lista->id} · {$lista->created_at?->format('d.m.Y H:i')}");
            $this->line("  status: {$lista->email_status} · poslato: ".(int) ($lista->emails_sent_count ?? 0));
            if (filled($lista->email_error)) {
                $this->line('  greška: '.$lista->email_error);
            }
            foreach (is_array($lista->email_recipients) ? $lista->email_recipients : [] as $row) {
                $name = $row['naziv'] ?? 'Partner';
                $to = $row['actual_to'] ?? $row['primary'] ?? '—';
                $st = $row['send_status'] ?? 'planirano';
                $err = $row['send_error'] ?? null;
                $line = "  · {$name} → {$to} [{$st}]";
                if ($err) {
                    $line .= " — {$err}";
                }
                $this->line($line);
            }
        }

        $this->newLine();
        $this->comment('Log: grep -E "Upit nije poslat|Upit: nijedan|Failed to send|partner preskočen" storage/logs/laravel.log | tail -30');

        return self::SUCCESS;
    }
}
