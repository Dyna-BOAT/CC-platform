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
        private readonly PredmerKategorijaMatcher $matcher,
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
        $preferGrupa = (int) ($lista->grupa_radova_id ?? 0);

        $enriched = $this->matcher->enrich(array_map(function (array $row) use ($preferGrupa) {
            $row['opis_aktivnosti'] = $row['opis'] ?? $row['opis_aktivnosti'] ?? '';
            if ($preferGrupa > 0) {
                $row['grupa_radova_id'] = $preferGrupa;
            }

            return $row;
        }, $rows));

        $linked = 0;
        $payloadRows = [];
        foreach ($enriched as $row) {
            $linkedAction = ($row['kat_match_action'] ?? '') === 'link';
            if ($linkedAction) {
                $linked++;
            }
            $payloadRows[] = [
                'row_type' => 'stavka',
                'sifra' => $row['sifra'] ?? null,
                'pozicija_predmera' => $row['sifra'] ?? null,
                'opis_aktivnosti' => $row['opis'] ?? $row['opis_aktivnosti'] ?? null,
                'jedinica_mere' => $row['jedinica'] ?? $row['jedinica_mere'] ?? null,
                'kolicina' => $row['kolicina'] ?? null,
                'grupa_radova_id' => $linkedAction
                    ? ($row['grupa_radova_id'] ?? $preferGrupa ?: null)
                    : ($preferGrupa ?: null),
                'vrsta_radova_id' => $linkedAction ? ($row['vrsta_radova_id'] ?? null) : null,
                'pozicija_radova_id' => $linkedAction ? ($row['pozicija_radova_id'] ?? null) : null,
                'podpozicija_radova_id' => $linkedAction ? ($row['podpozicija_radova_id'] ?? null) : null,
                'kat_label' => $row['kat_label'] ?? $row['kat_predlog'] ?? null,
                'kat_score' => $row['kat_score'] ?? null,
                'kat_match_action' => $row['kat_match_action'] ?? null,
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
