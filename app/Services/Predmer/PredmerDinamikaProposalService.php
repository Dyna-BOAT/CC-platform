<?php

namespace App\Services\Predmer;

use App\Models\DinamikaIzvodjenja;
use App\Models\PredmerPrepareDraft;
use App\Models\Project;
use App\Services\Dinamika\DinamikaDependencyParser;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PredmerDinamikaProposalService
{
    public function __construct(
        private readonly PredmerDinamikaMatcher $matcher,
        private readonly PredmerKategorijaMatcher $kategorijaMatcher,
    ) {}

    /**
     * Build match-enriched stavka rows from draft payload.
     *
     * @return list<array<string, mixed>>
     */
    public function matchedRows(PredmerPrepareDraft $draft): array
    {
        // Prvo kategorija (šifarnik), pa dinamika — match po grupi/vrsti/poziciji koristi dodeljene ID-eve.
        $rows = $this->kategorijaMatcher->enrich($draft->rows());
        $rows = $this->matcher->enrich($draft->project, $rows);
        foreach ($rows as &$row) {
            PredmerAiEnrichmentSupport::applyBaseFields($row);
        }
        unset($row);

        return $rows;
    }

    /**
     * Create a new draft dinamika verzija from selected draft rows.
     *
     * @param  list<int>  $selectedIdx  _idx values from matched rows
     * @return array{verzija_br:int, created:int, linked:int, skipped:int}
     */
    public function propose(PredmerPrepareDraft $draft, array $selectedIdx, array $rowOverrides = []): array
    {
        $project = $draft->project;
        $project->loadMissing('tender');
        // projects.tender_id može sadržati stari ID nakon brisanja tendera.
        // U dinamiku upisujemo vezu samo ako povezani tender zaista postoji.
        $validTenderId = $project->tender?->id;
        $matched = $this->matchedRows($draft);
        $byIdx = [];
        foreach ($matched as $row) {
            $byIdx[(int) ($row['_idx'] ?? -1)] = $row;
        }

        $selected = [];
        foreach ($selectedIdx as $idx) {
            $idx = (int) $idx;
            if (! isset($byIdx[$idx])) {
                continue;
            }
            $row = $byIdx[$idx];
            $override = (isset($rowOverrides[$idx]) && is_array($rowOverrides[$idx]))
                ? $rowOverrides[$idx]
                : [];
            if ($override !== []) {
                $row = $this->mergeOverrideKeepingCategoryMatch($row, $override);
            }
            $selected[] = $row;
        }

        if ($selected === []) {
            throw new \RuntimeException('Nije izabrana nijedna stavka za predlog dinamike.');
        }

        $latest = (int) (DinamikaIzvodjenja::where('project_id', $project->id)->max('verzija_br') ?? 0);
        $selected = $this->assignConnectors($selected, (int) $project->id, $latest);
        $newVerzija = $latest + 1;
        $userId = Auth::id();
        $now = now();
        $hasTip = Schema::hasColumn('dinamika_izvodjenjas', 'tip_angazovanja');
        $hasWbs = Schema::hasColumn('dinamika_izvodjenjas', 'wbs_kod');
        $hasSourceSheet = Schema::hasColumn('dinamika_izvodjenjas', 'predmer_source_sheet');
        $hasDraftId = Schema::hasColumn('dinamika_izvodjenjas', 'predmer_prepare_draft_id');

        $created = 0;
        $linked = 0;
        $skipped = 0;
        $insertRows = [];
        $linkUpdates = [];

        foreach ($selected as $row) {
            $action = (string) ($row['match_action'] ?? 'create');
            if ($action === 'skip') {
                $skipped++;
                continue;
            }

            if ($action === 'link' && ! empty($row['match_dinamika_id'])) {
                $linked++;
                $update = $this->linkUpdatePayload($row, $draft, $hasTip, $hasSourceSheet, $hasDraftId);
                $update = $this->mergeConnectorFields($update, $row);
                if ($update !== []) {
                    $linkUpdates[(int) $row['match_dinamika_id']] = $update;
                }
                continue;
            }

            $opis = trim((string) ($row['opis_aktivnosti'] ?? ''));
            if ($opis === '') {
                $skipped++;
                continue;
            }
            // Dozvoli duge predmer opise (kolona je TEXT posle migracije); fallback truncate ako schema još nije ažurirana.
            $opis = mb_substr($opis, 0, 65000);

            $sifra = trim((string) ($row['sifra'] ?? $row['redni_broj_pozicije'] ?? ''));
            if ($sifra === '') {
                $sifra = 'P'.((int) ($row['_idx'] ?? 0) + 1);
            }

            $jm = trim((string) ($row['jedinica_mere'] ?? ''));
            $kolRaw = $row['kolicina_final'] ?? $row['kolicina'] ?? null;
            $kolicina = null;
            if ($kolRaw !== null && $kolRaw !== '') {
                if (is_numeric($kolRaw)) {
                    $kolicina = (float) $kolRaw;
                } elseif (is_string($kolRaw)) {
                    $tmp = str_replace([' ', "\xc2\xa0"], '', $kolRaw);
                    $tmp = str_replace(',', '.', $tmp);
                    $kolicina = is_numeric($tmp) ? (float) $tmp : null;
                }
            }

            $napomena = PredmerAiEnrichmentSupport::resolveNapomenaForDinamika($row);

            $grupaRadovaId = $row['grupa_radova_id'] ?? null;
            $vrstaRadovaId = $row['vrsta_radova_id'] ?? null;
            $pozicijaRadovaId = $row['pozicija_radova_id'] ?? null;
            $podpozicijaRadovaId = $row['podpozicija_radova_id'] ?? null;
            $sheet = trim((string) ($row['source_sheet'] ?? ''));

            $base = [
                'project_id' => $project->id,
                'tender_id' => $validTenderId,
                'user_id' => $userId,
                'updated_by' => $userId,
                'sifra' => mb_substr($sifra, 0, 100),
                'sifra_ugovaranja' => mb_substr($sifra, 0, 100),
                'pozicija_predmera' => isset($row['pozicija_predmera']) || isset($row['redni_broj_pozicije'])
                    ? mb_substr((string) ($row['pozicija_predmera'] ?? $row['redni_broj_pozicije']), 0, 100)
                    : null,
                'grupa_radova_id' => $grupaRadovaId,
                'vrsta_radova_id' => $vrstaRadovaId,
                'pozicija_radova_id' => $pozicijaRadovaId,
                'podpozicija_radova_id' => $podpozicijaRadovaId,
                'opis_radova' => $opis,
                'jedinica_mere' => $jm !== '' ? mb_substr($jm, 0, 50) : null,
                'kolicina' => $kolicina,
                'planirana_vrednost_radova' => is_numeric($row['cena'] ?? null) ? (float) $row['cena'] : null,
                'vrednost_radova_izlazna_ponuda' => is_numeric($row['vrednost_izlazna_ponuda'] ?? null)
                    ? (float) $row['vrednost_izlazna_ponuda']
                    : null,
                'pocetak_ir' => $row['pocetak_ir'] ?? $row['planirani_pocetak'] ?? null,
                'kraj_ir' => $row['kraj_ir'] ?? $row['planirani_kraj'] ?? null,
                'status_aktivnosti' => 'planirano',
                'verzija_br' => $newVerzija,
                'status_verzije' => 'draft',
                'tip_verzije' => 'manual',
                'copied_from_id' => null,
                'is_changed' => false,
                'napomene' => $napomena,
                'created_at' => $now,
                'updated_at' => $now,
            ];
            if ($hasSourceSheet && $sheet !== '') {
                $base['predmer_source_sheet'] = mb_substr($sheet, 0, 191);
            }
            if ($hasDraftId) {
                $base['predmer_prepare_draft_id'] = (int) $draft->id;
            }
            if ($hasTip) {
                $base['tip_angazovanja'] = $row['tip_angazovanja'] ?? 'radimaterijal';
            }
            if ($hasWbs) {
                $base['wbs_kod'] = null;
            }
            $base = $this->mergeConnectorFields($base, $row);

            $insertRows[] = $base;
            $created++;
        }

        DB::transaction(function () use (
            $insertRows,
            $linkUpdates,
            $draft,
            $project,
            $latest,
            $newVerzija,
            $created,
            $userId,
            $now
        ) {
            $idMap = [];
            if ($latest > 0) {
                $idMap = $this->copyVersion($project->id, $latest, $newVerzija, $userId, $now);
            }

            foreach ($linkUpdates as $oldId => $update) {
                $targetId = $idMap[$oldId] ?? $oldId;
                $update['is_changed'] = true;
                $update['updated_at'] = $now;
                $update['updated_by'] = $userId;
                DinamikaIzvodjenja::where('id', $targetId)->update($update);
            }

            foreach (array_chunk($insertRows, 200) as $chunk) {
                DinamikaIzvodjenja::insert($chunk);
            }
            $draft->status = 'proposed';
            $draft->dinamika_verzija_br = $newVerzija;
            $meta = $draft->payload['meta'] ?? [];
            $meta['proposed_at'] = now()->toIso8601String();
            $meta['proposed_created'] = $created;
            $meta['proposed_copied_from'] = $latest > 0 ? $latest : null;
            $payload = $draft->payload;
            $payload['meta'] = $meta;
            $draft->payload = $payload;
            $draft->save();
        });

        return [
            'verzija_br' => $newVerzija,
            'created' => $created,
            'linked' => $linked,
            'skipped' => $skipped,
        ];
    }

    /**
     * Stable msp_id per stavka in the new version, and predecessor/successor
     * text that points at those ids so Microsoft Project can keep the same connectors.
     *
     * @param  list<array<string, mixed>>  $selected
     * @return list<array<string, mixed>>
     */
    private function assignConnectors(array $selected, int $projectId, int $latestVerzija): array
    {
        if (! Schema::hasColumn('dinamika_izvodjenjas', 'msp_id')) {
            return $selected;
        }

        $hasPred = Schema::hasColumn('dinamika_izvodjenjas', 'prethodnici');
        $hasSucc = Schema::hasColumn('dinamika_izvodjenjas', 'naslednici');

        $used = [];
        if ($latestVerzija > 0) {
            $existing = DinamikaIzvodjenja::query()
                ->where('project_id', $projectId)
                ->where('verzija_br', $latestVerzija)
                ->pluck('msp_id');
            foreach ($existing as $id) {
                $id = (int) $id;
                if ($id > 0) {
                    $used[$id] = true;
                }
            }
        }
        $seq = $used === [] ? 1 : (max(array_keys($used)) + 1);
        $nextId = function () use (&$seq, &$used): int {
            while (isset($used[$seq])) {
                $seq++;
            }
            $id = $seq;
            $used[$id] = true;
            $seq++;

            return $id;
        };

        $linkIds = [];
        foreach ($selected as $row) {
            if (($row['match_action'] ?? '') === 'link' && ! empty($row['match_dinamika_id'])) {
                $linkIds[] = (int) $row['match_dinamika_id'];
            }
        }
        $linkColumns = ['id', 'msp_id'];
        if ($hasPred) {
            $linkColumns[] = 'prethodnici';
        }
        if ($hasSucc) {
            $linkColumns[] = 'naslednici';
        }
        $linkRows = $linkIds === []
            ? collect()
            : DinamikaIzvodjenja::query()
                ->whereIn('id', array_values(array_unique($linkIds)))
                ->get($linkColumns)
                ->keyBy('id');

        $idxToMsp = [];
        foreach ($selected as &$row) {
            if (! $this->rowWillBeWritten($row)) {
                continue;
            }
            $idx = (int) ($row['_idx'] ?? -1);
            $action = (string) ($row['match_action'] ?? 'create');
            if ($action === 'link' && ! empty($row['match_dinamika_id'])) {
                $linkedRow = $linkRows->get((int) $row['match_dinamika_id']);
                $msp = (int) ($linkedRow->msp_id ?? 0);
                if ($msp <= 0) {
                    $msp = $nextId();
                    $row['_assign_msp'] = true;
                }
                $row['msp_id'] = $msp;
                $idxToMsp[$idx] = $msp;
                continue;
            }
            $row['msp_id'] = $nextId();
            $row['_assign_msp'] = true;
            $idxToMsp[$idx] = $row['msp_id'];
        }
        unset($row);

        $pred = [];
        $succ = [];
        foreach ($selected as $row) {
            $idx = (int) ($row['_idx'] ?? -1);
            if (! isset($idxToMsp[$idx])) {
                continue;
            }
            foreach ($this->vezaIdxList($row['veza_prethodnik'] ?? '') as $targetIdx) {
                if ($targetIdx === $idx || ! isset($idxToMsp[$targetIdx])) {
                    continue;
                }
                $pred[$idx][$idxToMsp[$targetIdx]] = $idxToMsp[$targetIdx];
                $succ[$targetIdx][$idxToMsp[$idx]] = $idxToMsp[$idx];
            }
            foreach ($this->vezaIdxList($row['veza_naslednik'] ?? '') as $targetIdx) {
                if ($targetIdx === $idx || ! isset($idxToMsp[$targetIdx])) {
                    continue;
                }
                $succ[$idx][$idxToMsp[$targetIdx]] = $idxToMsp[$targetIdx];
                $pred[$targetIdx][$idxToMsp[$idx]] = $idxToMsp[$idx];
            }
        }

        foreach ($selected as &$row) {
            $idx = (int) ($row['_idx'] ?? -1);
            if (! isset($idxToMsp[$idx])) {
                continue;
            }
            $existingPred = '';
            $existingSucc = '';
            if (($row['match_action'] ?? '') === 'link' && ! empty($row['match_dinamika_id'])) {
                $linkedRow = $linkRows->get((int) $row['match_dinamika_id']);
                $existingPred = (string) ($linkedRow->prethodnici ?? '');
                $existingSucc = (string) ($linkedRow->naslednici ?? '');
            }
            if ($hasPred && ! empty($pred[$idx])) {
                $tokens = DinamikaDependencyParser::parse($existingPred);
                foreach ($pred[$idx] as $msp) {
                    $tokens[] = ['msp_id' => (int) $msp, 'type' => 'FS', 'lag_days' => 0];
                }
                $row['prethodnici'] = DinamikaDependencyParser::formatList($tokens);
                $row['_write_prethodnici'] = true;
            }
            if ($hasSucc && ! empty($succ[$idx])) {
                $tokens = DinamikaDependencyParser::parse($existingSucc);
                foreach ($succ[$idx] as $msp) {
                    $tokens[] = ['msp_id' => (int) $msp, 'type' => 'FS', 'lag_days' => 0];
                }
                $row['naslednici'] = DinamikaDependencyParser::formatList($tokens);
                $row['_write_naslednici'] = true;
            }
        }
        unset($row);

        return $selected;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private function rowWillBeWritten(array $row): bool
    {
        $action = (string) ($row['match_action'] ?? 'create');
        if ($action === 'skip') {
            return false;
        }
        if ($action === 'link' && ! empty($row['match_dinamika_id'])) {
            return true;
        }

        return trim((string) ($row['opis_aktivnosti'] ?? '')) !== '';
    }

    /**
     * @return list<int>
     */
    private function vezaIdxList(mixed $raw): array
    {
        $parts = preg_split('/[,;]+/', trim((string) $raw)) ?: [];
        $out = [];
        foreach ($parts as $part) {
            $part = trim((string) $part);
            if ($part === '' || ! ctype_digit($part)) {
                continue;
            }
            $out[(int) $part] = (int) $part;
        }

        return array_values($out);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function mergeConnectorFields(array $payload, array $row): array
    {
        if (! empty($row['_assign_msp'])) {
            $payload['msp_id'] = (int) $row['msp_id'];
        }
        if (! empty($row['_write_prethodnici'])) {
            $payload['prethodnici'] = $row['prethodnici'];
        }
        if (! empty($row['_write_naslednici'])) {
            $payload['naslednici'] = $row['naslednici'];
        }

        return $payload;
    }

    /**
     * Form „kreiraj” bez izabranog match-a ne sme da pregazi jak match po kategoriji.
     * Ako korisnik namerno ostavi kreiranje uz postojeći match u padajućoj listi, ID ostaje i poštuje se create.
     *
     * @param  array<string, mixed>  $matched
     * @param  array<string, mixed>  $override
     * @return array<string, mixed>
     */
    private function mergeOverrideKeepingCategoryMatch(array $matched, array $override): array
    {
        $row = array_merge($matched, $override);
        $formAction = (string) ($override['match_action'] ?? '');
        $formMatchId = (int) ($override['match_dinamika_id'] ?? 0);
        $matchedAction = (string) ($matched['match_action'] ?? '');
        $matchedId = (int) ($matched['match_dinamika_id'] ?? 0);

        if ($formAction === 'create' && $formMatchId <= 0 && $matchedAction === 'link' && $matchedId > 0) {
            $row['match_action'] = 'link';
            $row['match_dinamika_id'] = $matchedId;
            $row['match_label'] = $matched['match_label'] ?? $row['match_label'] ?? null;
            $row['match_score'] = $matched['match_score'] ?? $row['match_score'] ?? 0;
        }

        return $row;
    }

    /**
     * @return array<string, mixed>
     */
    private function linkUpdatePayload(
        array $row,
        PredmerPrepareDraft $draft,
        bool $hasTip,
        bool $hasSourceSheet,
        bool $hasDraftId
    ): array {
        $update = [];
        if ($hasTip && ! empty($row['tip_angazovanja'])) {
            $update['tip_angazovanja'] = $row['tip_angazovanja'];
        }
        $jm = trim((string) ($row['jedinica_mere'] ?? ''));
        if ($jm !== '') {
            $update['jedinica_mere'] = $jm;
        }
        $kol = $row['kolicina_final'] ?? $row['kolicina'] ?? null;
        if ($kol !== null && $kol !== '') {
            $update['kolicina'] = is_numeric($kol) ? (float) $kol : null;
        }
        $opisLink = trim((string) ($row['opis_aktivnosti'] ?? ''));
        if ($opisLink !== '') {
            $update['opis_radova'] = mb_substr($opisLink, 0, 65000);
        }
        $napLink = PredmerAiEnrichmentSupport::resolveNapomenaForDinamika($row);
        if ($napLink !== null) {
            $update['napomene'] = $napLink;
        }
        $sheet = trim((string) ($row['source_sheet'] ?? ''));
        if ($hasSourceSheet && $sheet !== '') {
            $update['predmer_source_sheet'] = mb_substr($sheet, 0, 191);
        }
        if ($hasDraftId) {
            $update['predmer_prepare_draft_id'] = (int) $draft->id;
        }
        foreach (['grupa_radova_id', 'vrsta_radova_id', 'pozicija_radova_id', 'podpozicija_radova_id'] as $catKey) {
            if (! empty($row[$catKey])) {
                $update[$catKey] = (int) $row[$catKey];
            }
        }

        return $update;
    }

    /**
     * @return array<int, int> oldId => newId
     */
    private function copyVersion(int $projectId, int $fromVerzija, int $toVerzija, ?int $userId, $now): array
    {
        $stavke = DinamikaIzvodjenja::query()
            ->where('project_id', $projectId)
            ->where('verzija_br', $fromVerzija)
            ->get();

        $skip = ['id', 'created_at', 'updated_at', 'potvrdjena_verzija_at', 'potvrdio_user_id'];
        $idMap = [];

        foreach ($stavke as $stavka) {
            $attrs = $stavka->getAttributes();
            foreach ($skip as $key) {
                unset($attrs[$key]);
            }
            $fillable = array_flip(array_merge((new DinamikaIzvodjenja)->getFillable(), ['created_at', 'updated_at']));
            $attrs = array_intersect_key($attrs, $fillable);
            $attrs['verzija_br'] = $toVerzija;
            $attrs['status_verzije'] = 'draft';
            $attrs['tip_verzije'] = 'manual';
            $attrs['copied_from_id'] = $stavka->id;
            $attrs['is_changed'] = 0;
            $attrs['user_id'] = $userId;
            $attrs['updated_by'] = $userId;
            $attrs['created_at'] = $now->toDateTimeString();
            $attrs['updated_at'] = $now->toDateTimeString();

            $copyId = (int) DinamikaIzvodjenja::query()->insertGetId($attrs);
            $idMap[(int) $stavka->id] = $copyId;
        }

        return $idMap;
    }
}
