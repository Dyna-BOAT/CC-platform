<?php

namespace App\Services\Predmer;

use App\Models\DinamikaIzvodjenja;
use App\Models\ListaPonuda;
use App\Models\PlanNabavka;
use App\Models\PlanUgovaranja;
use App\Models\PredmerPrepareDraft;
use App\Models\Project;
use App\Support\PredmerPositionKey;
use App\Support\PredmerSifra;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gantt: (1) predmer u dinamici koji nije ugovoren za izvođenje;
 * (2) isti redovi po tipu ugovorene ponude (rad / materijal / rad+materijal) i veza na plan nabavke.
 */
class GanttIzvodjenjeNabavkaCoverageService
{
    public const TIP_RAD = 'rad';

    public const TIP_MATERIJAL = 'materijal';

    public const TIP_RIM = 'radimaterijal';

    /**
     * @return array<string, mixed>
     */
    public function forProject(Project $project): array
    {
        $empty = $this->emptyResult();
        $predmerLoaded = $this->predmerDraftLoaded((int) $project->id);
        $nabavkaIndex = $this->buildNabavkaIndex((int) $project->id);

        if (! Schema::hasTable('dinamika_izvodjenjas')) {
            return $this->withPublicGap($empty, $predmerLoaded, (int) $nabavkaIndex['verzija']);
        }

        $verzija = (int) (DinamikaIzvodjenja::query()->where('project_id', $project->id)->max('verzija_br') ?? 0);
        if ($verzija <= 0) {
            return $this->withPublicGap($empty, $predmerLoaded, (int) $nabavkaIndex['verzija']);
        }

        $dinamika = DinamikaIzvodjenja::query()
            ->where('project_id', $project->id)
            ->where('verzija_br', $verzija)
            ->with(['grupaRadova:id,sifra,naziv'])
            ->orderBy('grupa_radova_id')
            ->orderBy('id')
            ->get();

        $context = $this->buildUgovaranjeContext((int) $project->id, $dinamika);
        $nabavkaUrlBase = '/plan-nabavka/project/'.$project->id;
        try {
            $nabavkaUrlBase = route('plan-nabavka.project.show', array_filter([
                'project' => $project,
                'verzija' => $nabavkaIndex['verzija'] ?: null,
            ]));
        } catch (\Throwable) {
            // fallback ako ruta nije dostupna (console / test)
        }

        $nijeIzvodjenje = [];
        $akvizacioni = [];
        $byGrupa = [];
        $byTip = [
            self::TIP_RIM => [],
            self::TIP_RAD => [],
            self::TIP_MATERIJAL => [],
            'nema' => [],
        ];
        $tipCounts = [
            self::TIP_RIM => 0,
            self::TIP_RAD => 0,
            self::TIP_MATERIJAL => 0,
            'nema' => 0,
        ];
        $counts = [
            'dinamika' => 0,
            'izvodjenje_da' => 0,
            'izvodjenje_ne' => 0,
            'izvodjenje_qty_da' => 0.0,
            'izvodjenje_qty_ne' => 0.0,
            'akvizacioni' => 0,
            'akvizacioni_qty' => 0.0,
            'bez_predmera' => 0,
            'bez_nabavke' => 0,
        ];
        $bezPredmera = [];
        $bezNabavke = [];

        foreach ($dinamika as $din) {
            if (! $this->isStavka($din)) {
                continue;
            }
            $counts['dinamika']++;
            $qty = round((float) ($din->kolicina ?? 0), 3);
            $tips = $this->contractedTips($din, $context);
            $tipPonude = $this->primaryTip($tips, $din, $context);
            $izvodjenje = $this->izvodjenjeUgovoreno($tips);
            $akvizacioniFlag = $this->isAkvizacioniTrosak($din);
            $nabavka = $this->matchNabavka($din, $nabavkaIndex);
            $row = $this->rowPayload($din, $qty, $tipPonude, $izvodjenje, $tips, $nabavka, $nabavkaUrlBase, $context, $akvizacioniFlag);

            if (empty($row['predmer_veza'])) {
                $counts['bez_predmera']++;
                if (count($bezPredmera) < 80) {
                    $bezPredmera[] = $row;
                }
            }
            if (empty($row['na_planu_nabavke'])) {
                $counts['bez_nabavke']++;
                if (count($bezNabavke) < 80) {
                    $bezNabavke[] = $row;
                }
            }

            if ($akvizacioniFlag) {
                $counts['akvizacioni']++;
                $counts['akvizacioni_qty'] += $qty;
                if (count($akvizacioni) < 120) {
                    $akvizacioni[] = $row;
                }
            } elseif ($izvodjenje) {
                $counts['izvodjenje_da']++;
                $counts['izvodjenje_qty_da'] += $qty;
            } else {
                $counts['izvodjenje_ne']++;
                $counts['izvodjenje_qty_ne'] += $qty;
                if (count($nijeIzvodjenje) < 120) {
                    $nijeIzvodjenje[] = $row;
                }
                $g = $row['grupa'];
                if (! isset($byGrupa[$g])) {
                    $byGrupa[$g] = ['qty' => 0.0, 'count' => 0];
                }
                $byGrupa[$g]['qty'] += $qty;
                $byGrupa[$g]['count']++;
            }

            $bucket = $tipPonude ?? 'nema';
            $tipCounts[$bucket] = ($tipCounts[$bucket] ?? 0) + 1;
            if (count($byTip[$bucket] ?? []) < 80) {
                $byTip[$bucket][] = $row;
            }
        }

        uasort($byGrupa, static fn ($a, $b) => $b['qty'] <=> $a['qty']);

        $totalQty = $counts['izvodjenje_qty_da'] + $counts['izvodjenje_qty_ne'];

        return [
            'has_data' => $counts['dinamika'] > 0,
            'verzija_br' => $verzija,
            'nabavka_verzija' => $nabavkaIndex['verzija'],
            'nabavka_url' => $nabavkaUrlBase,
            'counts' => $counts,
            'izvodjenje_pct_ne' => $counts['dinamika'] > 0
                ? round(($counts['izvodjenje_ne'] / $counts['dinamika']) * 100, 1)
                : 0.0,
            'izvodjenje_pct_ne_qty' => $totalQty > 0
                ? round(($counts['izvodjenje_qty_ne'] / $totalQty) * 100, 1)
                : 0.0,
            'izvodjenje_chart' => [
                'labels' => array_keys($byGrupa),
                'qty' => array_map(static fn ($b) => round((float) $b['qty'], 3), array_values($byGrupa)),
                'count' => array_map(static fn ($b) => (int) $b['count'], array_values($byGrupa)),
            ],
            'nije_izvodjenje' => $nijeIzvodjenje,
            'akvizacioni' => $akvizacioni,
            'po_tipu' => [
                self::TIP_RIM => $byTip[self::TIP_RIM],
                self::TIP_RAD => $byTip[self::TIP_RAD],
                self::TIP_MATERIJAL => $byTip[self::TIP_MATERIJAL],
                'nema' => $byTip['nema'],
            ],
            'counts_po_tipu' => $tipCounts,
            'nema_tipa' => $byTip['nema'],
            'bez_predmera' => $bezPredmera,
            'bez_nabavke' => $bezNabavke,
            'predmer_ucitan' => $predmerLoaded,
            'public_visible' => $this->isPublicGap(
                $predmerLoaded,
                (int) $counts['bez_predmera'],
                (int) $nabavkaIndex['verzija'],
                (int) $counts['bez_nabavke']
            ),
        ];
    }

