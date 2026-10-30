<?php

namespace App\Services\PlanNabavka;

use App\Models\ListaPonuda;
use App\Models\ListaPonudaMaterijal;
use App\Models\PlanNabavka;
use App\Models\PonudaDokument;
use Illuminate\Support\Facades\Schema;

/**
 * Veza lista upita ↔ plan nabavke (lista_ponuda_materijali.plan_nabavka_id).
 *
 * - Slanje upita → status „U toku”
 * - Odobrena ponuda → samo veza / partner (NE „Poruceno”)
 * - Ručno „Poručeno” na listi → „Poruceno” / „Podizvodjac ugovoreno”
 */
class SyncPlanNabavkaFromListaPonuda
{
    public const STATUS_PLANIRANO = 'Planirano';

    public const STATUS_U_TOKU = 'U toku';

    public const STATUS_PORUCENO = 'Poruceno';

    public const STATUS_PODIZVODJAC = 'Podizvodjac ugovoreno';

    /**
     * Posle odobravanja / povlačenja: zabeleži vezu i partnera, bez automatske porudžbine.
     */
    public function syncFromLista(ListaPonuda $lista): void
    {
        if (! Schema::hasTable('lista_ponuda_materijali') || ! Schema::hasTable('plan_nabavkas')) {
            return;
        }

        $lista->loadMissing(['materijali', 'documents']);
        $planIds = $this->planIdsForLista($lista);
        if ($planIds === []) {
            return;
        }

        $approvedDoc = $this->latestApprovedDocument($lista);
        $isApproved = $approvedDoc !== null
            || in_array(strtolower(trim((string) ($lista->finalna ?? ''))), ['da', 'yes', '1'], true);

        if ($isApproved) {
            $this->applyApprovedLink($lista, $planIds, $approvedDoc);
        } else {
            $this->clearApprovalLink($lista, $planIds);
        }
    }

    /**
     * Upit je poslat — stavke idu u „U toku” ako još nisu u kasnijoj fazi.
     */
    public function markInquirySent(ListaPonuda $lista): void
    {
        if (! Schema::hasTable('lista_ponuda_materijali') || ! Schema::hasTable('plan_nabavkas')) {
            return;
        }

        $planIds = $this->planIdsForLista($lista);
        if ($planIds === []) {
            return;
        }

        $plans = PlanNabavka::query()->whereIn('id', $planIds)->get();
        foreach ($plans as $plan) {
            $status = trim((string) ($plan->status ?? ''));
            if ($status === '' || $this->isPreOrderStatus($status)) {
                $plan->status = self::STATUS_U_TOKU;
                $plan->save();
            }
        }
    }

