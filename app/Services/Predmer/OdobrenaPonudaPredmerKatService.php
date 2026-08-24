<?php

namespace App\Services\Predmer;

use App\Models\ListaPonuda;
use App\Models\PonudaDokument;
use App\Models\PredmerPrepareDraft;
use App\Models\Project;
use App\Services\Finance\OdobrenaPonudaKolicinaExtractor;
use Illuminate\Support\Facades\Schema;

/**
 * Korak posle odobrenja ponude: Excel pozicije predmera → kategorije sa liste (grupa → vrsta → pozicija).
 */
class OdobrenaPonudaPredmerKatService
{
    public const DOCUMENT_TYPE = 'odobrena_ponuda';

    public function __construct(
        private readonly OdobrenaPonudaKolicinaExtractor $extractor,
    ) {}

    public function latestDraft(ListaPonuda $lista): ?PredmerPrepareDraft
    {
        if (! Schema::hasTable('predmer_prepare_drafts')) {
            return null;
        }

        $q = PredmerPrepareDraft::query()
            ->where('document_type', self::DOCUMENT_TYPE)
            ->orderByDesc('id');

        if (Schema::hasColumn('predmer_prepare_drafts', 'lista_ponuda_id')) {
            $q->where('lista_ponuda_id', $lista->id);
        } else {
            $q->where('project_id', $lista->project_id);
        }

        return $q->first();
    }

    public function resolveDokument(ListaPonuda $lista, ?PonudaDokument $preferred = null): ?PonudaDokument
    {
        if ($preferred && (int) $preferred->lista_ponuda_id === (int) $lista->id) {
            return $preferred;
        }

        return $lista->documents()
            ->where('approved', true)
            ->orderByDesc('id')
            ->first()
            ?: $lista->documents()->orderByDesc('id')->first();
    }

    /**
     * @return array{draft: PredmerPrepareDraft, extracted: int, linked: int}
     */
    public function loadFromExcel(Project $project, ListaPonuda $lista, PonudaDokument $doc, ?int $userId): array
    {
        $extracted = $this->extractor->extractForPonudaDokument($project, $doc);
        $rows = $extracted['rows'] ?? [];
        $lista->loadMissing(['grupaRadova', 'vrstaRadova', 'pozicijaRadova']);
        $inherit = $this->inheritFromLista($lista);
        $previous = $this->kategorijeByPredmerKey($lista);

        $linked = 0;
        $payloadRows = [];
        foreach ($rows as $row) {
            $sifra = $this->str($row['sifra'] ?? null);
            $opis = $this->str($row['opis'] ?? $row['opis_aktivnosti'] ?? null);
            $key = $this->rowKey($sifra, $opis);
            $prev = $previous[$key] ?? null;
            $kat = ($prev && ($prev['vrsta_radova_id'] || $prev['pozicija_radova_id'] || $prev['grupa_radova_id']))
                ? array_merge($inherit, array_filter($prev))
                : $inherit;
            if (! empty($kat['vrsta_radova_id']) || ! empty($kat['pozicija_radova_id'])) {
                $linked++;
            }

            $payloadRows[] = [
                'row_type' => 'stavka',
                'sifra' => $sifra,
                'pozicija_predmera' => $sifra,
                'opis_aktivnosti' => $opis,
                'jedinica_mere' => $this->str($row['jedinica'] ?? $row['jedinica_mere'] ?? null),
                'kolicina' => $row['kolicina'] ?? null,
                'napomene' => $this->str($row['napomena'] ?? $row['napomene'] ?? null),
                'grupa_radova_id' => $kat['grupa_radova_id'] ?? null,
                'vrsta_radova_id' => $kat['vrsta_radova_id'] ?? null,
                'pozicija_radova_id' => $kat['pozicija_radova_id'] ?? null,
                'podpozicija_radova_id' => $kat['podpozicija_radova_id'] ?? null,
                'kat_label' => $kat['kat_label'] ?? null,
                'izvor' => 'odobrena_ponuda',
            ];
        }

        $draft = $this->latestDraft($lista) ?? new PredmerPrepareDraft;
        $draft->fill([
            'project_id' => $project->id,
            'user_id' => $userId,
            'document_type' => self::DOCUMENT_TYPE,
            'status' => 'draft',
            'version_no' => ((int) ($draft->version_no ?? 0)) + 1,
        ]);
        if (Schema::hasColumn('predmer_prepare_drafts', 'lista_ponuda_id')) {
            $draft->lista_ponuda_id = $lista->id;
            $draft->ponuda_dokument_id = $doc->id;
        }
        $draft->setRows($payloadRows);
        $draft->setMeta([
            'lista_ponuda_id' => $lista->id,
            'ponuda_dokument_id' => $doc->id,
            'filename' => $extracted['filename'] ?? $doc->filename,
            'source' => $extracted['source'] ?? null,
            'method' => $extracted['method'] ?? 'excel',
        ]);
        $draft->save();
        if (method_exists($draft, 'syncNormalizedRowsFromPayload')) {
            $draft->syncNormalizedRowsFromPayload();
        }

        return [
            'draft' => $draft->fresh(['draftRows']),
            'extracted' => count($payloadRows),
            'linked' => $linked,
        ];
    }

