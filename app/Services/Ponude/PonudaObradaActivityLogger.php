<?php

namespace App\Services\Ponude;

use App\Models\ListaPonuda;
use App\Models\ListaPonudaActivity;
use App\Models\PonudaDokument;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class PonudaObradaActivityLogger
{
    public const ACTION_LABELS = [
        'evidentirana' => 'Ponuda evidentirana',
        'dodata' => 'Dodao ponudu',
        'dokument' => 'Dokument dodat',
        'dokument_obrisan' => 'Dokument obrisan',
        'revidovanje' => 'Vraćeno na reviziju',
        'revidovanje_uklonjeno' => 'Uklonjena oznaka revizije',
        'odustali' => 'Označeno kao odustali',
        'odustali_uklonjeno' => 'Uklonjena oznaka odustajanja',
        'odobrena' => 'Ponuda odobrena',
        'odobrena_uklonjena' => 'Uklonjeno odobrenje',
        'saglasnost' => 'Sačuvana saglasnost',
        'revizija_dokument' => 'Sačuvan dokument za reviziju',
        'odbijena' => 'Ponuda odbijena',
        'pregled' => 'Napomena i status obrade',
        'vrednost' => 'Izmenjena vrednost',
        'tip_angazovanja' => 'Izmenjen tip angažovanja',
        'kategorije' => 'Izmenjene kategorije radova',
        'pecat_cena' => 'Pečat selektovanih cena',
    ];

    public function tableReady(): bool
    {
        return Schema::hasTable('lista_ponuda_activities');
    }

    public function log(
        ListaPonuda $ponuda,
        string $action,
        ?string $comment = null,
        ?PonudaDokument $dokument = null,
        array $meta = [],
        ?int $userId = null
    ): void {
        if (! $this->tableReady()) {
            return;
        }

        try {
            ListaPonudaActivity::create([
                'lista_ponuda_id' => $ponuda->id,
                'ponuda_dokument_id' => $dokument?->id,
                'project_id' => $ponuda->project_id,
                'tender_id' => $ponuda->tender_id,
                'user_id' => $userId ?? Auth::id(),
                'action' => $action,
                'comment' => $comment !== null && trim($comment) !== '' ? trim($comment) : null,
                'meta' => $meta === [] ? null : $meta,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Ponuda activity log failed', [
                'ponuda_id' => $ponuda->id,
                'action' => $action,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @return array{ok: bool, legacy_fallback: bool, ponuda: array, page_url: string, entries: list<array>}
     */
    public function historyPayload(ListaPonuda $ponuda): array
    {
        $ponuda->loadMissing(['poslovniPartner', 'tender', 'project', 'user', 'documents.uploader', 'documents.odobrioUser', 'odustaliUser', 'revidovanjeCommentUser']);

        $legacy = false;
        $entries = collect();

        if ($this->tableReady()) {
            $entries = ListaPonudaActivity::query()
                ->where('lista_ponuda_id', $ponuda->id)
                ->with(['user', 'dokument'])
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit(300)
                ->get()
                ->map(fn (ListaPonudaActivity $row) => $this->formatEntry($row));
        }

        if ($entries->isEmpty()) {
            $legacy = true;
            $entries = collect($this->legacyEntries($ponuda));
        }

        $partner = $ponuda->poslovniPartner?->naziv
            ?: $ponuda->naziv_ponudjaca
            ?: $ponuda->poslovni_partner_name
            ?: 'Ponuda #'.$ponuda->id;

        return [
            'ok' => true,
            'legacy_fallback' => $legacy,
            'ponuda' => [
                'id' => $ponuda->id,
                'partner' => $partner,
                'tender' => $ponuda->tender?->name ?: ($ponuda->tender_id ? ('Tender #'.$ponuda->tender_id) : null),
                'project' => $ponuda->project?->name,
            ],
            'page_url' => route('saglasnosti.ponude.istorija', $ponuda),
            'entries' => $entries->values()->all(),
        ];
    }

    public function actionLabel(string $action): string
    {
        return self::ACTION_LABELS[$action] ?? $action;
    }

    public function badgeClass(string $action): string
    {
        return match ($action) {
            'odobrena', 'saglasnost' => 'bg-success',
            'revidovanje', 'revizija_dokument', 'pregled' => 'bg-warning text-dark',
            'odustali', 'odbijena', 'odobrena_uklonjena' => 'bg-danger',
            'pecat_cena' => 'bg-dark',
            'revidovanje_uklonjeno', 'odustali_uklonjeno', 'dokument_obrisan' => 'bg-secondary',
            default => 'bg-primary',
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function formatEntry(ListaPonudaActivity $row): array
    {
        $meta = $row->meta ?? [];
        $dokumentName = $row->dokument?->filename
            ?? ($meta['filename'] ?? null);

        $details = [];
        if (! empty($meta['odobrio'])) {
            $details[] = 'Odobrio/la: '.$meta['odobrio'];
        }
        if (! empty($meta['status_label'])) {
            $details[] = 'Status: '.$meta['status_label'];
        }
        if (isset($meta['stara']) || isset($meta['nova'])) {
            $details[] = 'Staro: '.($meta['stara'] ?? '—').' → Novo: '.($meta['nova'] ?? '—');
        }
        if (isset($meta['stari']) || isset($meta['novi'])) {
            $details[] = 'Staro: '.($meta['stari'] ?? '—').' → Novo: '.($meta['novi'] ?? '—');
        }
        if (! empty($meta['izmena_komentara'])) {
            $details[] = 'Izmena komentara revizije';
        }
        if ($row->action === 'pecat_cena' && isset($meta['marza'])) {
            $details[] = 'Procenat za izlaznu jediničnu: '.$meta['marza'].'%';
        }
        if ($row->action === 'pecat_cena' && is_array($meta['stavke'] ?? null)) {
            foreach (array_slice($meta['stavke'], 0, 40) as $stavka) {
                $line = trim((string) $stavka);
                if ($line !== '') {
                    $details[] = $line;
                }
            }
        }

        return [
            'id' => $row->id,
            'action' => $row->action,
            'action_label' => $this->actionLabel($row->action),
            'badge' => $this->badgeClass($row->action),
            'user' => $row->user?->name ?: 'Sistem',
            'at' => $row->created_at?->format('d.m.Y H:i'),
            'comment' => $row->comment,
            'dokument' => $dokumentName,
            'details' => $details,
            'meta' => $meta,
            'legacy' => false,
        ];
    }

    /**
     * Osnovni trag iz postojećih kolona dok nema audit zapisa.
     *
     * @return list<array<string, mixed>>
     */
    private function legacyEntries(ListaPonuda $ponuda): array
    {
        $items = [];

        $push = function (Carbon|string|null $at, string $action, ?string $user, ?string $comment = null, ?string $dokument = null) use (&$items) {
            if (! $at) {
                return;
            }
            $carbon = $at instanceof Carbon ? $at : Carbon::parse($at);
            $items[] = [
                'id' => null,
                'action' => $action,
                'action_label' => $this->actionLabel($action),
                'badge' => $this->badgeClass($action),
                'user' => $user ?: 'Nepoznato',
                'at' => $carbon->format('d.m.Y H:i'),
                'sort' => $carbon->timestamp,
                'comment' => $comment,
                'dokument' => $dokument,
                'details' => [],
                'meta' => ['synthetic' => true],
                'legacy' => true,
            ];
        };

        $push(
            $ponuda->created_at,
            'evidentirana',
            $ponuda->user?->name,
            null,
            null
        );

        foreach ($ponuda->documents as $doc) {
            $push($doc->created_at, 'dokument', $doc->uploader?->name, null, $doc->filename);

            if ($doc->approved && $doc->odobreno_at) {
                $push($doc->odobreno_at, 'odobrena', $doc->odobrioLabel(), null, $doc->filename);
            }
            if ($doc->saglasnost_google_file_id) {
                $push($doc->updated_at, 'saglasnost', $doc->uploader?->name, null, $doc->saglasnost_filename ?: $doc->filename);
            }
            if ($doc->revizija_google_file_id) {
                $push($doc->updated_at, 'revizija_dokument', null, null, $doc->revizija_filename);
            }
            if ($doc->odbijena_google_file_id) {
                $push($doc->updated_at, 'odbijena', null, $ponuda->razlog_odbijanja, $doc->odbijena_filename);
            }
        }

        if ($ponuda->revidovanje) {
            $push(
                $ponuda->revidovanje_comment_at ?: $ponuda->updated_at,
                'revidovanje',
                optional($ponuda->revidovanjeCommentUser)->name,
                $ponuda->revidovanje_comment
            );
        }

        if ($ponuda->odustali) {
            $push(
                $ponuda->odustali_at,
                'odustali',
                $ponuda->odustaliUser?->name,
                $ponuda->odustali_komentar
            );
        }

        usort($items, static fn ($a, $b) => ($b['sort'] ?? 0) <=> ($a['sort'] ?? 0));

        return array_map(static function ($row) {
            unset($row['sort']);

            return $row;
        }, $items);
    }
}