    /**
     * Ručno: ponuda je poručena → status na planu nabavke + poruceno_at na listi.
     *
     * @return array{updated: int, status: string}
     */
    public function markOrdered(ListaPonuda $lista, ?string $napomena = null, string $source = 'poruceno'): array
    {
        $lista->loadMissing(['materijali', 'documents']);
        $planIds = $this->planIdsForLista($lista);
        $targetStatus = $this->statusForLista($lista);
        $approvedDoc = $this->latestApprovedDocument($lista);
        $partnerId = (int) ($lista->poslovni_partner_id ?? 0) ?: null;
        $hasListaCol = Schema::hasColumn('plan_nabavkas', 'odobrena_lista_ponuda_id');
        $hasDocCol = Schema::hasColumn('plan_nabavkas', 'odobrena_document_id');
        $note = trim((string) $napomena);
        $noteLogger = app(PlanNabavkaNapomenaLogger::class);

        $updated = 0;
        if ($planIds !== []) {
            $plans = PlanNabavka::query()->whereIn('id', $planIds)->get();
            foreach ($plans as $plan) {
                $status = trim((string) ($plan->status ?? ''));
                if ($this->isTerminalStatus($status)) {
                    // samo veza
                } else {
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

                if ($note !== '') {
                    $oldNote = (string) ($plan->napomena ?? '');
                    $merged = $this->mergeNapomena($oldNote, $note);
                    $noteLogger->logIfChanged(
                        $plan,
                        $oldNote,
                        $merged,
                        $source,
                        (int) $lista->id
                    );
                    $plan->napomena = $merged;
                }

                $plan->save();
                $updated++;
            }
        }

        if (Schema::hasColumn('lista_ponudas', 'poruceno_at')) {
            $lista->poruceno_at = $lista->poruceno_at ?: now();
            $lista->save();
        }

        return ['updated' => $updated, 'status' => $targetStatus];
    }

    private function mergeNapomena(string $old, string $addition): string
    {
        $old = trim($old);
        $addition = trim($addition);
        if ($addition === '') {
            return $old;
        }
        if ($old === '') {
            return $addition;
        }
        if (str_contains($old, $addition)) {
            return $old;
        }

        return rtrim($old)."\n".$addition;
    }

    /**
     * @return list<int>
     */
    private function planIdsForLista(ListaPonuda $lista): array
    {
        if ($lista->relationLoaded('materijali')) {
            return $lista->materijali
                ->pluck('plan_nabavka_id')
                ->filter(fn ($id) => (int) $id > 0)
                ->map(fn ($id) => (int) $id)
                ->unique()
                ->values()
                ->all();
        }

        return ListaPonudaMaterijal::query()
            ->where('lista_ponuda_id', $lista->id)
            ->whereNotNull('plan_nabavka_id')
            ->pluck('plan_nabavka_id')
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $planIds
     */
    private function applyApprovedLink(ListaPonuda $lista, array $planIds, ?PonudaDokument $approvedDoc): void
    {
        $partnerId = (int) ($lista->poslovni_partner_id ?? 0) ?: null;
        $hasListaCol = Schema::hasColumn('plan_nabavkas', 'odobrena_lista_ponuda_id');
        $hasDocCol = Schema::hasColumn('plan_nabavkas', 'odobrena_document_id');

        $plans = PlanNabavka::query()->whereIn('id', $planIds)->get();
        foreach ($plans as $plan) {
            // Odobrenje ≠ porudžbina: status ostaje (npr. U toku), osim praznog → U toku
            $status = trim((string) ($plan->status ?? ''));
            if ($status === '' || $this->isOnlyPlanned($status)) {
                $plan->status = self::STATUS_U_TOKU;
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
    private function clearApprovalLink(ListaPonuda $lista, array $planIds): void
    {
        $hasListaCol = Schema::hasColumn('plan_nabavkas', 'odobrena_lista_ponuda_id');
        $hasDocCol = Schema::hasColumn('plan_nabavkas', 'odobrena_document_id');
        if (! $hasListaCol && ! $hasDocCol) {
            return;
        }

        $listaId = (int) $lista->id;
        $plans = PlanNabavka::query()->whereIn('id', $planIds)->get();
        foreach ($plans as $plan) {
            $linkedLista = $hasListaCol ? (int) ($plan->odobrena_lista_ponuda_id ?? 0) : 0;
            if ($linkedLista !== $listaId && $linkedLista !== 0) {
                continue;
            }
            // Ne diraj Poruceno / Podizvodjac — to je ručna potvrda porudžbine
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
        if ((bool) ($lista->rad ?? false) && ! (bool) ($lista->materijal ?? false) && ! (bool) ($lista->radimaterijal ?? false)) {
            return self::STATUS_PODIZVODJAC;
        }

        return self::STATUS_PORUCENO;
    }

    private function isPreOrderStatus(string $status): bool
    {
        $s = mb_strtolower($status);

        return $s === ''
            || str_contains($s, 'nije još')
            || str_contains($s, 'nije jos')
            || $s === mb_strtolower(self::STATUS_PLANIRANO)
            || $s === mb_strtolower(self::STATUS_U_TOKU);
    }

    private function isOnlyPlanned(string $status): bool
    {
        $s = mb_strtolower($status);

        return $s === mb_strtolower(self::STATUS_PLANIRANO)
            || str_contains($s, 'nije još')
            || str_contains($s, 'nije jos');
    }

    private function isTerminalStatus(string $status): bool
    {
        $s = mb_strtolower($status);

        return str_contains($s, 'isporuceno')
            || str_contains($s, 'isporučeno')
            || str_contains($s, 'otkazano');
    }
}
