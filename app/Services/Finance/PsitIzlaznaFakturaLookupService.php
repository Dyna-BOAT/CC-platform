<?php

namespace App\Services\Finance;

use App\Models\Project;
use Illuminate\Support\Facades\DB;

class PsitIzlaznaFakturaLookupService
{
    /**
     * @return array{ok: bool, message?: string, items: list<array{bar: string, label: string, source?: string}>}
     */
    public function listExisting(string $partnerNaziv, int $godina, string $pib = ''): array
    {
        try {
            $conn = DB::connection('sqlsrv_finance');
            $rows = $conn->table('fd_ir')
                ->whereYear('datum', $godina)
                ->when($pib !== '', fn ($q) => $q->where('pib', $pib))
                ->when($pib === '' && $partnerNaziv !== '', fn ($q) => $q->where('partner', 'like', '%' . $partnerNaziv . '%'))
                ->orderByDesc('datum')
                ->limit(50)
                ->get(['broj', 'datum', 'iznos', 'valuta', 'partner']);

            $items = [];
            foreach ($rows as $row) {
                $bar = trim((string) ($row->broj ?? ''));
                if ($bar === '') {
                    continue;
                }
                $label = $bar;
                if (! empty($row->datum)) {
                    $label .= ' | ' . date('d.m.Y', strtotime((string) $row->datum));
                }
                if (isset($row->iznos)) {
                    $label .= ' | ' . \App\Support\SituacijaObracunHelper::formatIznosValuta(
                        (float) $row->iznos,
                        (string) ($row->valuta ?? 'RSD')
                    );
                }
                $label .= ' | PSIT';
                $items[] = ['bar' => $bar, 'label' => $label, 'source' => 'psit'];
            }

            return ['ok' => true, 'items' => $items];
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'message' => 'PSIT baza nije dostupna.',
                'items' => [],
            ];
        }
    }

    /**
     * @return array{ok: bool, message?: string, data?: array<string, mixed>, psit?: array<string, mixed>}
     */
    public function lookup(
        Project $project,
        string $bar,
        string $partnerNaziv,
        ?int $godina,
        string $pib = '',
        ?int $partnerId = null,
    ): array {
        try {
            $conn = DB::connection('sqlsrv_finance');
            $query = $conn->table('fd_ir')->where('broj', $bar);
            if ($godina) {
                $query->whereYear('datum', $godina);
            }
            if ($pib !== '') {
                $query->where('pib', $pib);
            } elseif ($partnerNaziv !== '') {
                $query->where('partner', 'like', '%' . $partnerNaziv . '%');
            }

            $row = $query->first();
            if (! $row) {
                return ['ok' => false, 'message' => 'Izlazni račun nije pronađen u PSIT (fd_ir).'];
            }

            $datum = ! empty($row->datum) ? date('Y-m-d', strtotime((string) $row->datum)) : null;
            $iznos = isset($row->iznos) ? (float) $row->iznos : null;

            return [
                'ok' => true,
                'data' => [
                    'bar' => $bar,
                    'naziv' => trim((string) ($row->opis ?? $row->partner ?? '')),
                    'datum' => $datum,
                    'datum_izdavanja' => $datum,
                    'vrednost' => $iznos,
                    'valuta' => strtoupper(trim((string) ($row->valuta ?? 'RSD'))) ?: 'RSD',
                    'opis' => trim((string) ($row->napomena ?? '')),
                ],
                'psit' => (array) $row,
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'PSIT baza nije dostupna.'];
        }
    }
}
