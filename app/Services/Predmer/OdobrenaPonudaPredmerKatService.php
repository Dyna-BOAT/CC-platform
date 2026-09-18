<?php

namespace App\Services\Predmer;

use App\Models\ListaPonuda;
use App\Models\PonudaDokument;
use App\Models\PredmerPrepareDraft;
use App\Models\Project;
use App\Services\Finance\OdobrenaPonudaKolicinaExtractor;
use App\Support\PredmerSifra;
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

    public function latestDraft(ListaPonuda $lista, ?PonudaDokument $doc = null): ?PredmerPrepareDraft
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

        if ($doc && Schema::hasColumn('predmer_prepare_drafts', 'ponuda_dokument_id')) {
            $forDoc = (clone $q)->where('ponuda_dokument_id', $doc->id)->first();
            if ($forDoc) {
                return $forDoc;
            }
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
        $previous = $this->kategorijeByPredmerKey($lista, $doc);

        $payloadRows = [];
        foreach ($rows as $row) {
            $sifra = $this->str($row['sifra'] ?? null);
            $poz = $this->str($row['pozicija_predmera'] ?? $row['redni_broj'] ?? $row['redni_broj_pozicije'] ?? null);
            $opis = $this->str($row['opis'] ?? $row['opis_aktivnosti'] ?? null);
            if ($sifra === null && PredmerSifra::isHierarchical($poz)) {
                $sifra = PredmerSifra::normalize($poz);
            }

            $prev = $this->lookupPrevious($previous, $sifra, $poz, $opis);
            $hasPrevKat = $prev && (
                ! empty($prev['vrsta_radova_id'])
                || ! empty($prev['pozicija_radova_id'])
                || ! empty($prev['grupa_radova_id'])
            );

            $payloadRows[] = [
                'row_type' => 'stavka',
                'sifra' => $sifra,
                'pozicija_predmera' => $poz,
                'redni_broj_pozicije' => $this->str($row['redni_broj'] ?? $row['redni_broj_pozicije'] ?? null) ?? $poz,
                'opis_aktivnosti' => $opis,
                'jedinica_mere' => $this->str($row['jedinica'] ?? $row['jedinica_mere'] ?? null),
                'kolicina' => $row['kolicina'] ?? null,
                'napomene' => $this->str($row['napomena'] ?? $row['napomene'] ?? null),
                'grupa_radova_id' => $hasPrevKat
                    ? ($prev['grupa_radova_id'] ?? $inherit['grupa_radova_id'] ?? null)
                    : ($inherit['grupa_radova_id'] ?? null),
                'vrsta_radova_id' => $hasPrevKat ? ($prev['vrsta_radova_id'] ?? null) : null,
                'pozicija_radova_id' => $hasPrevKat ? ($prev['pozicija_radova_id'] ?? null) : null,
                'podpozicija_radova_id' => $hasPrevKat ? ($prev['podpozicija_radova_id'] ?? null) : null,
                'kat_label' => $inherit['kat_label'] ?? null,
                'grupa_radova' => $lista->grupaRadova
                    ? trim(($lista->grupaRadova->sifra ? $lista->grupaRadova->sifra.' ' : '').($lista->grupaRadova->naziv ?? ''))
                    : null,
                'izvor' => 'odobrena_ponuda',
            ];
        }

        $payloadRows = $this->matcher->enrich($payloadRows);

        $linked = 0;
        foreach ($payloadRows as $i => $row) {
            $action = $row['kat_match_action'] ?? 'propose';
            if (empty($row['grupa_radova_id'])) {
                $payloadRows[$i]['grupa_radova_id'] = $inherit['grupa_radova_id'] ?? null;
            }
            if ($action !== 'link') {
                if (empty($row['vrsta_radova_id']) && ! empty($inherit['vrsta_radova_id'])) {
                    $payloadRows[$i]['vrsta_radova_id'] = $inherit['vrsta_radova_id'];
                }
                if (empty($row['pozicija_radova_id']) && ! empty($inherit['pozicija_radova_id'])) {
                    $payloadRows[$i]['pozicija_radova_id'] = $inherit['pozicija_radova_id'];
                }
                if (empty($row['kat_label']) && ! empty($inherit['kat_label'])) {
                    $payloadRows[$i]['kat_label'] = $inherit['kat_label'];
                }
            }
            if (! empty($payloadRows[$i]['vrsta_radova_id']) || ! empty($payloadRows[$i]['pozicija_radova_id'])) {
                $linked++;
            }
        }

        $draft = $this->latestDraft($lista, $doc) ?? new PredmerPrepareDraft;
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
            $payload = is_array($row->row_payload) ? $row->row_payload : [];
            $payload['grupa_radova_id'] = $row->grupa_radova_id;
            $payload['vrsta_radova_id'] = $row->vrsta_radova_id;
            $payload['pozicija_radova_id'] = $row->pozicija_radova_id;
            $payload['podpozicija_radova_id'] = $row->podpozicija_radova_id;
            $row->row_payload = $payload;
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
     * Mapa šifra / POZ / opis → kategorije za GK uvoz.
     *
     * @return array<string, array<string, mixed>>
     */
    public function kategorijeByPredmerKey(ListaPonuda $lista, ?PonudaDokument $doc = null): array
    {
        $draft = $this->latestDraft($lista, $doc);
        if (! $draft) {
            return [];
        }

        $map = [];
        $rows = $draft->draftRows()->get();
        if ($rows->isEmpty()) {
            foreach ($draft->rows() as $row) {
                $this->indexRowKeys(
                    $map,
                    $row['sifra'] ?? null,
                    $row['pozicija_predmera'] ?? $row['redni_broj_pozicije'] ?? null,
                    $row['opis_aktivnosti'] ?? null,
                    $this->idsFrom($row)
                );
            }

            return $map;
        }

        foreach ($rows as $row) {
            $this->indexRowKeys(
                $map,
                $row->sifra,
                $row->pozicija_predmera,
                $row->opis_aktivnosti,
                $this->idsFrom([
                    'grupa_radova_id' => $row->grupa_radova_id,
                    'vrsta_radova_id' => $row->vrsta_radova_id,
                    'pozicija_radova_id' => $row->pozicija_radova_id,
                    'podpozicija_radova_id' => $row->podpozicija_radova_id,
                ])
            );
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
     * @param  array<string, array<string, mixed>>  $map
     * @param  array<string, mixed>  $ids
     */
    private function indexRowKeys(array &$map, mixed $sifra, mixed $poz, mixed $opis, array $ids): void
    {
        $s = mb_strtolower(trim((string) $sifra));
        $p = mb_strtolower(trim((string) $poz));
        $o = mb_strtolower(trim((string) $opis));
        if ($s !== '') {
            $map['s:'.$s] = $ids;
        }
        if ($p !== '' && $p !== $s) {
            $map['p:'.$p] = $ids;
        }
        if ($o !== '') {
            $map['o:'.$o] = $ids;
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $previous
     * @return array<string, mixed>|null
     */
    private function lookupPrevious(array $previous, ?string $sifra, ?string $poz, ?string $opis): ?array
    {
        $s = mb_strtolower(trim((string) $sifra));
        if ($s !== '' && isset($previous['s:'.$s])) {
            return $previous['s:'.$s];
        }
        $p = mb_strtolower(trim((string) $poz));
        if ($p !== '' && isset($previous['p:'.$p])) {
            return $previous['p:'.$p];
        }
        if ($p !== '' && isset($previous['s:'.$p])) {
            return $previous['s:'.$p];
        }
        $o = mb_strtolower(trim((string) $opis));
        if ($o !== '' && isset($previous['o:'.$o])) {
            return $previous['o:'.$o];
        }

        return null;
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
