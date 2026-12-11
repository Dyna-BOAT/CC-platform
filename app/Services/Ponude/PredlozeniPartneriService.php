<?php

namespace App\Services\Ponude;

use App\Models\ListaPonuda;
use App\Models\PartnerKategorijeRadova;
use App\Models\PoslovniPartner;
use App\Models\UgovorPodizvodjac;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

class PredlozeniPartneriService
{
    public const RECENT_DAYS = 14;

    public const LIMIT_DEFAULT = 10;

    /**
     * @param  list<int|string>  $vrstaIds
     * @param  list<int|string>  $pozicijaIds
     * @return list<array{
     *     id:int,
     *     naziv:string,
     *     email:string,
     *     mesto:string,
     *     drzava:?string,
     *     pib:?string,
     *     primarna_delatnost:?string,
     *     tip:?string,
     *     emails:list<string>,
     *     score:float,
     *     reasons:list<string>,
     *     recently_contacted:bool,
     *     last_sent_at:?string
     * }>
     */
    public function suggest(
        ?int $grupaId,
        array $vrstaIds = [],
        array $pozicijaIds = [],
        int $limit = self::LIMIT_DEFAULT,
        ?string $drzava = null
    ): array {
        return $this->suggestionPayload($grupaId, $vrstaIds, $pozicijaIds, $limit, $drzava)['data'];
    }

    /**
     * @param  list<int|string>  $vrstaIds
     * @param  list<int|string>  $pozicijaIds
     * @return array{data: list<array<string, mixed>>, drzave: list<string>}
     */
    public function suggestionPayload(
        ?int $grupaId,
        array $vrstaIds = [],
        array $pozicijaIds = [],
        int $limit = self::LIMIT_DEFAULT,
        ?string $drzava = null
    ): array {
        $rows = $this->rankedRows($grupaId, $vrstaIds, $pozicijaIds);
        $drzave = $this->distinctDrzave($rows);

        $needle = $this->normalizeDrzava((string) $drzava);
        if ($needle !== '') {
            $rows = array_values(array_filter(
                $rows,
                fn (array $row): bool => $this->normalizeDrzava((string) ($row['drzava'] ?? '')) === $needle
            ));
        }

        return [
            'data' => array_slice($rows, 0, max(1, $limit)),
            'drzave' => $drzave,
        ];
    }

