<?php

namespace App\Services\OfferComparison;

use App\Models\OfferComparison;
use App\Models\OfferComparisonActivity;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class OfferComparisonActivityLogger
{
    public const ACTION_LABELS = [
        'celija_izmena' => 'Izmena na ćeliji',
        'celija_obrisana' => 'Obrisana izmena na ćeliji',
        'sheet_komentar' => 'Komentar sheeta',
        'izbor_cene' => 'Izbor cene',
        'ponuda_dodata' => 'Dodata ponuda',
        'komentar_ponude' => 'Komentar ponude',
        'komentar_pripreme' => 'Komentar pripreme',
        'rucna_ponuda' => 'Ručna ponuda',
        'rucne_stavke' => 'Ručni unos cena',
        'rucna_pozicija' => 'Ručna pozicija',
        'sheet_spreman' => 'Sheet označen',
        'sheetovi' => 'Filter sheetova',
        'obrada_sacuvana' => 'Sačuvana obrada',
        'varijanta_otvorena' => 'Otvorena varijanta',
        'varijanta_kopija' => 'Kopirana varijanta',
        'varijanta_obrisana' => 'Obrisana varijanta',
        'objava' => 'Objavljena izlazna ponuda',
    ];

    private static ?bool $ready = null;

    public function ready(): bool
    {
        if (self::$ready === null) {
            self::$ready = Schema::hasTable('offer_comparison_activities');
        }

        return self::$ready;
    }

    public function log(OfferComparison $comparison, string $action, ?string $comment = null, array $meta = []): void
    {
        if (! $this->ready()) {
            return;
        }

        $comment = $comment !== null ? trim($comment) : null;
        if ($comment === '') {
            $comment = null;
        }
        if ($comment !== null && mb_strlen($comment) > 2000) {
            $comment = mb_substr($comment, 0, 2000);
        }

        try {
            OfferComparisonActivity::query()->insert([
                'offer_comparison_id' => $comparison->id,
                'project_id' => $comparison->project_id,
                'tender_id' => $comparison->tender_id,
                'user_id' => Auth::id(),
                'action' => mb_substr($action, 0, 40),
                'comment' => $comment,
                'meta' => $meta === [] ? null : json_encode($this->compactMeta($meta), JSON_UNESCAPED_UNICODE),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Offer comparison activity log failed', [
                'comparison_id' => $comparison->id,
                'action' => $action,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return array{entries: list<array<string, mixed>>, next_before: ?int, message: ?string}
     */
    public function page(OfferComparison $comparison, ?int $beforeId = null, int $limit = 40): array
    {
        if (! $this->ready()) {
            return [
                'entries' => [],
                'next_before' => null,
                'message' => 'Log još nije uključen. Pokreni migracije.',
            ];
        }

        $limit = max(1, min(80, $limit));
        $query = OfferComparisonActivity::query()
            ->where('offer_comparison_id', $comparison->id)
            ->with('user:id,name')
            ->orderByDesc('id');
        if ($beforeId) {
            $query->where('id', '<', $beforeId);
        }

        $rows = $query->limit($limit + 1)->get();
        $hasMore = $rows->count() > $limit;
        $rows = $rows->take($limit);
        $last = $rows->last();

        return [
            'entries' => $rows->map(fn (OfferComparisonActivity $row) => $this->format($row))->values()->all(),
            'next_before' => $hasMore && $last ? (int) $last->id : null,
            'message' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    private function compactMeta(array $meta): array
    {
        $out = [];
        foreach ($meta as $key => $value) {
            if (! is_string($key) || $key === '') {
                continue;
            }
            if (is_string($value)) {
                $out[$key] = mb_strlen($value) > 180 ? mb_substr($value, 0, 180) : $value;
            } elseif (is_int($value) || is_float($value) || is_bool($value) || $value === null) {
                $out[$key] = $value;
            } elseif (is_array($value)) {
                $out[$key] = array_slice(array_values(array_map('strval', $value)), 0, 20);
            }
        }

        return $out;
    }

    /**
     * @return array<string, mixed>
     */
    private function format(OfferComparisonActivity $row): array
    {
        $meta = is_array($row->meta) ? $row->meta : [];
        $where = [];
        foreach (['file', 'sheet', 'sifra', 'ponuda', 'mesto', 'verzija'] as $key) {
            $value = trim((string) ($meta[$key] ?? ''));
            if ($value === '') {
                continue;
            }
            $where[] = match ($key) {
                'sifra' => 'šifra '.$value,
                'verzija' => 'v'.$value,
                default => $value,
            };
        }

        return [
            'id' => (int) $row->id,
            'action' => $row->action,
            'action_label' => self::ACTION_LABELS[$row->action] ?? $row->action,
            'user' => $row->user?->name ?: 'Nepoznato',
            'at' => $row->created_at?->format('d.m.Y H:i'),
            'comment' => $row->comment,
            'where' => implode(' · ', $where),
        ];
    }
}
