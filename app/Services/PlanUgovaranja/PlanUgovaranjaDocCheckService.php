<?php

namespace App\Services\PlanUgovaranja;

use App\Models\PlanUgovaranja;
use App\Models\PlanUgovaranjaDocCheck;
use App\Models\PredmerPrepareDraft;
use App\Models\User;
use Illuminate\Support\Facades\Schema;

class PlanUgovaranjaDocCheckService
{
    /** @var list<array{key:string,label:string,required:bool}> */
    public const CHECKS = [
        ['key' => 'odobrena_ponuda', 'label' => 'Odobrena ulazna ponuda vezana', 'required' => true],
        ['key' => 'partner', 'label' => 'Partner (kooperant) i PIB/OIB', 'required' => true],
        ['key' => 'vrednost_valuta', 'label' => 'Vrednost i valuta', 'required' => true],
        ['key' => 'kategorija', 'label' => 'Kategorija radova (grupa/vrsta)', 'required' => true],
        ['key' => 'saglasnost', 'label' => 'Saglasnost na odobrenom dokumentu', 'required' => true],
        ['key' => 'predmer_projekta', 'label' => 'Predmer/predračun projekta iz izlazne', 'required' => true],
        ['key' => 'rokovi', 'label' => 'Rokovi / dinamika (početak–kraj)', 'required' => false],
    ];

    /**
     * @return list<array{
     *   key:string,
     *   label:string,
     *   required:bool,
     *   default_status:string,
     *   status:string,
     *   overridden:bool,
     *   note:?string,
     *   hint:?string
     * }>
     */
    public function evaluate(PlanUgovaranja $plan): array
    {
        $plan->loadMissing([
            'poslovniPartner',
            'odobrenaPonuda',
            'odobrenaListaPonuda',
            'grupaRadova',
            'vrstaRadova',
        ]);

        $saved = [];
        if (Schema::hasTable('plan_ugovaranja_doc_checks')) {
            $saved = PlanUgovaranjaDocCheck::query()
                ->where('plan_ugovaranja_id', $plan->id)
                ->get()
                ->keyBy('check_key');
        }

        $defaults = $this->defaultStatuses($plan);
        $rows = [];

        foreach (self::CHECKS as $def) {
            $key = $def['key'];
            $default = $defaults[$key]['status'] ?? PlanUgovaranjaDocCheck::STATUS_NEDOSTAJE;
            $hint = $defaults[$key]['hint'] ?? null;
            /** @var PlanUgovaranjaDocCheck|null $row */
            $row = $saved[$key] ?? null;

            $status = $row?->status ?? $default;
            $overridden = (bool) ($row?->overridden ?? false);
            if ($row && ! $overridden && $row->default_status !== $default) {
                // Auto-refresh when underlying data changed and user did not override.
                $status = $default;
            }

            $rows[] = [
                'key' => $key,
                'label' => $def['label'],
                'required' => (bool) $def['required'],
                'default_status' => $default,
                'status' => $status,
                'overridden' => $overridden,
                'note' => $row?->note,
                'hint' => $hint,
            ];
        }

        return $rows;
    }

