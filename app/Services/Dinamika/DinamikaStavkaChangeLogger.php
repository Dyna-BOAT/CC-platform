<?php

namespace App\Services\Dinamika;

use App\Models\DinamikaIzvodjenja;
use App\Models\DinamikaStavkaChange;
use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PodpozicijaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use Carbon\Carbon;
use Illuminate\Support\Arr;

class DinamikaStavkaChangeLogger
{
    /** Polja koja pratimo za istoriju i prediktivnu analitiku. */
    public const TRACKED_ATTRIBUTES = [
        'sifra_ugovaranja',
        'wbs_kod',
        'sifra',
        'grupa_radova_id',
        'vrsta_radova_id',
        'pozicija_radova_id',
        'podpozicija_radova_id',
        'opis_radova',
        'napomene',
        'pocetak_ir',
        'kraj_ir',
        'trajanje',
        'prethodnici',
        'naslednici',
        'potpisivanje_ugovora',
        'realni_pocetak',
        'realni_kraj',
        'status_aktivnosti',
        'label',
        'akvizacioni_trosak',
        'planirana_vrednost_radova',
        'kolicina',
        'jedinica_mere',
        'dopunska_ponuda',
        'lokacija_na_objektu_opis',
        'lokacija_pin_x',
        'lokacija_pin_y',
        'plan_ugovaranja_id',
        'odobrena_lista_ponuda_id',
        'status_verzije',
        'verzija_br',
    ];

    public const FIELD_LABELS = [
        'sifra_ugovaranja' => 'Šifra ugovaranja',
        'wbs_kod' => 'WBS kod',
        'sifra' => 'Šifra',
        'grupa_radova_id' => 'Grupa radova',
        'vrsta_radova_id' => 'Vrsta radova',
        'pozicija_radova_id' => 'Pozicija radova',
        'podpozicija_radova_id' => 'Podpozicija',
        'opis_radova' => 'Opis radova',
        'napomene' => 'Napomene',
        'pocetak_ir' => 'Planirani početak',
        'kraj_ir' => 'Planirani kraj',
        'trajanje' => 'Trajanje',
        'prethodnici' => 'Prethodne aktivnosti',
        'naslednici' => 'Nasledne aktivnosti',
        'potpisivanje_ugovora' => 'Datum ugovaranja',
        'realni_pocetak' => 'Realni početak',
        'realni_kraj' => 'Realni kraj',
        'status_aktivnosti' => 'Status aktivnosti',
        'label' => 'Label (kritična / STOP)',
        'akvizacioni_trosak' => 'Direktni troškovi',
        'planirana_vrednost_radova' => 'Planirana vrednost',
        'kolicina' => 'Količina',
        'jedinica_mere' => 'Jedinica mere',
        'dopunska_ponuda' => 'Dopunska ponuda',
        'lokacija_na_objektu_opis' => 'Lokacija (opis)',
        'lokacija_pin_x' => 'Pin X',
        'lokacija_pin_y' => 'Pin Y',
        'plan_ugovaranja_id' => 'Stavka plana',
        'odobrena_lista_ponuda_id' => 'Odobrena lista ponuda',
        'status_verzije' => 'Status verzije',
        'verzija_br' => 'Verzija dinamike',
    ];

    /** Polja datuma koja ulaze u „pomeranje” na Ganttu / napomenu. */
    public const DATE_SHIFT_PLAN_FIELDS = ['pocetak_ir', 'kraj_ir'];

    public const DATE_SHIFT_REAL_FIELDS = ['realni_pocetak', 'realni_kraj'];

    /** Snapshot za vremenske serije / ML. */
    public const SNAPSHOT_ATTRIBUTES = [
        'pocetak_ir',
        'kraj_ir',
        'potpisivanje_ugovora',
        'realni_pocetak',
        'realni_kraj',
        'planirana_vrednost_radova',
        'kolicina',
        'status_aktivnosti',
        'label',
        'grupa_radova_id',
        'vrsta_radova_id',
        'pozicija_radova_id',
        'verzija_br',
        'dopunska_ponuda',
    ];

    public static function labelDisplay(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return match (strtolower(trim($value))) {
            'kriticna' => 'Kritična',
            'stop' => 'STOP',
            default => $value,
        };
    }

