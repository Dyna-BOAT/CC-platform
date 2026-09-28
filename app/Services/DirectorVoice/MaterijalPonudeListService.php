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
     * Pristigle ponude za materijale: stigao je dokument ili datum ponude.
     *
     * @return array{ukupno: int, items: list<array<string, mixed>>, speak: string, answer: string, filters: array<string, mixed>, filter_label: string}
     */
    public function listOldestFirst(): array
    {
        return $this->search([
            'tip' => 'materijal',
            'status' => 'pristigle',
            'sort' => 'asc',
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{ukupno: int, items: list<array<string, mixed>>, speak: string, answer: string, filters: array<string, mixed>, filter_label: string}
     */
    public function search(array $filters): array
    {
        $parser = new DirectorVoiceFilterParser();
        $label = $parser->describe($filters);
        $query = ListaPonuda::query();
        $this->applyFilters($query, $filters);

        $query->with([
            'documents',
            'poslovniPartner:id,naziv',
            'project:id,name',
            'grupaRadova:id,naziv',
            'grupeRadova:id,naziv',
            'vrstaRadova:id,naziv',
            'pozicijaRadova:id,naziv',
            'materijali:id,lista_ponuda_id,naziv',
        ]);

        $dir = (($filters['sort'] ?? 'asc') === 'desc') ? 'DESC' : 'ASC';
        if (Schema::hasColumn('lista_ponudas', 'datum_ponude')) {
            $query->orderByRaw('COALESCE(datum_ponude, DATE(created_at)) '.$dir)
                ->orderBy('id', strtolower($dir));
        } else {
            $query->orderBy('created_at', strtolower($dir))->orderBy('id', strtolower($dir));
        }

        $rows = $query->limit(self::MAX_RESULTS)->get();
        $items = [];
        foreach ($rows as $i => $ponuda) {
            $items[] = $this->map($ponuda, $i + 1);
        }

        return [
            'ukupno' => count($items),
            'items' => $items,
            'answer' => $this->formatAnswer($items, $label),
            'speak' => $this->formatSpeak($items, $label),
            'filters' => $filters,
            'filter_label' => $label,
        ];
    }

    /**
     * @param  Builder<ListaPonuda>  $query
     * @param  array<string, mixed>  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        $tip = $filters['tip'] ?? null;
        if ($tip === 'materijal') {
            $query->where(function (Builder $q) {
                $q->where('materijal', true)->orWhere('radimaterijal', true);
            });
        } elseif ($tip === 'radimaterijal') {
            $query->whereTipAngazovanja(ListaPonuda::TIP_RAD_I_MATERIJAL);
        } elseif ($tip === 'rad') {
            $query->whereTipAngazovanja(ListaPonuda::TIP_RAD);
        }

        $status = $filters['status'] ?? null;
        if ($status === 'odobrene') {
            $query->where(function (Builder $q) {
                $q->where('finalna', 'yes')->orWhere('finalna', 'da')->orWhere('finalna', 1)->orWhere('finalna', '1');
            });
        } elseif ($status === 'odbijene') {
            $query->where('ponuda_odbijena', 'da');
        } elseif ($status === 'pristigle') {
            $query->where(function (Builder $q) {
                $q->whereHas('documents');
                if (Schema::hasColumn('lista_ponudas', 'datum_ponude')) {
                    $q->orWhereNotNull('datum_ponude');
                }
            });
        } elseif ($status === 'neobradjene') {
            $this->constrainUnprocessed($query);
        } elseif ($status === 'obradjene' || ($filters['processed_only'] ?? false)) {
            $query->whereHas('documents');
            $query->where(function (Builder $q) {
                $q->whereNull('ponuda_odbijena')
                    ->orWhereNotIn('ponuda_odbijena', ['da', 'yes', '1']);
            });
            if (Schema::hasColumn('lista_ponudas', 'odustali')) {
                $query->where(function (Builder $q) {
                    $q->whereNull('odustali')->orWhere('odustali', false);
                });
            }
        }

        $partner = trim((string) ($filters['partner'] ?? ''));
        if ($partner !== '') {
            $like = '%'.$partner.'%';
            $query->where(function (Builder $q) use ($like) {
                $q->where('naziv_ponudjaca', 'like', $like)
                    ->orWhereHas('poslovniPartner', fn (Builder $p) => $p->where('naziv', 'like', $like));
                if (Schema::hasColumn('lista_ponudas', 'poslovni_partner_name')) {
                    $q->orWhere('poslovni_partner_name', 'like', $like);
                }
            });
        }

        $projekat = trim((string) ($filters['projekat'] ?? ''));
        if ($projekat !== '') {
            $like = '%'.$projekat.'%';
            $query->where(function (Builder $q) use ($like) {
                $q->whereHas('project', fn (Builder $p) => $p->where('name', 'like', $like));
                if (Schema::hasColumn('lista_ponudas', 'project_id')) {
                    $ids = Project::query()->where('name', 'like', $like)->limit(20)->pluck('id');
                    if ($ids->isNotEmpty()) {
                        $q->orWhereIn('project_id', $ids);
                    }
                }
            });
        }

        $kategorija = trim((string) ($filters['kategorija'] ?? ''));
        if ($kategorija !== '') {
            $like = '%'.$kategorija.'%';
            $query->where(function (Builder $q) use ($like) {
                $q->where('grupa_radova', 'like', $like)
                    ->orWhereHas('grupaRadova', fn (Builder $g) => $g->where('naziv', 'like', $like)->orWhere('sifra', 'like', $like))
                    ->orWhereHas('grupeRadova', fn (Builder $g) => $g->where('naziv', 'like', $like)->orWhere('sifra', 'like', $like))
                    ->orWhereHas('vrstaRadova', fn (Builder $g) => $g->where('naziv', 'like', $like)->orWhere('sifra', 'like', $like))
                    ->orWhereHas('pozicijaRadova', fn (Builder $g) => $g->where('naziv', 'like', $like)->orWhere('sifra', 'like', $like));
            });
        }

        $from = $filters['date_from'] ?? null;
        $to = $filters['date_to'] ?? null;
        if ($from || $to) {
            $dateExpr = Schema::hasColumn('lista_ponudas', 'datum_ponude')
                ? 'DATE(COALESCE(datum_ponude, created_at))'
                : 'DATE(created_at)';
            if ($from) {
                $query->whereRaw($dateExpr.' >= ?', [$from]);
            }
            if ($to) {
                $query->whereRaw($dateExpr.' <= ?', [$to]);
            }
        }
    }

    /**
     * Ponude koje čekaju saglasnost: ima PDF, nije odobrena/odbijena/odustala,
     * nema unet status obrade ni saglasnost.
     *
     * @param  Builder<ListaPonuda>  $query
     */
    private function constrainUnprocessed(Builder $query): void
    {
        $query->whereHas('documents');
        $query->whereDoesntHave('documents', function (Builder $q) {
            $q->where('approved', true);
            if (Schema::hasColumn('ponuda_dokuments', 'saglasnost_google_file_id')) {
                $q->orWhere(function (Builder $s) {
                    $s->whereNotNull('saglasnost_google_file_id')
                        ->where('saglasnost_google_file_id', '!=', '');
                });
            }
            if (Schema::hasColumn('ponuda_dokuments', 'odbijena_google_file_id')) {
                $q->orWhere(function (Builder $s) {
                    $s->whereNotNull('odbijena_google_file_id')
                        ->where('odbijena_google_file_id', '!=', '');
                });
            }
            if (Schema::hasColumn('ponuda_dokuments', 'revizija_google_file_id')) {
                $q->orWhere(function (Builder $s) {
                    $s->whereNotNull('revizija_google_file_id')
                        ->where('revizija_google_file_id', '!=', '');
                });
            }
        });
        if (Schema::hasColumn('lista_ponudas', 'finalna')) {
            $query->where(function (Builder $q) {
                $q->whereNull('finalna')
                    ->orWhereNotIn('finalna', ['yes', 'da', '1', 1]);
            });
        }
        $query->where(function (Builder $q) {
            $q->whereNull('ponuda_odbijena')
                ->orWhereNotIn('ponuda_odbijena', ['da', 'yes', '1']);
        });
        if (Schema::hasColumn('lista_ponudas', 'odustali')) {
            $query->where(function (Builder $q) {
                $q->whereNull('odustali')->orWhere('odustali', false);
            });
        }
        if (Schema::hasColumn('lista_ponudas', 'revidovanje')) {
            $query->where(function (Builder $q) {
                $q->whereNull('revidovanje')->orWhere('revidovanje', false);
            });
        }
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
        $facts = (new OfferFactsSpeech())->facts($ponuda);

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
            'kategorija' => $facts['category'],
            'proizvodi' => $facts['products'],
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
    private function formatAnswer(array $items, string $label = 'bez filtera'): string
    {
        if ($items === []) {
            return 'Nema ponuda za filter: '.$label.'.';
        }

        $lines = [
            'Imam '.count($items).' ponud'.(count($items) === 1 ? 'u' : 'a').' ('.$label.').',
        ];
        foreach ($items as $item) {
            $lines[] = $this->line($item);
        }

        return implode("\n", $lines);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function formatSpeak(array $items, string $label = 'bez filtera'): string
    {
        if ($items === []) {
            return 'Nema ponuda za filter: '.$label.'.';
        }

        $parts = [
            'Imam '.count($items).' ponuda. Filter: '.$label.'.',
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
            .(($item['kategorija'] ?? '') !== '' ? ' — '.$item['kategorija'] : '')
            .(($item['proizvodi'] ?? []) !== [] ? ' — '.implode(', ', $item['proizvodi']) : '')
            .' — '.$item['projekat']
            .($item['dokument'] ? ' — '.$item['dokument'] : '');
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function spokenLine(array $item): string
    {
        $value = $this->formatValueSpoken($item);
        $partner = (new SerbianAmountSpeech)->companyName((string) ($item['partner'] ?? ''));

        return $item['ordinal'].'. '.$partner
            .', datum '.$item['datum']
            .($value !== '' ? ', '.$value : '')
            .(($item['kategorija'] ?? '') !== '' ? ', kategorija '.$item['kategorija'] : '')
            .(($item['proizvodi'] ?? []) !== [] ? ', proizvod '.implode(', ', $item['proizvodi']) : '')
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

    /**
     * @param  array<string, mixed>  $item
     */
    private function formatValueSpoken(array $item): string
    {
        if ($item['vrednost'] === null) {
            return '';
        }

        return (new SerbianAmountSpeech)->money(
            (float) $item['vrednost'],
            (string) ($item['valuta'] ?? '')
        );
    }
}