    public function allRequiredPassed(PlanUgovaranja $plan): bool
    {
        if (! Schema::hasColumn('plan_ugovaranjas', 'doc_check_confirmed_at')) {
            return true;
        }

        if (! $plan->doc_check_confirmed_at) {
            return false;
        }

        foreach ($this->evaluate($plan) as $row) {
            if (! $row['required']) {
                continue;
            }
            $ok = in_array($row['status'], [
                PlanUgovaranjaDocCheck::STATUS_OK,
                PlanUgovaranjaDocCheck::STATUS_NE_VAZHI,
            ], true);
            if ($row['status'] === PlanUgovaranjaDocCheck::STATUS_NE_VAZHI && ! filled($row['note'])) {
                return false;
            }
            if (! $ok) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  list<array{key:string,status:string,note?:?string}>  $items
     */
    public function confirm(PlanUgovaranja $plan, array $items, User $user): void
    {
        if (! Schema::hasTable('plan_ugovaranja_doc_checks')) {
            return;
        }

        $defaults = $this->defaultStatuses($plan);
        $byKey = collect($items)->keyBy('key');

        foreach (self::CHECKS as $def) {
            $key = $def['key'];
            $incoming = $byKey->get($key, []);
            $status = (string) ($incoming['status'] ?? PlanUgovaranjaDocCheck::STATUS_NEDOSTAJE);
            if (! in_array($status, [
                PlanUgovaranjaDocCheck::STATUS_OK,
                PlanUgovaranjaDocCheck::STATUS_NEDOSTAJE,
                PlanUgovaranjaDocCheck::STATUS_NE_VAZHI,
            ], true)) {
                $status = PlanUgovaranjaDocCheck::STATUS_NEDOSTAJE;
            }

            $note = isset($incoming['note']) ? trim((string) $incoming['note']) : null;
            if ($status === PlanUgovaranjaDocCheck::STATUS_NE_VAZHI && $note === '') {
                abort(422, "Napomena je obavezna za „{$def['label']}“ kada je status ne važi.");
            }

            $default = $defaults[$key]['status'] ?? PlanUgovaranjaDocCheck::STATUS_NEDOSTAJE;

            PlanUgovaranjaDocCheck::query()->updateOrCreate(
                [
                    'plan_ugovaranja_id' => $plan->id,
                    'check_key' => $key,
                ],
                [
                    'status' => $status,
                    'default_status' => $default,
                    'overridden' => $status !== $default,
                    'note' => $note !== '' ? $note : null,
                    'checked_by' => $user->id,
                    'checked_at' => now(),
                ]
            );
        }

        $plan->forceFill([
            'doc_check_confirmed_at' => now(),
            'doc_check_confirmed_by' => $user->id,
        ])->save();
    }

    /**
     * @return array<string, array{status:string,hint:?string}>
     */
    private function defaultStatuses(PlanUgovaranja $plan): array
    {
        $hasOdobrenaFile = false;
        try {
            if (Schema::hasTable('plan_ugovaranja_files')) {
                $hasOdobrenaFile = $plan->odobrenaPonudaFile()->exists();
            }
        } catch (\Throwable) {
            $hasOdobrenaFile = false;
        }

        $hasOdobrena = (int) ($plan->odobrena_lista_ponuda_id ?? 0) > 0
            || (int) ($plan->odobrena_document_id ?? 0) > 0
            || $hasOdobrenaFile;

        $partner = $plan->poslovniPartner;
        $hasPartner = $partner !== null && (
            filled($partner->pib) || filled($plan->kooperant)
        );
        if (! $hasPartner && filled($plan->kooperant)) {
            $hasPartner = true; // naziv postoji, PIB može kasnije
        }

        $hasValue = $plan->vrednost_radova !== null && (float) $plan->vrednost_radova > 0;
        $hasValuta = filled($plan->valuta);
        $hasKategorija = (int) ($plan->grupa_radova_id ?? 0) > 0;

        $saglasnostOk = false;
        $saglasnostHint = 'Nema odobrenog dokumenta sa saglasnošću';
        if ($plan->odobrenaPonuda) {
            $doc = $plan->odobrenaPonuda;
            $saglasnostOk = filled($doc->saglasnost_google_file_id ?? null)
                || filled($doc->saglasnost_filename ?? null);
            $saglasnostHint = $saglasnostOk ? null : 'Odobreni dokument nema fajl saglasnosti';
        } elseif ($hasOdobrena) {
            $saglasnostHint = 'Proverite saglasnost na vezanoj odobrenoj ponudi';
        }

        $hasPredmer = false;
        if (Schema::hasTable('predmer_prepare_drafts')) {
            $hasPredmer = PredmerPrepareDraft::query()
                ->where('project_id', $plan->project_id)
                ->whereIn('document_type', ['predmer', 'predracun'])
                ->where(function ($q) {
                    $q->where('status', 'confirmed')
                        ->orWhereNotNull('confirmed_at');
                })
                ->exists();
        }

        $hasRokovi = filled($plan->pocetak_ir) && filled($plan->kraj_ir);

        return [
            'odobrena_ponuda' => [
                'status' => $hasOdobrena ? PlanUgovaranjaDocCheck::STATUS_OK : PlanUgovaranjaDocCheck::STATUS_NEDOSTAJE,
                'hint' => $hasOdobrena ? null : 'Veži odobrenu ulaznu ponudu na stavku',
            ],
            'partner' => [
                'status' => $hasPartner ? PlanUgovaranjaDocCheck::STATUS_OK : PlanUgovaranjaDocCheck::STATUS_NEDOSTAJE,
                'hint' => $hasPartner ? null : 'Izaberi kooperanta',
            ],
            'vrednost_valuta' => [
                'status' => ($hasValue && $hasValuta)
                    ? PlanUgovaranjaDocCheck::STATUS_OK
                    : PlanUgovaranjaDocCheck::STATUS_NEDOSTAJE,
                'hint' => ($hasValue && $hasValuta) ? null : 'Popuni vrednost i valutu',
            ],
            'kategorija' => [
                'status' => $hasKategorija ? PlanUgovaranjaDocCheck::STATUS_OK : PlanUgovaranjaDocCheck::STATUS_NEDOSTAJE,
                'hint' => $hasKategorija ? null : 'Nedostaje grupa radova',
            ],
            'saglasnost' => [
                'status' => $saglasnostOk ? PlanUgovaranjaDocCheck::STATUS_OK : PlanUgovaranjaDocCheck::STATUS_NEDOSTAJE,
                'hint' => $saglasnostHint,
            ],
            'predmer_projekta' => [
                'status' => $hasPredmer ? PlanUgovaranjaDocCheck::STATUS_OK : PlanUgovaranjaDocCheck::STATUS_NEDOSTAJE,
                'hint' => $hasPredmer ? null : 'Uvezi i potvrdi predmer/predračun iz izlazne ponude',
            ],
            'rokovi' => [
                'status' => $hasRokovi ? PlanUgovaranjaDocCheck::STATUS_OK : PlanUgovaranjaDocCheck::STATUS_NEDOSTAJE,
                'hint' => $hasRokovi ? null : 'Početak i kraj izvođenja (opciono)',
            ],
        ];
    }
}