    public function isPublicGap(bool $predmerLoaded, int $bezPredmera, int $nabavkaVerzija, int $bezNabavke): bool
    {
        return ! $predmerLoaded || $bezPredmera > 0 || $nabavkaVerzija <= 0 || $bezNabavke > 0;
    }

    /**
     * @param  Collection<int, DinamikaIzvodjenja>  $dinamikaRows
     * @return array{
     *     links_by_dinamika: array<int, array<string, array{plan_id: int, contracted: bool, partner: ?string}>>,
     *     plans_by_id: array<int, PlanUgovaranja>
     * }
     */
    public function buildUgovaranjeContext(int $projectId, Collection $dinamikaRows): array
    {
        $linksByDinamika = [];
        $dinamikaIds = $dinamikaRows->pluck('id')->filter()->map(fn ($v) => (int) $v)->all();

        if ($dinamikaIds !== [] && Schema::hasTable('dinamika_plan_links')) {
            $rows = DB::table('dinamika_plan_links')
                ->where('project_id', $projectId)
                ->whereIn('dinamika_id', $dinamikaIds)
                ->get(['dinamika_id', 'plan_id', 'tip_angazovanja']);

            foreach ($rows as $row) {
                $dinId = (int) ($row->dinamika_id ?? 0);
                $planId = (int) ($row->plan_id ?? 0);
                if ($dinId <= 0 || $planId <= 0) {
                    continue;
                }
                $tip = $this->normalizeTip((string) ($row->tip_angazovanja ?? '')) ?? self::TIP_RAD;
                $linksByDinamika[$dinId][$tip] = ['plan_id' => $planId, 'contracted' => false, 'partner' => null];
            }
        }

        foreach ($dinamikaRows as $din) {
            $dinId = (int) $din->id;
            if ($dinId <= 0 || empty($din->plan_ugovaranja_id)) {
                continue;
            }
            $tip = $this->normalizeTip((string) ($din->tip_angazovanja ?? '')) ?? self::TIP_RAD;
            $linksByDinamika[$dinId][$tip] ??= [
                'plan_id' => (int) $din->plan_ugovaranja_id,
                'contracted' => false,
                'partner' => null,
            ];
        }

        $planIds = [];
        foreach ($linksByDinamika as $tips) {
            foreach ($tips as $meta) {
                $planIds[(int) $meta['plan_id']] = (int) $meta['plan_id'];
            }
        }

        $plansById = [];
        if ($planIds !== []) {
            $plansById = PlanUgovaranja::query()
                ->where('project_id', $projectId)
                ->whereIn('id', array_values($planIds))
                ->with(['poslednjiUgovorPodizvodjac.partner', 'odobrenaListaPonuda'])
                ->get()
                ->keyBy('id')
                ->all();
        }

        foreach ($linksByDinamika as $dinId => $tips) {
            foreach ($tips as $tip => $meta) {
                $plan = $plansById[(int) $meta['plan_id']] ?? null;
                $linksByDinamika[$dinId][$tip]['contracted'] = $this->planIsUgovoreno($plan);
                $partner = $plan?->poslednjiUgovorPodizvodjac?->partner?->naziv
                    ?? $plan?->kooperant
                    ?? null;
                $linksByDinamika[$dinId][$tip]['partner'] = $partner ? (string) $partner : null;
            }
        }

        return [
            'links_by_dinamika' => $linksByDinamika,
            'plans_by_id' => $plansById,
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return list<string>
     */
    public function contractedTips(DinamikaIzvodjenja $din, array $context): array
    {
        $out = [];
        foreach (($context['links_by_dinamika'][(int) $din->id] ?? []) as $tip => $meta) {
            if (! empty($meta['contracted'])) {
                $out[] = (string) $tip;
            }
        }

        return $out;
    }

    /**
     * Izvođenje je ugovoreno ako postoji ugovor za rad ili rad+materijal (ne samo materijal).
     *
     * @param  list<string>  $tips
     */
    public function izvodjenjeUgovoreno(array $tips): bool
    {
        return in_array(self::TIP_RIM, $tips, true) || in_array(self::TIP_RAD, $tips, true);
    }

    public function isAkvizacioniTrosak(DinamikaIzvodjenja $din): bool
    {
        return (bool) ($din->akvizacioni_trosak ?? false);
    }

    /**
     * Pozicija ulazi u listu „bez ugovora za izvođenje” samo ako nije ugovorena i nije direktni trošak.
     */
    public function countsAsMissingIzvodjenjeContract(bool $izvodjenjeUgovoreno, bool $akvizacioniTrosak): bool
    {
        return ! $izvodjenjeUgovoreno && ! $akvizacioniTrosak;
    }

    public function normalizeTip(?string $tip): ?string
    {
        $t = strtolower(trim((string) $tip));
        if (in_array($t, [self::TIP_RAD, self::TIP_MATERIJAL, self::TIP_RIM], true)) {
            return $t;
        }

        return null;
    }

    public function listaTip(?ListaPonuda $lista): ?string
    {
        if (! $lista) {
            return null;
        }
        if ($lista->radimaterijal) {
            return self::TIP_RIM;
        }
        if ($lista->materijal && $lista->rad) {
            return self::TIP_RIM;
        }
        if ($lista->materijal) {
            return self::TIP_MATERIJAL;
        }
        if ($lista->rad) {
            return self::TIP_RAD;
        }

        return null;
    }

    public function nabavkaIsUgovoreno(PlanNabavka $row): bool
    {
        if ((int) ($row->poslovni_partner_id ?? 0) > 0) {
            return true;
        }
        if (! empty($row->poruceno) && (string) $row->poruceno !== '0') {
            return true;
        }
        $st = mb_strtolower(trim((string) ($row->status ?? '')));
        if ($st === '' || str_contains($st, 'nije još') || str_contains($st, 'nije jos') || str_contains($st, 'otkaz')) {
            return false;
        }
        if ($st === 'planirano') {
            return false;
        }

        return (bool) preg_match('/ugovor|poru[cč]en|naru[cč]en|isporu[cč]en/u', $st);
    }

    /**
     * Tekst veze dinamika → predmer (POZ / šifra / list), ili null ako nema veze.
     */
    public function predmerVezaLabel(DinamikaIzvodjenja $din): ?string
    {
        $poz = trim((string) ($din->pozicija_predmera ?? ''));
        $sheet = trim((string) ($din->predmer_source_sheet ?? ''));
        $draftId = (int) ($din->predmer_prepare_draft_id ?? 0);
        if ($poz === '' && $sheet === '' && $draftId <= 0) {
            return null;
        }

        $parts = [];
        if ($poz !== '') {
            $parts[] = 'POZ '.$poz;
        }
        $sifra = trim((string) ($din->sifra ?: $din->sifra_ugovaranja ?: ''));
        if ($sifra !== '' && $sifra !== $poz) {
            $parts[] = 'šifra '.$sifra;
        }
        if ($sheet !== '') {
            $parts[] = 'list '.$sheet;
        }

        if ($parts === []) {
            return 'Predmer (draft #'.$draftId.')';
        }

        return 'Predmer: '.implode(' · ', $parts);
    }

    /**
     * @param  array<string, mixed>  $context
     * @param  list<string>  $tips
     */
    private function primaryTip(array $tips, DinamikaIzvodjenja $din, array $context): ?string
    {
        if (in_array(self::TIP_RIM, $tips, true)) {
            return self::TIP_RIM;
        }
        if (in_array(self::TIP_RAD, $tips, true) && in_array(self::TIP_MATERIJAL, $tips, true)) {
            return self::TIP_RIM;
        }
        if (in_array(self::TIP_RAD, $tips, true)) {
            return self::TIP_RAD;
        }
        if (in_array(self::TIP_MATERIJAL, $tips, true)) {
            return self::TIP_MATERIJAL;
        }

        $links = $context['links_by_dinamika'][(int) $din->id] ?? [];
        foreach ($links as $tip => $meta) {
            $plan = $context['plans_by_id'][(int) ($meta['plan_id'] ?? 0)] ?? null;
            $fromLista = $this->listaTip($plan?->odobrenaListaPonuda);
            if ($fromLista) {
                return $fromLista;
            }
            $n = $this->normalizeTip((string) $tip);
            if ($n) {
                return $n;
            }
        }

        return $this->normalizeTip((string) ($din->tip_angazovanja ?? ''));
    }

    private function planIsUgovoreno(?PlanUgovaranja $plan): bool
    {
        if (! $plan) {
            return false;
        }
        $status = strtolower(trim((string) ($plan->status ?? '')));
        if ($status === 'ugovoreno' && (float) ($plan->vrednost_radova ?? 0) > 0) {
            return true;
        }
        $ugovor = $plan->poslednjiUgovorPodizvodjac;
        if ($ugovor && (! empty($ugovor->google_file_id) || (float) ($ugovor->vrednost ?? 0) > 0)) {
            return true;
        }

        return false;
    }

    /**
     * @return array{verzija: int, by_din: array<int, PlanNabavka>, by_key: array<string, PlanNabavka>}
     */
    private function buildNabavkaIndex(int $projectId): array
    {
        if (! Schema::hasTable('plan_nabavkas')) {
            return ['verzija' => 0, 'by_din' => [], 'by_key' => []];
        }
        $verzija = (int) (PlanNabavka::query()->where('project_id', $projectId)->max('verzija_br') ?? 0);
        if ($verzija <= 0) {
            return ['verzija' => 0, 'by_din' => [], 'by_key' => []];
        }

        $rows = PlanNabavka::query()
            ->where('project_id', $projectId)
            ->where('verzija_br', $verzija)
            ->with('partner:id,naziv')
            ->get();

        $byDin = [];
        $byKey = [];
        foreach ($rows as $row) {
            $dinId = (int) ($row->dinamika_izvodjenja_id ?? 0);
            if ($dinId > 0) {
                $byDin[$dinId] = $row;
            }
            foreach (array_filter([
                PredmerPositionKey::sifraKey($row->pozicija),
                PredmerSifra::isHierarchical($row->pozicija_predmera)
                    ? PredmerPositionKey::sifraKey($row->pozicija_predmera)
                    : PredmerPositionKey::rbKey($row->pozicija_predmera),
            ]) as $key) {
                $byKey[$key] ??= $row;
            }
        }

        return ['verzija' => $verzija, 'by_din' => $byDin, 'by_key' => $byKey];
    }

    /**
     * @param  array{verzija: int, by_din: array<int, PlanNabavka>, by_key: array<string, PlanNabavka>}  $index
     */
    private function matchNabavka(DinamikaIzvodjenja $din, array $index): ?PlanNabavka
    {
        $id = (int) $din->id;
        if ($id > 0 && isset($index['by_din'][$id])) {
            return $index['by_din'][$id];
        }
        foreach (array_filter([
            PredmerPositionKey::sifraKey($din->sifra),
            PredmerPositionKey::sifraKey($din->sifra_ugovaranja),
            PredmerSifra::isHierarchical($din->pozicija_predmera)
                ? PredmerPositionKey::sifraKey($din->pozicija_predmera)
                : PredmerPositionKey::rbKey($din->pozicija_predmera),
        ]) as $key) {
            if (isset($index['by_key'][$key])) {
                return $index['by_key'][$key];
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $tips
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function rowPayload(
        DinamikaIzvodjenja $din,
        float $qty,
        ?string $tipPonude,
        bool $izvodjenje,
        array $tips,
        ?PlanNabavka $nabavka,
        string $nabavkaUrlBase,
        array $context,
        bool $akvizacioniFlag = false
    ): array {
        $g = $din->grupaRadova;
        $grupa = $g
            ? (trim(($g->sifra ? $g->sifra.' ' : '').($g->naziv ?? '')) ?: 'Grupa #'.$g->id)
            : 'Bez grupe radova';

        $podizvodjac = null;
        foreach ($context['links_by_dinamika'][(int) $din->id] ?? [] as $meta) {
            if (! empty($meta['contracted']) && ! empty($meta['partner'])) {
                $podizvodjac = $meta['partner'];
                break;
            }
        }

        $nabavkaUgovoreno = $nabavka ? $this->nabavkaIsUgovoreno($nabavka) : false;
        $pretraga = trim((string) (
            $din->pozicija_predmera
            ?: $din->sifra
            ?: $nabavka?->pozicija_predmera
            ?: $nabavka?->pozicija
            ?: ''
        ));
        $nabavkaUrl = $nabavkaUrlBase;
        if ($pretraga !== '') {
            $nabavkaUrl .= (str_contains($nabavkaUrl, '?') ? '&' : '?').http_build_query(['pretraga' => $pretraga]);
        }
        if ($nabavka) {
            $nabavkaUrl .= '#nabavka-'.$nabavka->id;
        }

        return [
            'dinamika_id' => (int) $din->id,
            'sifra' => trim((string) ($din->sifra ?: $din->sifra_ugovaranja ?: '')),
            'poz' => trim((string) ($din->pozicija_predmera ?? '')),
            'opis' => trim((string) ($din->opis_radova ?? '')),
            'predmer_veza' => $this->predmerVezaLabel($din),
            'jm' => trim((string) ($din->jedinica_mere ?? '')),
            'kolicina' => $qty,
            'grupa' => $grupa,
            'sheet' => trim((string) ($din->predmer_source_sheet ?? '')) ?: 'Bez lista',
            'tip' => $tipPonude,
            'izvodjenje' => $izvodjenje,
            'podizvodjac' => $podizvodjac,
            'nabavka_id' => $nabavka?->id,
            'nabavka_url' => $nabavkaUrl,
            'nabavka_status' => $nabavka?->status,
            'nabavka_partner' => $nabavka?->partner?->naziv,
            'nabavka_ugovoreno' => $nabavkaUgovoreno,
            'na_planu_nabavke' => (bool) $nabavka,
            'akvizacioni_trosak' => $akvizacioniFlag,
        ];
    }

    private function isStavka(DinamikaIzvodjenja $din): bool
    {
        $opis = trim((string) ($din->opis_radova ?? ''));
        if ($opis !== '' && preg_match('/\b(UKUPNO|REKAPITULACIJA|SUMA)\b/ui', $opis)) {
            return false;
        }
        if ((float) ($din->kolicina ?? 0) > 0) {
            return true;
        }

        return trim((string) ($din->sifra ?? '')) !== ''
            || trim((string) ($din->pozicija_predmera ?? '')) !== '';
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyResult(): array
    {
        return [
            'has_data' => false,
            'verzija_br' => 0,
            'nabavka_verzija' => 0,
            'nabavka_url' => null,
            'counts' => [
                'dinamika' => 0,
                'izvodjenje_da' => 0,
                'izvodjenje_ne' => 0,
                'izvodjenje_qty_da' => 0.0,
                'izvodjenje_qty_ne' => 0.0,
                'akvizacioni' => 0,
                'akvizacioni_qty' => 0.0,
                'bez_predmera' => 0,
                'bez_nabavke' => 0,
            ],
            'izvodjenje_pct_ne' => 0.0,
            'izvodjenje_pct_ne_qty' => 0.0,
            'izvodjenje_chart' => ['labels' => [], 'qty' => [], 'count' => []],
            'nije_izvodjenje' => [],
            'akvizacioni' => [],
            'po_tipu' => [
                self::TIP_RIM => [],
                self::TIP_RAD => [],
                self::TIP_MATERIJAL => [],
                'nema' => [],
            ],
            'counts_po_tipu' => [
                self::TIP_RIM => 0,
                self::TIP_RAD => 0,
                self::TIP_MATERIJAL => 0,
                'nema' => 0,
            ],
            'nema_tipa' => [],
            'bez_predmera' => [],
            'bez_nabavke' => [],
            'predmer_ucitan' => false,
            'public_visible' => true,
        ];
    }

    private function predmerDraftLoaded(int $projectId): bool
    {
        if (! Schema::hasTable('predmer_prepare_drafts')) {
            return false;
        }
        $q = PredmerPrepareDraft::query()->where('project_id', $projectId);
        if (Schema::hasColumn('predmer_prepare_drafts', 'document_type')) {
            $q->whereIn('document_type', ['predmer', 'predracun']);
        }

        return $q->exists();
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function withPublicGap(array $result, bool $predmerLoaded, int $nabavkaVerzija, int $bezPredmera = 0, int $bezNabavke = 0): array
    {
        $result['predmer_ucitan'] = $predmerLoaded;
        $result['nabavka_verzija'] = $nabavkaVerzija;
        $result['counts']['bez_predmera'] = $bezPredmera;
        $result['counts']['bez_nabavke'] = $bezNabavke;
        $result['public_visible'] = $this->isPublicGap($predmerLoaded, $bezPredmera, $nabavkaVerzija, $bezNabavke);

        return $result;
    }
}