    /**
     * @param  list<int|string>  $vrstaIds
     * @param  list<int|string>  $pozicijaIds
     * @return list<array<string, mixed>>
     */
    private function rankedRows(?int $grupaId, array $vrstaIds, array $pozicijaIds): array
    {
        $grupaId = $grupaId && $grupaId > 0 ? $grupaId : null;
        $vrstaIds = $this->normalizeIds($vrstaIds);
        $pozicijaIds = $this->normalizeIds($pozicijaIds);

        if ($grupaId === null && $vrstaIds === [] && $pozicijaIds === []) {
            return [];
        }

        $matchByPartner = $this->categoryMatches($grupaId, $vrstaIds, $pozicijaIds);
        if ($matchByPartner === []) {
            return [];
        }

        $partnerIds = array_keys($matchByPartner);
        $partners = PoslovniPartner::query()
            ->visibleInLists()
            ->whereIn('id', $partnerIds)
            ->with(['kontakti' => function ($query) {
                if (Schema::hasColumn('kontakt_osobas', 'inactive')) {
                    $query->where(function ($active) {
                        $active->where('inactive', false)->orWhereNull('inactive');
                    });
                }
                $query->orderBy('ime')->orderBy('prezime');
            }])
            ->get()
            ->keyBy('id');

        $listaStats = $this->listaStatsByPartner($partnerIds);
        $ugovorCounts = $this->ugovorCountsByPartner($partnerIds);

        $rows = [];
        foreach ($matchByPartner as $partnerId => $matchLevel) {
            /** @var PoslovniPartner|null $partner */
            $partner = $partners->get($partnerId);
            if (! $partner) {
                continue;
            }

            if ((string) ($partner->partner_status ?? '') === 'nije_za_saradnju') {
                continue;
            }

            $emails = $this->activeEmails($partner);
            if ($emails === []) {
                continue;
            }

            $stats = $listaStats[$partnerId] ?? [
                'sent' => 0,
                'answered' => 0,
                'approved' => 0,
            ];
            $sentCount = max(
                (int) ($partner->email_upiti_sent_count ?? 0),
                (int) $stats['sent']
            );
            $answered = (int) $stats['answered'];
            $approved = (int) $stats['approved'];
            $contracts = (int) ($ugovorCounts[$partnerId] ?? 0);
            $hasKontaktEmail = $partner->kontakti->contains(fn ($k) => filled($k->email));

            $lastSentAt = $partner->email_upiti_last_sent_at;
            $recentlyContacted = $lastSentAt instanceof Carbon
                && $lastSentAt->gte(now()->subDays(self::RECENT_DAYS));

            $scoreParts = $this->scoreParts(
                $matchLevel,
                $sentCount,
                $answered,
                $approved,
                $contracts,
                $hasKontaktEmail,
                $recentlyContacted
            );

            $rows[] = [
                'id' => (int) $partner->id,
                'naziv' => (string) $partner->naziv,
                'email' => (string) ($partner->email ?? ($emails[0] ?? '')),
                'mesto' => (string) ($partner->mesto ?? ''),
                'drzava' => $partner->drzava,
                'pib' => $partner->pib,
                'primarna_delatnost' => $partner->primarna_delatnost,
                'tip' => $partner->tip,
                'emails' => $emails,
                'score' => round($scoreParts['total'], 1),
                'reasons' => $this->buildReasons(
                    $matchLevel,
                    $sentCount,
                    $answered,
                    $approved,
                    $contracts,
                    $recentlyContacted
                ),
                'recently_contacted' => $recentlyContacted,
                'last_sent_at' => $lastSentAt?->toIso8601String(),
            ];
        }

        usort($rows, function (array $a, array $b): int {
            $scoreCmp = $b['score'] <=> $a['score'];
            if ($scoreCmp !== 0) {
                return $scoreCmp;
            }

            return strcasecmp($a['naziv'], $b['naziv']);
        });

        return $rows;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<string>
     */
    private function distinctDrzave(array $rows): array
    {
        $byKey = [];
        foreach ($rows as $row) {
            $label = trim((string) ($row['drzava'] ?? ''));
            $key = $this->normalizeDrzava($label);
            if ($key === '' || isset($byKey[$key])) {
                continue;
            }
            $byKey[$key] = $label;
        }

        $labels = array_values($byKey);
        usort($labels, 'strcasecmp');

        return $labels;
    }

    private function normalizeDrzava(string $value): string
    {
        $value = mb_strtolower(trim($value));
        $value = preg_replace('/\s+/u', ' ', $value) ?? $value;
        $value = preg_replace('/^(republika|republic of|the)\s+/u', '', $value) ?? $value;

        return trim($value);
    }

    /**
     * @param  list<int|string>  $ids
     * @return list<int>
     */
    private function normalizeIds(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map(
            static fn ($id) => (int) $id,
            $ids
        ), static fn (int $id) => $id > 0)));
    }

    /**
     * @return array<int, string> partner_id => match level (pozicija|vrsta|grupa)
     */
    private function categoryMatches(?int $grupaId, array $vrstaIds, array $pozicijaIds): array
    {
        if (! Schema::hasTable('partner_kategorije_radova')) {
            return [];
        }

        $query = PartnerKategorijeRadova::query()->where(function ($q) use ($grupaId, $vrstaIds, $pozicijaIds) {
            if ($pozicijaIds !== []) {
                $q->orWhereIn('pozicija_radova_id', $pozicijaIds);
            }
            if ($vrstaIds !== []) {
                $q->orWhereIn('vrsta_radova_id', $vrstaIds);
            }
            if ($grupaId !== null) {
                $q->orWhere('grupa_radova_id', $grupaId);
            }
        });

        $matches = [];
        foreach ($query->get(['partner_id', 'grupa_radova_id', 'vrsta_radova_id', 'pozicija_radova_id']) as $row) {
            $partnerId = (int) $row->partner_id;
            if ($partnerId <= 0) {
                continue;
            }

            $level = 'grupa';
            if ($pozicijaIds !== [] && in_array((int) $row->pozicija_radova_id, $pozicijaIds, true)) {
                $level = 'pozicija';
            } elseif ($vrstaIds !== [] && in_array((int) $row->vrsta_radova_id, $vrstaIds, true)) {
                $level = 'vrsta';
            } elseif ($grupaId !== null && (int) $row->grupa_radova_id === $grupaId) {
                $level = 'grupa';
            } else {
                continue;
            }

            $rank = ['grupa' => 1, 'vrsta' => 2, 'pozicija' => 3];
            if (! isset($matches[$partnerId]) || $rank[$level] > $rank[$matches[$partnerId]]) {
                $matches[$partnerId] = $level;
            }
        }

        return $matches;
    }

    /**
     * @param  list<int>  $partnerIds
     * @return array<int, array{sent:int, answered:int, approved:int}>
     */
    private function listaStatsByPartner(array $partnerIds): array
    {
        if ($partnerIds === [] || ! Schema::hasTable('lista_ponudas')) {
            return [];
        }

        $rows = ListaPonuda::query()
            ->whereIn('poslovni_partner_id', $partnerIds)
            ->get(['poslovni_partner_id', 'email_status', 'finalna', 'odgovor_tekst', 'datum_ponude', 'id']);

        $docCounts = [];
        if (Schema::hasTable('ponuda_dokuments')) {
            $listaIds = $rows->pluck('id')->all();
            if ($listaIds !== []) {
                $docCounts = \App\Models\PonudaDokument::query()
                    ->whereIn('lista_ponuda_id', $listaIds)
                    ->selectRaw('lista_ponuda_id, COUNT(*) as c')
                    ->groupBy('lista_ponuda_id')
                    ->pluck('c', 'lista_ponuda_id')
                    ->all();
            }
        }

        $out = [];
        foreach ($rows as $lista) {
            $pid = (int) $lista->poslovni_partner_id;
            if (! isset($out[$pid])) {
                $out[$pid] = ['sent' => 0, 'answered' => 0, 'approved' => 0];
            }

            $emailStatus = (string) ($lista->email_status ?? '');
            if (in_array($emailStatus, [
                ListaPonuda::EMAIL_STATUS_POSLATO,
                ListaPonuda::EMAIL_STATUS_DELIMICNO,
            ], true)) {
                $out[$pid]['sent']++;
            }

            $hasAnswer = filled($lista->odgovor_tekst)
                || filled($lista->datum_ponude)
                || ((int) ($docCounts[$lista->id] ?? 0) > 0);
            if ($hasAnswer) {
                $out[$pid]['answered']++;
            }

            $finalna = mb_strtolower(trim((string) ($lista->finalna ?? '')));
            if (in_array($finalna, ['da', 'yes', '1'], true)) {
                $out[$pid]['approved']++;
            }
        }

        return $out;
    }

    /**
     * @param  list<int>  $partnerIds
     * @return array<int, int>
     */
    private function ugovorCountsByPartner(array $partnerIds): array
    {
        $table = (new UgovorPodizvodjac)->getTable();
        if ($partnerIds === [] || ! Schema::hasTable($table)) {
            return [];
        }

        return UgovorPodizvodjac::query()
            ->whereIn('poslovni_partner_id', $partnerIds)
            ->selectRaw('poslovni_partner_id, COUNT(*) as c')
            ->groupBy('poslovni_partner_id')
            ->pluck('c', 'poslovni_partner_id')
            ->map(fn ($c) => (int) $c)
            ->all();
    }

    /**
     * @return list<string>
     */
    private function activeEmails(PoslovniPartner $partner): array
    {
        $emails = [];
        if (filled($partner->email)) {
            $emails[] = (string) $partner->email;
        }
        foreach ($partner->kontakti as $kontakt) {
            if (filled($kontakt->email)) {
                $emails[] = (string) $kontakt->email;
            }
        }

        return array_values(array_unique(array_filter($emails)));
    }

    /**
     * @return array{total:float, category:float, response:float, approved:float, contracts:float, engagement:float, contact:float}
     */
    private function scoreParts(
        string $matchLevel,
        int $sentCount,
        int $answered,
        int $approved,
        int $contracts,
        bool $hasKontaktEmail,
        bool $recentlyContacted
    ): array {
        $category = match ($matchLevel) {
            'pozicija' => 100.0,
            'vrsta' => 70.0,
            default => 40.0,
        };

        $responseRate = $sentCount > 0
            ? min(100.0, ($answered / $sentCount) * 100.0)
            : ($answered > 0 ? 60.0 : 25.0);

        $approvedScore = min(100.0, $approved * 25.0);
        $contractsScore = min(100.0, $contracts * 25.0);
        $engagement = min(100.0, $sentCount * 10.0);
        $contact = $hasKontaktEmail ? 100.0 : 40.0;

        $total = ($category * 0.40)
            + ($responseRate * 0.20)
            + ($approvedScore * 0.15)
            + ($contractsScore * 0.15)
            + ($engagement * 0.05)
            + ($contact * 0.05);

        if ($recentlyContacted) {
            $total *= 0.90;
        }

        return [
            'total' => $total,
            'category' => $category,
            'response' => $responseRate,
            'approved' => $approvedScore,
            'contracts' => $contractsScore,
            'engagement' => $engagement,
            'contact' => $contact,
        ];
    }

    /**
     * @return list<string>
     */
    private function buildReasons(
        string $matchLevel,
        int $sentCount,
        int $answered,
        int $approved,
        int $contracts,
        bool $recentlyContacted
    ): array {
        $reasons = [];
        $reasons[] = match ($matchLevel) {
            'pozicija' => 'Poklapanje po poziciji radova',
            'vrsta' => 'Poklapanje po vrsti radova',
            default => 'Poklapanje po grupi radova',
        };

        if ($sentCount > 0) {
            $reasons[] = "Poslato upita: {$sentCount}"
                . ($answered > 0 ? ", odgovora/ponuda: {$answered}" : '');
        }
        if ($approved > 0) {
            $reasons[] = "Odobrenih ponuda: {$approved}";
        }
        if ($contracts > 0) {
            $reasons[] = "Ugovora kao kooperant: {$contracts}";
        }
        if ($recentlyContacted) {
            $reasons[] = 'Već kontaktiran u poslednjih 14 dana';
        }

        return array_values(array_slice($reasons, 0, 3));
    }
}
