<?php

namespace App\Services\Ponude;

use App\Models\ListaPonuda;
use App\Models\PartnerEmailUpitStat;
use App\Models\PoslovniPartner;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class PartnerEmailUpitStatsService
{
    public static function normalizeEmail(?string $email): ?string
    {
        $email = trim(mb_strtolower((string) $email));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    /**
     * Jedno slanje partneru = jedan upit (bez obzira na broj CC adresa).
     *
     * @param  list<string>  $cc
     */
    public function recordSuccessfulSend(int $partnerId, string $to, array $cc, mixed $sentAt = null): void
    {
        if ($partnerId <= 0) {
            return;
        }

        $sentAt = $sentAt instanceof Carbon ? $sentAt : Carbon::parse($sentAt ?? now());
        $toEmail = self::normalizeEmail($to);
        if ($toEmail === null) {
            return;
        }

        $partner = PoslovniPartner::query()->find($partnerId);
        if ($partner) {
            $partner->forceFill([
                'email_upiti_sent_count' => (int) ($partner->email_upiti_sent_count ?? 0) + 1,
                'email_upiti_last_sent_at' => $sentAt,
            ])->save();
        }

        $this->touchEmailStat($partnerId, $toEmail, $sentAt, incrementCount: true);

        $ccEmails = array_values(array_unique(array_filter(array_map(
            self::normalizeEmail(...),
            $cc
        ))));

        foreach ($ccEmails as $ccEmail) {
            if ($ccEmail === $toEmail) {
                continue;
            }

            $this->touchEmailStat($partnerId, $ccEmail, $sentAt, incrementCount: false);
        }
    }

    private function touchEmailStat(int $partnerId, string $email, Carbon $sentAt, bool $incrementCount): void
    {
        $stat = PartnerEmailUpitStat::query()->firstOrNew([
            'poslovni_partner_id' => $partnerId,
            'email' => $email,
        ]);

        if ($incrementCount) {
            $stat->sent_count = (int) ($stat->sent_count ?? 0) + 1;
        }

        if (! $stat->last_sent_at || $sentAt->gt($stat->last_sent_at)) {
            $stat->last_sent_at = $sentAt;
        }

        $stat->save();
    }

    /**
     * @return list<array{
     *     email:string,
     *     source:string,
     *     source_label:string,
     *     sent_count:int,
     *     last_sent_at:?Carbon,
     *     role_label:string
     * }>
     */
    public function statsForPartnerDisplay(PoslovniPartner $partner): array
    {
        $statsByEmail = PartnerEmailUpitStat::query()
            ->where('poslovni_partner_id', $partner->id)
            ->get()
            ->keyBy(fn (PartnerEmailUpitStat $stat) => mb_strtolower($stat->email));

        $rows = [];
        $seen = [];

        $add = function (?string $email, string $source, string $sourceLabel) use (&$rows, &$seen, $statsByEmail): void {
            $normalized = self::normalizeEmail($email);
            if ($normalized === null || isset($seen[$normalized])) {
                return;
            }

            $seen[$normalized] = true;
            $stat = $statsByEmail->get($normalized);
            $sentCount = (int) ($stat?->sent_count ?? 0);

            $rows[] = [
                'email' => $email,
                'source' => $source,
                'source_label' => $sourceLabel,
                'sent_count' => $sentCount,
                'last_sent_at' => $stat?->last_sent_at,
                'role_label' => $sentCount > 0 ? 'Glavni (TO)' : 'CC / bez slanja',
            ];
        };

        if (filled($partner->email)) {
            $add((string) $partner->email, 'glavni', 'Glavni email');
        }

        foreach ($partner->kontakti ?? [] as $kontakt) {
            if (! filled($kontakt->email)) {
                continue;
            }

            $add((string) $kontakt->email, 'kontakt', $kontakt->punoIme() ?: 'Kontakt');
        }

        foreach ($statsByEmail as $normalized => $stat) {
            if (isset($seen[$normalized])) {
                continue;
            }

            $sentCount = (int) $stat->sent_count;

            $rows[] = [
                'email' => $stat->email,
                'source' => 'arhiva',
                'source_label' => 'Ranije korišćena adresa',
                'sent_count' => $sentCount,
                'last_sent_at' => $stat->last_sent_at,
                'role_label' => $sentCount > 0 ? 'Glavni (TO)' : 'CC / bez slanja',
            ];
        }

        usort($rows, function (array $a, array $b): int {
            $countCmp = $b['sent_count'] <=> $a['sent_count'];
            if ($countCmp !== 0) {
                return $countCmp;
            }

            return strcasecmp($a['email'], $b['email']);
        });

        return $rows;
    }

    public function backfillFromListaPonudas(bool $fresh = false): int
    {
        if ($fresh) {
            PartnerEmailUpitStat::query()->delete();
            PoslovniPartner::query()->update([
                'email_upiti_sent_count' => 0,
                'email_upiti_last_sent_at' => null,
            ]);
        }

        $recorded = 0;

        ListaPonuda::query()
            ->whereIn('email_status', [
                ListaPonuda::EMAIL_STATUS_POSLATO,
                ListaPonuda::EMAIL_STATUS_DELIMICNO,
            ])
            ->whereNotNull('email_recipients')
            ->orderBy('id')
            ->chunkById(100, function (Collection $rows) use (&$recorded): void {
                foreach ($rows as $lista) {
                    $recipients = is_array($lista->email_recipients) ? $lista->email_recipients : [];
                    if ($recipients === []) {
                        continue;
                    }

                    $sentAt = $lista->email_sent_at ?? $lista->updated_at ?? now();

                    foreach ($recipients as $row) {
                        $partnerId = (int) ($row['id'] ?? 0);
                        if ($partnerId <= 0) {
                            continue;
                        }

                        $sendStatus = (string) ($row['send_status'] ?? '');
                        if ($sendStatus === 'failed') {
                            continue;
                        }

                        if ($sendStatus === 'sent') {
                            $to = (string) ($row['actual_to'] ?? '');
                            $cc = is_array($row['actual_cc'] ?? null) ? $row['actual_cc'] : [];
                        } elseif ((string) $lista->email_status === ListaPonuda::EMAIL_STATUS_POSLATO) {
                            $selected = is_array($row['selected_emails'] ?? null)
                                ? $row['selected_emails']
                                : (is_array($row['emails'] ?? null) ? $row['emails'] : []);
                            $to = (string) ($row['primary'] ?? ($selected[0] ?? ''));
                            $cc = array_values(array_filter($selected, fn ($email) => $email !== $to));
                        } else {
                            continue;
                        }

                        if ($to === '') {
                            continue;
                        }

                        $this->recordSuccessfulSend($partnerId, $to, $cc, $sentAt);
                        $recorded++;
                    }
                }
            });

        return $recorded;
    }
}