    /**
     * Ista logika kao Gantt uvoz: kategorija sa odobrene liste (grupa, pa jedna vrsta/pozicija ako postoji).
     *
     * @return array{grupa_radova_id: ?int, vrsta_radova_id: ?int, pozicija_radova_id: ?int, podpozicija_radova_id: ?int, kat_label: ?string}
     */
    public function inheritFromLista(ListaPonuda $lista): array
    {
        $g = $lista->grupa_radova_id ? (int) $lista->grupa_radova_id : null;
        $v = null;
        $p = null;
        $vrste = $lista->vrstaRadova ?? collect();
        if ($vrste->count() === 1) {
            $v = (int) $vrste->first()->id;
        }
        $poz = $lista->pozicijaRadova ?? collect();
        if ($poz->count() === 1) {
            $p = (int) $poz->first()->id;
        }

        $parts = [];
        if ($lista->grupaRadova) {
            $parts[] = trim(($lista->grupaRadova->sifra ? $lista->grupaRadova->sifra.' ' : '').($lista->grupaRadova->naziv ?? ''));
        }
        if ($v && $vrste->isNotEmpty()) {
            $vr = $vrste->first();
            $parts[] = trim(($vr->sifra ? $vr->sifra.' ' : '').($vr->naziv ?? ''));
        }
        if ($p && $poz->isNotEmpty()) {
            $pozicija = $poz->first();
            $parts[] = trim(($pozicija->sifra ? $pozicija->sifra.' ' : '').($pozicija->naziv ?? ''));
        }

        return [
            'grupa_radova_id' => $g,
            'vrsta_radova_id' => $v,
            'pozicija_radova_id' => $p,
            'podpozicija_radova_id' => null,
            'kat_label' => $parts !== [] ? implode(' → ', array_filter($parts)) : null,
        ];
    }

    private function str(mixed $v): ?string
    {
        $s = trim((string) $v);

        return $s === '' ? null : $s;
    }

    /**
     * @param  array<int, array<string, mixed>>  $updates  draft_row_id => ids
     */
    public function saveRowCategories(PredmerPrepareDraft $draft, array $updates): void
    {
        $rows = $draft->relationLoaded('draftRows') ? $draft->draftRows : $draft->draftRows()->get();
        foreach ($rows as $row) {
            $u = $updates[(int) $row->id] ?? null;
            if (! is_array($u)) {
                continue;
            }
            $row->grupa_radova_id = $this->intOrNull($u['grupa_radova_id'] ?? $row->grupa_radova_id);
            $row->vrsta_radova_id = $this->intOrNull($u['vrsta_radova_id'] ?? null);
            $row->pozicija_radova_id = $this->intOrNull($u['pozicija_radova_id'] ?? null);
            $row->podpozicija_radova_id = $this->intOrNull($u['podpozicija_radova_id'] ?? null);
            $row->save();
        }

        $payloadRows = $draft->rows();
        foreach ($payloadRows as $i => $pr) {
            $match = $rows->first(fn ($r) => (int) $r->row_index === $i)
                ?? $rows->get($i);
            if (! $match) {
                continue;
            }
            $payloadRows[$i]['grupa_radova_id'] = $match->grupa_radova_id;
            $payloadRows[$i]['vrsta_radova_id'] = $match->vrsta_radova_id;
            $payloadRows[$i]['pozicija_radova_id'] = $match->pozicija_radova_id;
            $payloadRows[$i]['podpozicija_radova_id'] = $match->podpozicija_radova_id;
        }
        $draft->setRows($payloadRows);
        $draft->save();
    }

    public function confirm(PredmerPrepareDraft $draft, ?int $userId): void
    {
        $draft->status = 'confirmed';
        if (Schema::hasColumn('predmer_prepare_drafts', 'confirmed_at')) {
            $draft->confirmed_at = now();
            $draft->confirmed_by = $userId;
        }
        $draft->save();
    }

    /**
     * Mapa šifra/opis → kategorije za GK uvoz.
     *
     * @return array<string, array<string, mixed>>
     */
    public function kategorijeByPredmerKey(ListaPonuda $lista): array
    {
        $draft = $this->latestDraft($lista);
        if (! $draft) {
            return [];
        }

        $map = [];
        $rows = $draft->draftRows()->get();
        if ($rows->isEmpty()) {
            foreach ($draft->rows() as $row) {
                $key = $this->rowKey($row['sifra'] ?? $row['pozicija_predmera'] ?? null, $row['opis_aktivnosti'] ?? null);
                $map[$key] = $this->idsFrom($row);
            }

            return $map;
        }

        foreach ($rows as $row) {
            $key = $this->rowKey($row->sifra ?: $row->pozicija_predmera, $row->opis_aktivnosti);
            $map[$key] = $this->idsFrom([
                'grupa_radova_id' => $row->grupa_radova_id,
                'vrsta_radova_id' => $row->vrsta_radova_id,
                'pozicija_radova_id' => $row->pozicija_radova_id,
                'podpozicija_radova_id' => $row->podpozicija_radova_id,
            ]);
        }

        return $map;
    }

    public function rowKey(?string $sifra, ?string $opis): string
    {
        $s = mb_strtolower(trim((string) $sifra));
        if ($s !== '') {
            return 's:'.$s;
        }

        return 'o:'.mb_strtolower(trim((string) $opis));
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function idsFrom(array $row): array
    {
        $g = $this->intOrNull($row['grupa_radova_id'] ?? null);
        $v = $this->intOrNull($row['vrsta_radova_id'] ?? null);
        $p = $this->intOrNull($row['pozicija_radova_id'] ?? null);
        $pp = $this->intOrNull($row['podpozicija_radova_id'] ?? null);

        return [
            'grupa_radova_id' => $g,
            'vrsta_radova_id' => $v,
            'pozicija_radova_id' => $p,
            'podpozicija_radova_id' => $pp,
        ];
    }

    private function intOrNull(mixed $v): ?int
    {
        $n = (int) $v;

        return $n > 0 ? $n : null;
    }
}
