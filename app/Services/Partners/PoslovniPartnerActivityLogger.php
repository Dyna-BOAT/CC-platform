<?php

namespace App\Services\Partners;

use App\Models\KontaktOsoba;
use App\Models\PoslovniPartner;
use App\Models\PoslovniPartnerActivity;
use App\Support\PoslovniPartnerTaxonomy;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class PoslovniPartnerActivityLogger
{
    public const ACTION_LABELS = [
        'kreiran' => 'Partner kreiran',
        'izmenjen' => 'Partner izmenjen',
        'kontakt_dodat' => 'Kontakt dodat',
        'kontakt_izmenjen' => 'Kontakt izmenjen',
        'import' => 'Uvezeno iz Excel-a',
    ];

    public const TRACKED_FIELDS = [
        'naziv',
        'email',
        'website',
        'pib',
        'identifikacioni_broj',
        'mesto',
        'drzava',
        'tip',
        'tip_partnera',
        'delatnost',
        'primarna_delatnost',
        'partner_status',
        'partner_status_komentar',
        'prihod_2025',
        'broj_zaposlenih',
        'subcategory_id',
        'broj_dana_placanja',
        'datum_placanja',
        'kadrovski_potencijal',
        'inostranstvo',
        'fleksibilnost_placanja',
    ];

    public const FIELD_LABELS = [
        'naziv' => 'Naziv',
        'email' => 'Email',
        'website' => 'Website',
        'pib' => 'PIB',
        'identifikacioni_broj' => 'Identifikacioni broj',
        'mesto' => 'Mesto',
        'drzava' => 'Država',
        'tip' => 'Uloga',
        'tip_partnera' => 'Tip partnera',
        'delatnost' => 'Delatnost',
        'primarna_delatnost' => 'Primarna delatnost',
        'partner_status' => 'Status',
        'partner_status_komentar' => 'Komentar (status)',
        'prihod_2025' => 'Prihod (2025)',
        'broj_zaposlenih' => 'Broj zaposlenih',
        'subcategory_id' => 'Potkategorija',
        'broj_dana_placanja' => 'Broj dana plaćanja',
        'datum_placanja' => 'Datum plaćanja',
        'kadrovski_potencijal' => 'Kadrovski potencijal',
        'inostranstvo' => 'Inostranstvo',
        'fleksibilnost_placanja' => 'Fleksibilnost plaćanja',
        'ime' => 'Ime kontakta',
        'telefon' => 'Telefon',
        'pozicija' => 'Pozicija',
        'inactive' => 'Nije aktivan',
    ];

    public const RESEARCH_FIELDS = ['prihod_2025', 'broj_zaposlenih'];

    public function tableReady(): bool
    {
        return Schema::hasTable('poslovni_partner_activities');
    }

    public function log(
        PoslovniPartner $partner,
        string $action,
        ?string $comment = null,
        array $meta = [],
        ?int $kontaktId = null,
        ?int $userId = null
    ): void {
        if (! $this->tableReady()) {
            return;
        }

        try {
            PoslovniPartnerActivity::create([
                'poslovni_partner_id' => $partner->id,
                'kontakt_osoba_id' => $kontaktId,
                'user_id' => $userId ?? Auth::id(),
                'action' => $action,
                'comment' => $comment !== null && trim($comment) !== '' ? trim($comment) : null,
                'meta' => $meta === [] ? null : $meta,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Partner activity log failed', [
                'partner_id' => $partner->id,
                'action' => $action,
                'error' => $e->getMessage(),
            ]);
        }
    }

    public function logCreated(PoslovniPartner $partner): void
    {
        $this->log($partner, 'kreiran', null, [
            'snapshot' => $this->partnerSnapshot($partner),
        ]);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function logUpdated(PoslovniPartner $partner, array $before, array $after): void
    {
        $changes = $this->diffAttributes($before, $after);
        if ($changes === []) {
            return;
        }

        $this->log($partner, 'izmenjen', null, ['changes' => $changes]);
    }

    public function logKontaktCreated(PoslovniPartner $partner, KontaktOsoba $kontakt): void
    {
        $this->log($partner, 'kontakt_dodat', null, [
            'kontakt' => $this->kontaktSnapshot($kontakt),
        ], $kontakt->id);
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    public function logKontaktUpdated(PoslovniPartner $partner, KontaktOsoba $kontakt, array $before, array $after): void
    {
        $changes = $this->diffAttributes($before, $after, ['ime', 'email', 'telefon', 'pozicija', 'inactive']);
        if ($changes === []) {
            return;
        }

        $this->log($partner, 'kontakt_izmenjen', null, [
            'kontakt_ime' => $kontakt->ime,
            'changes' => $changes,
        ], $kontakt->id);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function entriesForPartner(PoslovniPartner $partner, bool $includeResearchFields = false): array
    {
        if (! $this->tableReady()) {
            return $this->legacyEntries($partner);
        }

        $rows = PoslovniPartnerActivity::query()
            ->where('poslovni_partner_id', $partner->id)
            ->with(['user', 'kontakt'])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(300)
            ->get();

        if ($rows->isEmpty()) {
            return $this->legacyEntries($partner);
        }

        return $rows
            ->map(fn (PoslovniPartnerActivity $row) => $this->formatEntry($row, $includeResearchFields))
            ->values()
            ->all();
    }

    public function partnerSnapshot(PoslovniPartner $partner): array
    {
        $data = [];
        foreach (self::TRACKED_FIELDS as $field) {
            $data[$field] = $partner->getAttribute($field);
        }

        return $data;
    }

    public function kontaktSnapshot(KontaktOsoba $kontakt): array
    {
        return [
            'ime' => $kontakt->ime,
            'email' => $kontakt->email,
            'telefon' => $kontakt->telefon,
            'pozicija' => $kontakt->pozicija,
            'inactive' => (bool) ($kontakt->inactive ?? false),
        ];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @param  list<string>|null  $fields
     * @return list<array{field:string,label:string,old:mixed,new:mixed,old_display:string,new_display:string}>
     */
    public function diffAttributes(array $before, array $after, ?array $fields = null): array
    {
        $fields ??= self::TRACKED_FIELDS;
        $changes = [];

        foreach ($fields as $field) {
            $old = $before[$field] ?? null;
            $new = $after[$field] ?? null;
            if ($this->valuesEqual($old, $new)) {
                continue;
            }

            $label = self::FIELD_LABELS[$field] ?? $field;
            if ($field === 'pib') {
                $label = PoslovniPartner::poreznaOznaka((string) ($after['drzava'] ?? $before['drzava'] ?? ''));
            }

            $changes[] = [
                'field' => $field,
                'label' => $label,
                'old' => $old,
                'new' => $new,
                'old_display' => $this->displayValue($field, $old),
                'new_display' => $this->displayValue($field, $new),
            ];
        }

        return $changes;
    }

    private function valuesEqual(mixed $a, mixed $b): bool
    {
        if (is_array($a) || is_array($b)) {
            $na = PoslovniPartnerTaxonomy::normalizeList(is_array($a) || is_string($a) ? $a : null);
            $nb = PoslovniPartnerTaxonomy::normalizeList(is_array($b) || is_string($b) ? $b : null);
            sort($na);
            sort($nb);

            return $na === $nb;
        }

        $sa = $a === null ? '' : trim((string) $a);
        $sb = $b === null ? '' : trim((string) $b);

        return $sa === $sb;
    }

    private function displayValue(string $field, mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        return match ($field) {
            'tip' => PoslovniPartner::tipLabel(is_string($value) ? $value : null),
            'tip_partnera' => PoslovniPartnerTaxonomy::tipPartneraLabels(
                is_array($value) || is_string($value) ? $value : null
            ),
            'delatnost' => PoslovniPartnerTaxonomy::delatnostLabels(
                is_array($value) || is_string($value) ? $value : null
            ),
            'partner_status' => match ((string) $value) {
                'proveriti_bilanse' => 'Proveriti bilanse',
                'aktivan' => 'Aktivan',
                'potencijalni_partner' => 'Potencijalni partner',
                'nije_za_saradnju' => 'Nije za saradnju',
                default => (string) $value,
            },
            'inactive' => ((bool) $value) ? 'Da' : 'Ne',
            'prihod_2025' => number_format((float) $value, 2, ',', '.'),
            default => is_array($value)
                ? implode(', ', array_map(static fn ($v) => (string) $v, $value))
                : (string) $value,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function formatEntry(PoslovniPartnerActivity $row, bool $includeResearchFields): array
    {
        $meta = $row->meta ?? [];
        $changes = [];
        foreach (($meta['changes'] ?? []) as $change) {
            $field = (string) ($change['field'] ?? '');
            if (! $includeResearchFields && in_array($field, self::RESEARCH_FIELDS, true)) {
                continue;
            }
            $changes[] = $change;
        }

        $details = [];
        foreach ($changes as $change) {
            $details[] = ($change['label'] ?? $change['field'] ?? '?')
                .': '.($change['old_display'] ?? '—')
                .' → '.($change['new_display'] ?? '—');
        }

        if (! empty($meta['kontakt']['ime'])) {
            $details[] = 'Kontakt: '.$meta['kontakt']['ime'];
            if (! empty($meta['kontakt']['email'])) {
                $details[] = 'Email: '.$meta['kontakt']['email'];
            }
            if (! empty($meta['kontakt']['telefon'])) {
                $details[] = 'Telefon: '.$meta['kontakt']['telefon'];
            }
            if (! empty($meta['kontakt']['pozicija'])) {
                $details[] = 'Pozicija: '.$meta['kontakt']['pozicija'];
            }
        } elseif (! empty($meta['kontakt_ime'])) {
            $details[] = 'Kontakt: '.$meta['kontakt_ime'];
        }

        if ($row->action === 'izmenjen' && $changes === [] && ! empty($meta['changes'])) {
            // Samo research polja izmenjena — sakrij unos za neprivilegovane.
            return [
                'id' => $row->id,
                'hidden' => true,
            ];
        }

        return [
            'id' => $row->id,
            'hidden' => false,
            'action' => $row->action,
            'action_label' => self::ACTION_LABELS[$row->action] ?? $row->action,
            'badge' => $this->badgeClass($row->action),
            'user' => $row->user?->name ?: 'Sistem',
            'at' => $row->created_at?->format('d.m.Y H:i'),
            'comment' => $row->comment,
            'details' => $details,
            'legacy' => false,
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function legacyEntries(PoslovniPartner $partner): array
    {
        $entries = [];

        if ($partner->created_at) {
            $entries[] = [
                'id' => null,
                'hidden' => false,
                'action' => 'kreiran',
                'action_label' => self::ACTION_LABELS['kreiran'],
                'badge' => $this->badgeClass('kreiran'),
                'user' => $partner->updatedBy?->name ?: 'Nepoznato',
                'at' => $partner->created_at->format('d.m.Y H:i'),
                'comment' => 'Osnovni trag (pre uvođenja detaljne istorije).',
                'details' => [],
                'legacy' => true,
            ];
        }

        if ($partner->updated_at && $partner->created_at
            && $partner->updated_at->ne($partner->created_at)) {
            $entries[] = [
                'id' => null,
                'hidden' => false,
                'action' => 'izmenjen',
                'action_label' => self::ACTION_LABELS['izmenjen'],
                'badge' => $this->badgeClass('izmenjen'),
                'user' => $partner->updatedBy?->name ?: 'Nepoznato',
                'at' => $partner->updated_at->format('d.m.Y H:i'),
                'comment' => 'Poslednja poznata izmena (bez detalja polja).',
                'details' => [],
                'legacy' => true,
            ];
        }

        $partner->loadMissing('kontakti');
        foreach ($partner->kontakti as $kontakt) {
            if (! $kontakt->created_at) {
                continue;
            }
            $entries[] = [
                'id' => null,
                'hidden' => false,
                'action' => 'kontakt_dodat',
                'action_label' => self::ACTION_LABELS['kontakt_dodat'],
                'badge' => $this->badgeClass('kontakt_dodat'),
                'user' => 'Nepoznato',
                'at' => $kontakt->created_at->format('d.m.Y H:i'),
                'comment' => null,
                'details' => array_values(array_filter([
                    'Kontakt: '.($kontakt->ime ?: '—'),
                    $kontakt->email ? 'Email: '.$kontakt->email : null,
                    $kontakt->telefon ? 'Telefon: '.$kontakt->telefon : null,
                ])),
                'legacy' => true,
            ];
        }

        usort($entries, static function ($a, $b) {
            return strcmp((string) ($b['at'] ?? ''), (string) ($a['at'] ?? ''));
        });

        return $entries;
    }

    private function badgeClass(string $action): string
    {
        return match ($action) {
            'kreiran' => 'bg-success',
            'kontakt_dodat' => 'bg-primary',
            'kontakt_izmenjen' => 'bg-info text-dark',
            'import' => 'bg-secondary',
            default => 'bg-warning text-dark',
        };
    }
}