    public function log(
        DinamikaIzvodjenja $stavka,
        string $action,
        array $changes = [],
        ?int $userId = null,
        ?array $meta = null
    ): ?DinamikaStavkaChange {
        if ($action === 'updated' && $changes === []) {
            return null;
        }

        return DinamikaStavkaChange::create([
            'dinamika_izvodjenja_id' => $stavka->id,
            'project_id' => $stavka->project_id,
            'verzija_br' => $stavka->verzija_br,
            'action' => $action,
            'user_id' => $userId,
            'changes' => $changes,
            'snapshot' => $this->buildSnapshot($stavka),
            'meta' => $meta,
        ]);
    }

    public function logCreated(DinamikaIzvodjenja $stavka, string $action, ?int $userId): ?DinamikaStavkaChange
    {
        $changes = [];
        foreach (self::TRACKED_ATTRIBUTES as $attr) {
            $val = $stavka->getAttribute($attr);
            if ($this->valueIsEmpty($val)) {
                continue;
            }
            $changes[$attr] = [
                'old' => null,
                'new' => $this->serializeValue($attr, $val),
            ];
        }

        return $this->log($stavka, $action, $changes, $userId);
    }

    public function logUpdated(DinamikaIzvodjenja $stavka, array $beforeAttributes, ?int $userId): ?DinamikaStavkaChange
    {
        $changes = $this->diffAttributes($beforeAttributes, $stavka);

        return $this->log($stavka, 'updated', $changes, $userId);
    }

    /**
     * @param  array<string, mixed>  $before  atributi pre izmene (npr. $stavka->getAttributes())
     */
    public function diffAttributes(array $before, DinamikaIzvodjenja $after): array
    {
        $changes = [];
        foreach (self::TRACKED_ATTRIBUTES as $attr) {
            $oldRaw = Arr::get($before, $attr);
            $newRaw = $after->getAttribute($attr);
            if ($this->valuesEqual($attr, $oldRaw, $newRaw)) {
                continue;
            }
            $changes[$attr] = [
                'old' => $this->serializeValue($attr, $oldRaw),
                'new' => $this->serializeValue($attr, $newRaw),
            ];
        }

        return $changes;
    }

    public function captureAttributes(DinamikaIzvodjenja $stavka): array
    {
        return $stavka->only(self::TRACKED_ATTRIBUTES);
    }

    public function buildSnapshot(DinamikaIzvodjenja $stavka): array
    {
        $out = [];
        foreach (self::SNAPSHOT_ATTRIBUTES as $attr) {
            $out[$attr] = $this->serializeValue($attr, $stavka->getAttribute($attr));
        }

        return $out;
    }

    public function formatChangesForDisplay(array $changes): array
    {
        $rows = [];
        foreach ($changes as $field => $pair) {
            $rows[] = [
                'field' => $field,
                'label' => self::FIELD_LABELS[$field] ?? $field,
                'old' => $pair['old'] ?? null,
                'new' => $pair['new'] ?? null,
            ];
        }

        return $rows;
    }

    /**
     * Osnovni zapisi kada nema audit loga (stavke izmenjene pre uvođenja detaljnog praćenja).
     *
     * @return list<array<string, mixed>>
     */
    public function buildLegacyFallbackEntries(DinamikaIzvodjenja $stavka): array
    {
        $snapshot = $this->buildSnapshot($stavka);
        $entries = [];

        if ($stavka->created_at) {
            $entries[] = [
                'id' => null,
                'action' => 'created',
                'action_label' => 'Kreirana stavka',
                'user' => $stavka->user?->name,
                'at' => $stavka->created_at->format('d.m.Y H:i'),
                'at_iso' => $stavka->created_at->toIso8601String(),
                'verzija_br' => $stavka->verzija_br,
                'changes' => [],
                'snapshot' => $snapshot,
                'meta' => ['synthetic' => true, 'source' => 'created_at'],
            ];
        }

        $wasUpdated = $stavka->updated_at
            && $stavka->created_at
            && $stavka->updated_at->ne($stavka->created_at);

        if ($wasUpdated) {
            $entries[] = [
                'id' => null,
                'action' => 'updated',
                'action_label' => 'Poslednja izmena',
                'user' => $stavka->updatedBy?->name ?? $stavka->user?->name,
                'at' => $stavka->updated_at->format('d.m.Y H:i'),
                'at_iso' => $stavka->updated_at->toIso8601String(),
                'verzija_br' => $stavka->verzija_br,
                'changes' => [],
                'snapshot' => $snapshot,
                'meta' => ['synthetic' => true, 'source' => 'updated_at'],
            ];
        }

        if ($stavka->potvrdjena_verzija_at) {
            $entries[] = [
                'id' => null,
                'action' => 'version_confirmed',
                'action_label' => 'Potvrda verzije',
                'user' => $stavka->potvrdioUser?->name,
                'at' => $stavka->potvrdjena_verzija_at->format('d.m.Y H:i'),
                'at_iso' => $stavka->potvrdjena_verzija_at->toIso8601String(),
                'verzija_br' => $stavka->verzija_br,
                'changes' => [],
                'snapshot' => $snapshot,
                'meta' => ['synthetic' => true, 'source' => 'potvrdjena_verzija_at'],
            ];
        }

        usort($entries, static function (array $a, array $b): int {
            return strcmp($b['at_iso'] ?? '', $a['at_iso'] ?? '');
        });

        return $entries;
    }

