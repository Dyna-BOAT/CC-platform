<?php

namespace App\Services\PlanNabavka;

use App\Models\ListaPonuda;
use App\Models\ListaPonudaMaterijal;
use App\Models\PlanNabavka;
use App\Models\PonudaDokument;
use Illuminate\Support\Facades\Schema;

/**
 * Posle odobravanja / slanja upita ažurira povezane stavke plana nabavke
 * (veza: lista_ponuda_materijali.plan_nabavka_id).
 */
class SyncPlanNabavkaFromListaPonuda
{
    public const STATUS_PLANIRANO = 'Planirano';

    public const STATUS_PORUCENO = 'Poruceno';

    public const STATUS_PODIZVODJAC = 'Podizvodjac ugovoreno';

    public function syncFromLista(ListaPonuda $lista): void
    {
        if (! Schema::hasTable('lista_ponuda_materijali') || ! Schema::hasTable('plan_nabavkas')) {
            return;
        }

        $lista->loadMissing(['materijali', 'documents']);
        $planIds = $lista->materijali
            ->pluck('plan_nabavka_id')
            ->filter(fn ($id) => (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        if ($planIds === []) {
            return;
        }

        $approvedDoc = $this->latestApprovedDocument($lista);
        $isApproved = $approvedDoc !== null
            || in_array(strtolower(trim((string) ($lista->finalna ?? ''))), ['da', 'yes', '1'], true);

        if ($isApproved) {
            $this->applyApproved($lista, $planIds, $approvedDoc);
        } else {
            $this->clearApproval($lista, $planIds);
        }
    }

    /**
     * Upit je poslat — ostavi / postavi Planirano ako nije već u kasnijoj fazi.
     */
    public function markInquirySent(ListaPonuda $lista): void
    {
        if (! Schema::hasTable('lista_ponuda_materijali') || ! Schema::hasTable('plan_nabavkas')) {
            return;
        }

        $planIds = ListaPonudaMaterijal::query()
            ->where('lista_ponuda_id', $lista->id)
            ->whereNotNull('plan_nabavka_id')
            ->pluck('plan_nabavka_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        if ($planIds === []) {
            return;
        }

        $plans = PlanNabavka::query()->whereIn('id', $planIds)->get();
        foreach ($plans as $plan) {
            $status = trim((string) ($plan->status ?? ''));
            if ($status === '' || $this->isEarlyStatus($status)) {
                $plan->status = self::STATUS_PLANIRANO;
                $plan->save();
            }
        }
    }

    /**
     * @param  list<int>  $planIds
     */
    private function applyApproved(ListaPonuda $lista, array $planIds, ?PonudaDokument $approvedDoc): void
    {
        $partnerId = (int) ($lista->poslovni_partner_id ?? 0) ?: null;
        $targetStatus = $this->statusForLista($lista);
        $hasListaCol = Schema::hasColumn('plan_nabavkas', 'odobrena_lista_ponuda_id');
        $hasDocCol = Schema::hasColumn('plan_nabavkas', 'odobrena_document_id');

        $plans = PlanNabavka::query()->whereIn('id', $planIds)->get();
        foreach ($plans as $plan) {
            $status = trim((string) ($plan->status ?? ''));
            if ($this->isTerminalStatus($status)) {
                // Isporuceno / Otkazano — samo zabeleži vezu, ne diraj status
            } elseif (! $this->isLaterThanOrdered($status)) {
                $plan->status = $targetStatus;
            }

            if ($partnerId) {
                $plan->poslovni_partner_id = $partnerId;
            }
            if ($hasListaCol) {
                $plan->odobrena_lista_ponuda_id = (int) $lista->id;
            }
            if ($hasDocCol) {
                $plan->odobrena_document_id = $approvedDoc?->id;
            }
            $plan->save();
        }
    }

    /**
     * @param  list<int>  $planIds
     */
    private function clearApproval(ListaPonuda $lista, array $planIds): void
    {
        $hasListaCol = Schema::hasColumn('plan_nabavkas', 'odobrena_lista_ponuda_id');
        $hasDocCol = Schema::hasColumn('plan_nabavkas', 'odobrena_document_id');
        if (! $hasListaCol && ! $hasDocCol) {
            // I bez kolona: vrati Poruceno/Podizvodjac samo ako partner odgovara listi
            $partnerId = (int) ($lista->poslovni_partner_id ?? 0);
            $plans = PlanNabavka::query()->whereIn('id', $planIds)->get();
            foreach ($plans as $plan) {
                $status = trim((string) ($plan->status ?? ''));
                if (
                    $partnerId > 0
                    && (int) ($plan->poslovni_partner_id ?? 0) === $partnerId
                    && in_array($status, [self::STATUS_PORUCENO, self::STATUS_PODIZVODJAC], true)
                ) {
                    $plan->status = self::STATUS_PLANIRANO;
                    $plan->save();
                }
            }

            return;
        }

        $listaId = (int) $lista->id;
        $partnerId = (int) ($lista->poslovni_partner_id ?? 0);
        $plans = PlanNabavka::query()->whereIn('id', $planIds)->get();
        foreach ($plans as $plan) {
            $linkedLista = $hasListaCol ? (int) ($plan->odobrena_lista_ponuda_id ?? 0) : 0;
            $ours = $linkedLista === $listaId
                || ($linkedLista === 0 && $partnerId > 0 && (int) ($plan->poslovni_partner_id ?? 0) === $partnerId);
            if (! $ours) {
                continue;
            }
            $status = trim((string) ($plan->status ?? ''));
            if (in_array($status, [self::STATUS_PORUCENO, self::STATUS_PODIZVODJAC], true)) {
                $plan->status = self::STATUS_PLANIRANO;
            }
            if ($hasListaCol && ($linkedLista === $listaId || $linkedLista === 0)) {
                $plan->odobrena_lista_ponuda_id = null;
            }
            if ($hasDocCol && ($linkedLista === $listaId || $linkedLista === 0)) {
                $plan->odobrena_document_id = null;
            }
            $plan->save();
        }
    }

    private function latestApprovedDocument(ListaPonuda $lista): ?PonudaDokument
    {
        $docs = $lista->relationLoaded('documents')
            ? $lista->documents
            : $lista->documents()->get();

        $approved = $docs->filter(fn ($d) => (bool) $d->approved)->sortByDesc('id');

        return $approved->first();
    }

    private function statusForLista(ListaPonuda $lista): string
    {
        // Samo rad (bez materijala) → podizvođač; inače poručeno
        if ((bool) ($lista->rad ?? false) && ! (bool) ($lista->materijal ?? false) && ! (bool) ($lista->radimaterijal ?? false)) {
            return self::STATUS_PODIZVODJAC;
        }

        return self::STATUS_PORUCENO;
    }

    private function isEarlyStatus(string $status): bool
    {
        $s = mb_strtolower($status);

        return $s === ''
            || str_contains($s, 'nije još')
            || str_contains($s, 'nije jos')
            || $s === mb_strtolower(self::STATUS_PLANIRANO);
    }

    private function isTerminalStatus(string $status): bool
    {
        $s = mb_strtolower($status);

        return str_contains($s, 'isporuceno')
            || str_contains($s, 'isporučeno')
            || str_contains($s, 'otkazano');
    }

    private function isLaterThanOrdered(string $status): bool
    {
        $s = mb_strtolower($status);

        return str_contains($s, 'isporuceno')
            || str_contains($s, 'isporučeno');
    }
}
