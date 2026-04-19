<?php

namespace App\Services;

use App\Models\DinamikaIzvodjenja;
use App\Models\ListaPonuda;
use App\Models\PlanUgovaranja;
use App\Models\PoslovniPartner;
use App\Models\Project;
use App\Models\TenderDocument;
use App\Models\TenderPonuda;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ProjectPonudeIzvestajService
{
    /**
     * @return array<string, mixed>
     */
    public function build(Project $project): array
    {
        $tenderId = $project->tender_id;
        $hasTender = (bool) $tenderId;

        $listaScope = $this->listaPonudaScope($project);
        $listaIds = (clone $listaScope)->pluck('id');

        $out = [
            'has_tender' => $hasTender,
            'tender_id' => $tenderId,
            'project_id' => $project->id,
            'metrics' => [],
        ];

        if (! $hasTender) {
            $out['warning'] = 'Projekat nema povezan tender (tender_id). Brojači vezani za tender su 0.';

            return $out;
        }

        // --- Poslato zahteva (proxy: dokumenti u folderu upita na tenderu) ---
        $upitiDok = 0;
        if (Schema::hasTable('tender_documents') && Schema::hasColumn('tender_documents', 'path')) {
            $upitiDok = TenderDocument::query()
                ->where('tender_id', $tenderId)
                ->where('path', 'like', '%Upiti za ponudu%')
                ->count();
        }
        $out['metrics'][] = [
            'key' => 'zahtevi_upiti_proxy',
            'label' => 'Poslato zahteva za ponudu',
            'value' => $upitiDok,
            'hint' => 'Broj zapisa u tender dokumentima čija putanja sadrži „Upiti za ponudu“ (arhiva/dokumenti upita). Ne meri direktan broj poslatih e-mailova.',
        ];

        // --- Ponuda uračunata u cenu izlazne (plan + dinamika, odobrena_lista_ponuda_id) ---
        $dinRows = 0;
        $planRows = 0;
        $distinctLista = collect();
        if (Schema::hasTable('dinamika_izvodjenjas') && Schema::hasColumn('dinamika_izvodjenjas', 'odobrena_lista_ponuda_id')) {
            $dinQ = DinamikaIzvodjenja::query()->where('project_id', $project->id)->whereNotNull('odobrena_lista_ponuda_id');
            $dinRows = (clone $dinQ)->count();
            $distinctLista = $distinctLista->merge($dinQ->pluck('odobrena_lista_ponuda_id'));
        }
        if (Schema::hasTable('plan_ugovaranjas') && Schema::hasColumn('plan_ugovaranjas', 'odobrena_lista_ponuda_id')) {
            $planQ = PlanUgovaranja::query()->where('project_id', $project->id)->whereNotNull('odobrena_lista_ponuda_id');
            $planRows = (clone $planQ)->count();
            $distinctLista = $distinctLista->merge($planQ->pluck('odobrena_lista_ponuda_id'));
        }
        $distinctOdobrena = $distinctLista->filter()->unique()->count();
        $out['metrics'][] = [
            'key' => 'ponuda_u_izlaznu',
            'label' => 'Ponuda uračunata u cenu za izlaznu ponudu',
            'value' => $dinRows + $planRows,
            'hint' => "Stavke u dinamici: {$dinRows}, u planu ugovaranja: {$planRows}. Jedinstvenih odobrenih lista ponuda (ID): {$distinctOdobrena}.",
        ];

        // --- Pristiglo ponuda ---
        $pristiglo = (clone $listaScope)->count();
        $out['metrics'][] = [
            'key' => 'pristiglo_ponuda',
            'label' => 'Pristiglo ponuda',
            'value' => $pristiglo,
            'hint' => 'Ukupan broj redova u listi ponuda za tender ovog projekta (lista_ponudas).',
        ];

        // --- Uporedne (analiza pivot) ---
        $uporednih = 0;
        if (Schema::hasTable('analiza_file_ponuda') && $listaIds->isNotEmpty()) {
            $uporednih = (int) DB::table('analiza_file_ponuda')
                ->whereIn('lista_ponuda_id', $listaIds)
                ->selectRaw('count(distinct lista_ponuda_id) as c')
                ->value('c');
        }
        $out['metrics'][] = [
            'key' => 'uporednih_ponuda',
            'label' => 'Uporednih ponuda',
            'value' => $uporednih,
            'hint' => 'Broj različitih lista ponuda koje učestvuju u analizi (pivot analiza_file_ponuda).',
        ];

        // --- Materijal po pozicijama ---
        $ponudaMaterijal = 0;
        $pozicijaRows = 0;
        if (Schema::hasTable('lista_ponudas') && Schema::hasColumn('lista_ponudas', 'materijal')) {
            $ponudaMaterijal = (clone $listaScope)->where('materijal', true)->count();
        }
        if (Schema::hasTable('lista_ponuda_pozicije_radova')
            && Schema::hasTable('lista_ponudas')
            && Schema::hasColumn('lista_ponudas', 'materijal')
            && $listaIds->isNotEmpty()) {
            $matIds = (clone $listaScope)->where('materijal', true)->pluck('id');
            if ($matIds->isNotEmpty()) {
                $pozicijaRows = DB::table('lista_ponuda_pozicije_radova')->whereIn('lista_ponuda_id', $matIds)->count();
            }
        }
        $out['metrics'][] = [
            'key' => 'materijal_pozicije',
            'label' => 'Ugovoreno materija po pozicijama',
            'value' => $ponudaMaterijal,
            'hint' => "Ponuda sa oznakom materijal: {$ponudaMaterijal}. Broj veza ponuda–pozicija (samo za te ponude): {$pozicijaRows}.",
        ];

        // --- Izašlo ponuda (tenderska) ---
        $tenderPonuda = 0;
        if (Schema::hasTable('tender_ponudas')) {
            $tenderPonuda = TenderPonuda::where('tender_id', $tenderId)->count();
        }
        $out['metrics'][] = [
            'key' => 'izaslo_tenderske',
            'label' => 'Izašlo ponuda',
            'value' => $tenderPonuda,
            'hint' => 'Broj verzija tenderske ponude (tender_ponudas) za tender projekta.',
        ];

        // --- Partneri (heuristika tip za izvođač / dobavljač) ---
        $partnerStats = $this->partnerBreakdown($listaScope);
        $out['metrics'][] = [
            'key' => 'kontakt_izvodjaci',
            'label' => 'Kontaktirano novih izvođača',
            'value' => $partnerStats['izvodjac'],
            'hint' => 'Broj različitih poslovnih partnera na listama ponuda čiji tip (heuristika) odgovara izvođaču. „Novi“ u smislu prve evidencije u ovom tenderu nije posebno praćeno.',
        ];
        $out['metrics'][] = [
            'key' => 'kontakt_dobavljaci',
            'label' => 'Kontaktirano novih dobavljača',
            'value' => $partnerStats['dobavljac'],
            'hint' => 'Broj različitih partnera čiji tip (heuristika) odgovara dobavljaču.',
        ];

        // --- Ocene ---
        $ocenaStats = $this->oceneBreakdown($listaIds);
        $out['metrics'][] = [
            'key' => 'ocenjeno_izvodjaci',
            'label' => 'Ocenjeno izvođača',
            'value' => $ocenaStats['izvodjac'],
            'hint' => 'Broj evolucija ponuda sa unetom ocenom, gde je partner klasifikovan kao izvođač (heuristika tip polja).',
        ];
        $out['metrics'][] = [
            'key' => 'ocenjeno_dobavljaci',
            'label' => 'Ocenjeno dobavljača',
            'value' => $ocenaStats['dobavljac'],
            'hint' => 'Isto za dobavljače.',
        ];

        return $out;
    }

    /**
     * Opseg: tender_id ako kolona postoji, inače project_id.
     */
    private function listaPonudaScope(Project $project): Builder
    {
        $q = ListaPonuda::query();
        $tid = $project->tender_id;
        if ($tid && Schema::hasTable('lista_ponudas') && Schema::hasColumn('lista_ponudas', 'tender_id')) {
            $q->where('tender_id', $tid);
        } else {
            $q->where('project_id', $project->id);
        }

        return $q;
    }

    /**
     * @return array{izvodjac: int, dobavljac: int, ostalo: int}
     */
    private function partnerBreakdown(Builder $listaScope): array
    {
        $ids = (clone $listaScope)->whereNotNull('poslovni_partner_id')->distinct()->pluck('poslovni_partner_id');
        if ($ids->isEmpty() || ! Schema::hasTable('poslovni_partners')) {
            return ['izvodjac' => 0, 'dobavljac' => 0, 'ostalo' => 0];
        }

        $izvodjac = 0;
        $dobavljac = 0;
        $ostalo = 0;

        foreach (PoslovniPartner::whereIn('id', $ids)->get(['id', 'tip']) as $p) {
            $t = mb_strtolower((string) ($p->tip ?? ''));
            if ($t === '') {
                $ostalo++;

                continue;
            }
            if (str_contains($t, 'izvod') || str_contains($t, 'izvođ') || str_contains($t, 'gradili')) {
                $izvodjac++;
            } elseif (str_contains($t, 'dobav')) {
                $dobavljac++;
            } else {
                $ostalo++;
            }
        }

        return ['izvodjac' => $izvodjac, 'dobavljac' => $dobavljac, 'ostalo' => $ostalo];
    }

    /**
     * @param \Illuminate\Support\Collection<int, int> $listaIds
     * @return array{izvodjac: int, dobavljac: int}
     */
    private function oceneBreakdown($listaIds): array
    {
        if (! Schema::hasTable('evoluacije_ponudas') || ! Schema::hasColumn('evoluacije_ponudas', 'ocena') || $listaIds->isEmpty()) {
            return ['izvodjac' => 0, 'dobavljac' => 0];
        }

        if (! Schema::hasTable('lista_ponudas') || ! Schema::hasColumn('lista_ponudas', 'poslovni_partner_id')) {
            return ['izvodjac' => 0, 'dobavljac' => 0];
        }

        $izvodjac = (int) DB::table('evoluacije_ponudas')
            ->join('lista_ponudas', 'lista_ponudas.id', '=', 'evoluacije_ponudas.lista_ponuda_id')
            ->join('poslovni_partners', 'poslovni_partners.id', '=', 'lista_ponudas.poslovni_partner_id')
            ->whereIn('evoluacije_ponudas.lista_ponuda_id', $listaIds)
            ->whereNotNull('evoluacije_ponudas.ocena')
            ->where(function ($q) {
                $q->whereRaw('LOWER(COALESCE(poslovni_partners.tip, "")) like ?', ['%izvod%'])
                    ->orWhereRaw('LOWER(COALESCE(poslovni_partners.tip, "")) like ?', ['%gradili%']);
            })
            ->count();

        $dobavljac = (int) DB::table('evoluacije_ponudas')
            ->join('lista_ponudas', 'lista_ponudas.id', '=', 'evoluacije_ponudas.lista_ponuda_id')
            ->join('poslovni_partners', 'poslovni_partners.id', '=', 'lista_ponudas.poslovni_partner_id')
            ->whereIn('evoluacije_ponudas.lista_ponuda_id', $listaIds)
            ->whereNotNull('evoluacije_ponudas.ocena')
            ->whereRaw('LOWER(COALESCE(poslovni_partners.tip, "")) like ?', ['%dobav%'])
            ->count();

        return ['izvodjac' => $izvodjac, 'dobavljac' => $dobavljac];
    }
}