    /**
     * Ako su planirani/realni datumi pomereni: sačuvaj prethodnu traku (pomereno_*)
     * i dopuni napomene jasnim redom „Pomeranje datuma: …”.
     *
     * @param  array<string, mixed>  $beforeAttributes  captureAttributes() pre izmene
     * @param  array<string, mixed>  $newValues  nova vrednost polja (request)
     * @return array<string, mixed>  atributi za merge u update/create
     */
    public function applyDateShiftTracking(
        DinamikaIzvodjenja $stavka,
        array $beforeAttributes,
        array $newValues,
        ?string $napomeneBase = null
    ): array {
        $out = [];
        $lines = [];

        $planChanged = false;
        foreach (self::DATE_SHIFT_PLAN_FIELDS as $field) {
            if (!array_key_exists($field, $newValues)) {
                continue;
            }
            if (!$this->valuesEqual($field, Arr::get($beforeAttributes, $field), $newValues[$field])) {
                $planChanged = true;
                $lines[] = $this->formatDateShiftLine($field, Arr::get($beforeAttributes, $field), $newValues[$field]);
            }
        }
        if ($planChanged) {
            $out['pomereno_pocetak_ir'] = $this->dateKey(Arr::get($beforeAttributes, 'pocetak_ir'));
            $out['pomereno_kraj_ir'] = $this->dateKey(Arr::get($beforeAttributes, 'kraj_ir'));
        }

        $realChanged = false;
        foreach (self::DATE_SHIFT_REAL_FIELDS as $field) {
            if (!array_key_exists($field, $newValues)) {
                continue;
            }
            if (!$this->valuesEqual($field, Arr::get($beforeAttributes, $field), $newValues[$field])) {
                $realChanged = true;
                $lines[] = $this->formatDateShiftLine($field, Arr::get($beforeAttributes, $field), $newValues[$field]);
            }
        }
        if ($realChanged) {
            $out['pomereno_realni_pocetak'] = $this->dateKey(Arr::get($beforeAttributes, 'realni_pocetak'));
            $out['pomereno_realni_kraj'] = $this->dateKey(Arr::get($beforeAttributes, 'realni_kraj'));
        }

        if ($lines === []) {
            return $out;
        }

        $base = $napomeneBase !== null
            ? (string) $napomeneBase
            : (string) ($stavka->napomene ?? '');
        $out['napomene'] = $this->appendDateShiftNotes($base, $lines);

        return $out;
    }

    /**
     * Za import / kopiju verzije: postavi pomereno_* i dopuni napomenu ako se datumi razlikuju od prethodnika.
     *
     * @return array<string, mixed>
     */
    public function applyDateShiftFromPrevious(
        ?DinamikaIzvodjenja $previous,
        array $newDates,
        ?string $napomeneBase = null
    ): array {
        if (!$previous) {
            return [];
        }

        $before = $this->captureAttributes($previous);

        return $this->applyDateShiftTracking($previous, $before, $newDates, $napomeneBase);
    }

