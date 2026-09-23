<?php

namespace App\Services\DirectorVoice;

use App\Models\ListaPonuda;
use App\Models\Project;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

class MaterijalPonudeListService
{
    public const SESSION_KEY = 'director_voice_listed_offers';

    public const MAX_RESULTS = 50;

    /**
     * Obrađene ponude za materijale: imaju dokument (PDF/fajl), nisu odbijene ni odustale.
     *
     * @return array{ukupno: int, items: list<array<string, mixed>>, speak: string, answer: string}
     */
    public function listOldestFirst(): array
    {
        $query = ListaPonuda::query()
            ->where(function (Builder $q) {
                $q->where('materijal', true)->orWhere('radimaterijal', true);
            })
            ->where(function (Builder $q) {
                $q->whereNull('ponuda_odbijena')
                    ->orWhereNotIn('ponuda_odbijena', ['da', 'yes', '1']);
            })
            ->whereHas('documents');

        if (Schema::hasColumn('lista_ponudas', 'odustali')) {
            $query->where(function (Builder $q) {
                $q->whereNull('odustali')->orWhere('odustali', false);
            });
        }

        $query->with([
            'documents',
            'poslovniPartner:id,naziv',
            'project:id,name',
        ]);

        if (Schema::hasColumn('lista_ponudas', 'datum_ponude')) {
            $query->orderByRaw('COALESCE(datum_ponude, DATE(created_at)) ASC')->orderBy('id');
        } else {
            $query->orderBy('created_at')->orderBy('id');
        }

        $rows = $query->limit(self::MAX_RESULTS)->get();
        $items = [];
        foreach ($rows as $i => $ponuda) {
            $items[] = $this->map($ponuda, $i + 1);
        }

        $answer = $this->formatAnswer($items);
        $speak = $this->formatSpeak($items);

        return [
            'ukupno' => count($items),
            'items' => $items,
            'answer' => $answer,
            'speak' => $speak,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return list<int>
     */
    public function ids(array $items): array
    {
        return array_values(array_map(fn (array $item) => (int) $item['id'], $items));
    }

    /**
     * @return array<string, mixed>
     */
    private function map(ListaPonuda $ponuda, int $ordinal): array
    {
        $datum = $this->resolveDate($ponuda);
        $docs = $ponuda->relationLoaded('documents') ? $ponuda->documents : $ponuda->documents()->get();
        $pdf = $docs->first(fn ($doc) => str_ends_with(mb_strtolower((string) $doc->filename), '.pdf'));
        $first = $pdf ?: $docs->first();

        return [
            'ordinal' => $ordinal,
            'id' => (int) $ponuda->id,
            'partner' => $ponuda->poslovniPartner?->naziv
                ?: (string) ($ponuda->naziv_ponudjaca ?: $ponuda->poslovni_partner_name ?: 'Nepoznat ponuđač'),
            'datum' => $datum?->format('d.m.Y') ?? '—',
            'datum_iso' => $datum?->toDateString(),
            'vrednost' => $ponuda->vrednost_radova !== null ? (float) $ponuda->vrednost_radova : null,
            'valuta' => (string) ($ponuda->valuta_placanja ?: ''),
            'projekat' => $this->projectName($ponuda),
            'tip' => $ponuda->tipAngazovanjaLabel(),
            'dokument' => $first?->filename,
            'dokument_id' => $first?->id,
            'ima_pdf' => $pdf !== null,
        ];
    }

    private function resolveDate(ListaPonuda $ponuda): ?Carbon
    {
        if ($ponuda->datum_ponude) {
            return Carbon::parse($ponuda->datum_ponude);
        }

        $sent = trim((string) ($ponuda->datum_slanja_ponude ?? ''));
        if ($sent !== '') {
            try {
                return Carbon::parse($sent);
            } catch (\Throwable) {
                // ostaje created_at
            }
        }

        return $ponuda->created_at;
    }

    private function projectName(ListaPonuda $ponuda): string
    {
        if ($ponuda->relationLoaded('project') && $ponuda->project) {
            return (string) $ponuda->project->name;
        }

        if ($ponuda->project_id) {
            $name = Project::query()->whereKey($ponuda->project_id)->value('name');

            return $name ? (string) $name : 'Projekat #'.$ponuda->project_id;
        }

        return '—';
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function formatAnswer(array $items): string
    {
        if ($items === []) {
            return 'Nema obrađenih ponuda za materijale. Obrađena je ponuda koja ima priložen dokument i nije odbijena.';
        }

        $lines = [
            'Imam '.count($items).' obrađen'.(count($items) === 1 ? 'u ponudu' : 'ih ponuda').' za materijale, od najstarijeg datuma ka najnovijem.',
        ];
        foreach ($items as $item) {
            $lines[] = $this->line($item);
        }

        return implode("\n", $lines);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function formatSpeak(array $items): string
    {
        if ($items === []) {
            return 'Nema obrađenih ponuda za materijale.';
        }

        $parts = [
            'Imam '.count($items).' obrađenih ponuda za materijale, od najstarijeg datuma ka najnovijem.',
        ];
        foreach (array_slice($items, 0, 12) as $item) {
            $parts[] = $this->spokenLine($item);
        }
        if (count($items) > 12) {
            $parts[] = 'Ostale su na ekranu.';
        }
        $parts[] = 'Recite pročitaj prvu ponudu ako želite da čujem PDF.';

        return implode(' ', $parts);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function line(array $item): string
    {
        $value = $this->formatValue($item);

        return $item['ordinal'].'. '.$item['partner']
            .' — '.$item['datum']
            .($value !== '' ? ' — '.$value : '')
            .' — '.$item['projekat']
            .($item['dokument'] ? ' — '.$item['dokument'] : '');
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function spokenLine(array $item): string
    {
        $value = $this->formatValue($item);

        return $item['ordinal'].'. '.$item['partner']
            .', datum '.$item['datum']
            .($value !== '' ? ', '.$value : '')
            .', projekat '.$item['projekat'].'.';
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function formatValue(array $item): string
    {
        if ($item['vrednost'] === null) {
            return '';
        }

        $formatted = number_format((float) $item['vrednost'], 2, ',', '.');
        $valuta = strtoupper((string) $item['valuta']);
        if ($valuta === 'EUR' || $valuta === '€') {
            return $formatted.' evra';
        }
        if ($valuta === 'RSD' || $valuta === 'DIN') {
            return $formatted.' dinara';
        }

        return trim($formatted.' '.$item['valuta']);
    }
}