    /**
     * Dopunska ponuda: realni_pocetak je sidro vremenske ose.
     *
     * Kada se na dopunskoj stavci postavi/promeni realni početak, planirani datumi
     * (pocetak_ir / kraj_ir) pomeraju se za isti Δ dana = realni_pocetak − stari planirani početak.
     * Trajanje (razmak početak–kraj) ostaje isto. Nasledne aktivnosti se kaskadiraju u kontroleru preko grafa zavisnosti.
     * Prethodne planirane vrednosti ide u pomereno_* preko applyDateShiftTracking.
     *
     * @param  array<string, mixed>  $beforeAttributes  captureAttributes() pre izmene
     * @param  array<string, mixed>  $newValues  request: realni_pocetak, pocetak_ir, kraj_ir, realni_kraj
     * @return array{pocetak_ir?: string, kraj_ir?: string, realni_kraj?: string}
     */
    public function applyDopunskaRealStartShift(
        bool $isDopunska,
        array $beforeAttributes,
        array $newValues
    ): array {
        if (!$isDopunska) {
            return [];
        }

        $newRealStart = $newValues['realni_pocetak'] ?? null;
        if ($newRealStart === null || $newRealStart === '') {
            return [];
        }

        $oldRealStart = Arr::get($beforeAttributes, 'realni_pocetak');
        if ($this->valuesEqual('realni_pocetak', $oldRealStart, $newRealStart)) {
            return [];
        }

        // Sidro: postojeći planirani početak (pre ove izmene), inače plan iz request-a
        $planStart = Arr::get($beforeAttributes, 'pocetak_ir');
        if ($planStart === null || $planStart === '') {
            $planStart = $newValues['pocetak_ir'] ?? null;
        }
        if ($planStart === null || $planStart === '') {
            // Nema šta da se pomeri — samo uskladi planirani početak sa realnim
            return ['pocetak_ir' => $this->dateKey($newRealStart)];
        }

        try {
            $planStartDt = Carbon::parse($planStart)->startOfDay();
            $realStartDt = Carbon::parse($newRealStart)->startOfDay();
        } catch (\Throwable) {
            return [];
        }

        // Δ dana: pozitivno ako realni kasni u odnosu na plan
        $deltaDays = (int) $planStartDt->diffInDays($realStartDt, false);
        if ($deltaDays === 0) {
            return [];
        }

        $out = [
            // Novi planirani početak = realni početak (sidro)
            'pocetak_ir' => $realStartDt->format('Y-m-d'),
        ];

        $planEnd = Arr::get($beforeAttributes, 'kraj_ir');
        if ($planEnd === null || $planEnd === '') {
            $planEnd = $newValues['kraj_ir'] ?? null;
        }
        if ($planEnd !== null && $planEnd !== '') {
            try {
                $out['kraj_ir'] = Carbon::parse($planEnd)->startOfDay()
                    ->addDays($deltaDays)
                    ->format('Y-m-d');
            } catch (\Throwable) {
                // ignore
            }
        }

        // Realni kraj: ako nije unet, ili postoji i korisnik ga nije menjao — pomeri za trajanje
        $oldRealEnd = Arr::get($beforeAttributes, 'realni_kraj');
        $reqRealEnd = $newValues['realni_kraj'] ?? null;
        $duration = $this->durationDays([
            'pocetak_ir' => $planStart,
            'kraj_ir' => $planEnd,
            'trajanje' => $newValues['trajanje'] ?? Arr::get($beforeAttributes, 'trajanje'),
        ]);
        if ($reqRealEnd === null || $reqRealEnd === '') {
            if ($duration !== null && $duration >= 0) {
                $out['realni_kraj'] = $realStartDt->copy()->addDays($duration)->format('Y-m-d');
            }
        } elseif ($oldRealEnd !== null && $oldRealEnd !== ''
            && $this->valuesEqual('realni_kraj', $oldRealEnd, $reqRealEnd)) {
            try {
                $out['realni_kraj'] = Carbon::parse($oldRealEnd)->startOfDay()
                    ->addDays($deltaDays)
                    ->format('Y-m-d');
            } catch (\Throwable) {
                // ignore
            }
        }

        return $out;
    }

    /**
     * Ako je unet realni početak, a realni kraj nije, popuni kraj = početak + trajanje (dani).
     * Trajanje: razmak planiranih datuma, inače broj iz polja „trajanje”.
     */
    public function inferRealEndFromDuration(
        mixed $realStart,
        mixed $realEnd,
        array $planContext
    ): ?string {
        if ($this->dateKey($realEnd) !== null) {
            return $this->dateKey($realEnd);
        }
        $start = $this->dateKey($realStart);
        if ($start === null) {
            return null;
        }
        $days = $this->durationDays($planContext);
        if ($days === null || $days < 0) {
            return null;
        }

        return Carbon::parse($start)->startOfDay()->addDays($days)->toDateString();
    }

    /**
     * @param  array<string, mixed>  $planContext  pocetak_ir, kraj_ir, trajanje
     */
    public function durationDays(array $planContext): ?int
    {
        $start = $this->dateKey($planContext['pocetak_ir'] ?? null);
        $end = $this->dateKey($planContext['kraj_ir'] ?? null);
        if ($start !== null && $end !== null) {
            try {
                return (int) Carbon::parse($start)->startOfDay()
                    ->diffInDays(Carbon::parse($end)->startOfDay());
            } catch (\Throwable) {
            }
        }

        return self::parseTrajanjeDays($planContext['trajanje'] ?? null);
    }

    public static function parseTrajanjeDays(mixed $text): ?int
    {
        $text = trim((string) $text);
        if ($text === '' || ! preg_match('/(\d+)/', $text, $m)) {
            return null;
        }

        return (int) $m[1];
    }

    /**
     * @param  list<string>  $lines
     */
    public function appendDateShiftNotes(string $napomene, array $lines): string
    {
        $lines = array_values(array_filter(array_map('trim', $lines)));
        if ($lines === []) {
            return $napomene;
        }

        $existing = trim($napomene);
        $toAdd = [];
        foreach ($lines as $line) {
            if ($existing !== '' && str_contains($existing, $line)) {
                continue;
            }
            $toAdd[] = $line;
        }
        if ($toAdd === []) {
            return $napomene;
        }

        $block = implode("\n", $toAdd);

        return $existing === '' ? $block : ($existing . "\n" . $block);
    }

    public function formatDateShiftLine(string $field, mixed $old, mixed $new): string
    {
        $label = self::FIELD_LABELS[$field] ?? $field;

        return 'Pomeranje datuma: ' . $label . ' '
            . $this->formatDateSr($old) . ' → ' . $this->formatDateSr($new);
    }

    public function formatDateSr(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        try {
            return Carbon::parse($value)->format('d.m.Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    private function valuesEqual(string $attr, mixed $old, mixed $new): bool
    {
        if (in_array($attr, ['pocetak_ir', 'kraj_ir', 'potpisivanje_ugovora', 'realni_pocetak', 'realni_kraj'], true)) {
            return $this->dateKey($old) === $this->dateKey($new);
        }

        if (in_array($attr, ['planirana_vrednost_radova', 'kolicina', 'lokacija_pin_x', 'lokacija_pin_y'], true)) {
            return round((float) ($old ?? 0), 4) === round((float) ($new ?? 0), 4);
        }

        if ($attr === 'dopunska_ponuda') {
            return (bool) $old === (bool) $new;
        }

        if (in_array($attr, ['grupa_radova_id', 'vrsta_radova_id', 'pozicija_radova_id', 'podpozicija_radova_id', 'plan_ugovaranja_id', 'odobrena_lista_ponuda_id'], true)) {
            return (int) ($old ?? 0) === (int) ($new ?? 0);
        }

        return (string) ($old ?? '') === (string) ($new ?? '');
    }

    private function dateKey(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    private function serializeValue(string $attr, mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (in_array($attr, ['pocetak_ir', 'kraj_ir', 'potpisivanje_ugovora', 'realni_pocetak', 'realni_kraj'], true)) {
            try {
                return Carbon::parse($value)->format('Y-m-d');
            } catch (\Throwable) {
                return (string) $value;
            }
        }

        if ($attr === 'dopunska_ponuda' || $attr === 'akvizacioni_trosak') {
            return (bool) $value;
        }

        if ($attr === 'label') {
            return self::labelDisplay(is_string($value) ? $value : (string) $value);
        }

        if (in_array($attr, ['grupa_radova_id', 'vrsta_radova_id', 'pozicija_radova_id', 'podpozicija_radova_id'], true)) {
            return [
                'id' => (int) $value,
                'label' => $this->resolveCategoryLabel($attr, (int) $value),
            ];
        }

        if (in_array($attr, ['planirana_vrednost_radova', 'kolicina', 'lokacija_pin_x', 'lokacija_pin_y'], true)) {
            return is_numeric($value) ? (float) $value : $value;
        }

        return $value;
    }

    private function resolveCategoryLabel(string $attr, int $id): string
    {
        if ($id <= 0) {
            return '—';
        }

        return match ($attr) {
            'grupa_radova_id' => optional(GrupaRadova::find($id))->naziv ?? ('#' . $id),
            'vrsta_radova_id' => optional(VrstaRadova::find($id))->naziv ?? ('#' . $id),
            'pozicija_radova_id' => optional(PozicijaRadova::find($id))->naziv ?? ('#' . $id),
            'podpozicija_radova_id' => optional(PodpozicijaRadova::find($id))->naziv ?? ('#' . $id),
            default => '#' . $id,
        };
    }

    private function valueIsEmpty(mixed $value): bool
    {
        return $value === null || $value === '' || $value === false;
    }
}
