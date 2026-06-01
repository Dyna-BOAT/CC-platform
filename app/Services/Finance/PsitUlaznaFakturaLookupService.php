<?php

namespace App\Services\Finance;

use App\Models\PoslovniPartner;
use App\Models\Project;
use Illuminate\Support\Facades\DB;

class PsitUlaznaFakturaLookupService
{
    /**
     * Pretraga stavke u PSIT (sqlsrv_finance) po broju dokumenta i zavodnom broju projekta.
     *
     * @return array{ok: bool, message?: string, data?: array<string, mixed>}
     */
    public function lookup(Project $project, string $broj): array
    {
        $broj = trim($broj);
        if ($broj === '') {
            return ['ok' => false, 'message' => 'Unesite broj fakture.'];
        }

        $zavodni = trim((string) ($project->zavodni_broj ?? ''));
        if ($zavodni === '') {
            return ['ok' => false, 'message' => 'Projekat nema upisan zavodni broj (zavodni_broj).'];
        }

        if (! $this->connectionConfigured()) {
            return ['ok' => false, 'message' => 'PSIT konekcija nije podešena (DB_FIN_* u .env).'];
        }

        $conn = 'sqlsrv_finance';
        $dbName = (string) (config("database.connections.{$conn}.database") ?? '');
        $dbName = $dbName !== '' ? $dbName : 'mAS2';
        $schema = $dbName . '.dbo.';

        $zavodniColumn = (string) env('DB_FIN_PROJECT_ZAVODNI_COLUMN', 'zavodni_broj');
        $docColumn = (string) env('DB_FIN_INVOICE_DOC_COLUMN', 'broj_dokumenta');

        $fromSql = "
            FROM {$schema}fk_nk_stavka_naloga_za_knjizenje s
            LEFT JOIN {$schema}fk_nk_nalog_za_knjizenje n
                ON n.fk_nk_nalog_za_knjizenje_id = s.fk_nk_nalog_za_knjizenje_id
            LEFT JOIN {$schema}pp_poslovni_partner p
                ON p.pp_poslovni_partner_id = s.pp_poslovni_partner_id
        ";

        $where = ["s.{$zavodniColumn} = ?", "s.{$docColumn} = ?"];
        $params = [$zavodni, $broj];

        $selectSql = "
            SELECT TOP 5
                s.{$docColumn} AS broj_dokumenta,
                n.broj AS broj_naloga,
                n.datum AS datum_naloga,
                n.tip AS tip_naloga,
                s.datum_promene,
                s.datum_nastanka_dpo,
                s.rok_placanja,
                s.duguje,
                s.potrazuje,
                s.opis,
                s.valuta,
                p.naziv AS partner_naziv,
                p.pib AS partner_pib
            {$fromSql}
            WHERE " . implode(' AND ', $where) . "
            ORDER BY n.datum DESC, s.rb DESC
        ";

        try {
            $rows = collect(DB::connection($conn)->select($selectSql, $params));
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'Greška pri čitanju iz PSIT: ' . $e->getMessage()];
        }

        if ($rows->isEmpty()) {
            $likeSql = "
                SELECT TOP 5
                    s.{$docColumn} AS broj_dokumenta,
                    n.broj AS broj_naloga,
                    n.datum AS datum_naloga,
                    n.tip AS tip_naloga,
                    s.datum_promene,
                    s.datum_nastanka_dpo,
                    s.rok_placanja,
                    s.duguje,
                    s.potrazuje,
                    s.opis,
                    s.valuta,
                    p.naziv AS partner_naziv,
                    p.pib AS partner_pib
                {$fromSql}
                WHERE s.{$zavodniColumn} = ? AND s.{$docColumn} LIKE ?
                ORDER BY n.datum DESC, s.rb DESC
            ";
            try {
                $rows = collect(DB::connection($conn)->select($likeSql, [$zavodni, '%' . $broj . '%']));
            } catch (\Throwable $e) {
                return ['ok' => false, 'message' => 'Greška pri čitanju iz PSIT: ' . $e->getMessage()];
            }
        }

        if ($rows->isEmpty()) {
            return ['ok' => false, 'message' => 'Faktura nije pronađena u PSIT za ovaj projekat i broj.'];
        }

        $row = $rows->sortByDesc(fn ($r) => max((float) ($r->duguje ?? 0), (float) ($r->potrazuje ?? 0)))->first();

        return [
            'ok' => true,
            'data' => $this->mapRowToForm($row, $broj),
        ];
    }

    private function connectionConfigured(): bool
    {
        $host = trim((string) env('DB_FIN_HOST', ''));
        $db = trim((string) env('DB_FIN_DATABASE', ''));

        return $host !== '' && $db !== '';
    }

    /**
     * @param  object  $row
     * @return array<string, mixed>
     */
    private function mapRowToForm(object $row, string $requestedBroj): array
    {
        $duguje = (float) ($row->duguje ?? 0);
        $potrazuje = (float) ($row->potrazuje ?? 0);
        $vrednost = max($duguje, $potrazuje);
        if ($vrednost <= 0) {
            $vrednost = $duguje + $potrazuje;
        }

        $partner = $this->resolvePartner($row);
        $opis = trim((string) ($row->opis ?? ''));
        $partnerNaziv = trim((string) ($row->partner_naziv ?? ''));
        $naziv = $opis !== '' ? $opis : ($partnerNaziv !== '' ? $partnerNaziv . ' — ' . ($row->broj_dokumenta ?? $requestedBroj) : 'Faktura ' . $requestedBroj);

        $datumIzdavanja = $this->formatDate($row->datum_naloga ?? $row->datum_promene ?? null);
        $datumValuta = $this->formatDate($row->rok_placanja ?? null);
        $datumPrometa = $this->formatDate($row->datum_nastanka_dpo ?? $row->datum_promene ?? null);

        $valuta = strtoupper(trim((string) ($row->valuta ?? 'RSD')));
        if ($valuta === '') {
            $valuta = 'RSD';
        }

        $tip = $this->mapTipNaloga((string) ($row->tip_naloga ?? ''));

        return array_filter([
            'bar' => (string) ($row->broj_dokumenta ?? $requestedBroj),
            'naziv' => $naziv,
            'tip' => $tip,
            'datum_izdavanja' => $datumIzdavanja,
            'datum' => $datumValuta,
            'datum_naplate' => $datumPrometa,
            'valuta' => $valuta,
            'vrednost' => $vrednost > 0 ? round($vrednost, 2) : null,
            'opis' => $opis !== '' ? $opis : null,
            'kooperant_id' => $partner?->id,
            'kooperant_naziv' => $partner?->naziv ?? ($partnerNaziv !== '' ? $partnerNaziv : null),
            'partner_pib' => trim((string) ($row->partner_pib ?? '')) ?: null,
            'broj_naloga_psit' => trim((string) ($row->broj_naloga ?? '')) ?: null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    private function resolvePartner(object $row): ?PoslovniPartner
    {
        $pib = preg_replace('/\D+/', '', (string) ($row->partner_pib ?? ''));
        if ($pib !== '') {
            $byPib = PoslovniPartner::query()->where('pib', $pib)->first();
            if ($byPib) {
                return $byPib;
            }
        }

        $naziv = trim((string) ($row->partner_naziv ?? ''));
        if ($naziv === '') {
            return null;
        }

        return PoslovniPartner::query()
            ->where('naziv', $naziv)
            ->orWhere('naziv', 'like', '%' . $naziv . '%')
            ->orderByRaw('CASE WHEN naziv = ? THEN 0 ELSE 1 END', [$naziv])
            ->first();
    }

    private function mapTipNaloga(string $tipNaloga): ?string
    {
        $t = mb_strtolower(trim($tipNaloga));
        if ($t === '') {
            return null;
        }
        if (str_contains($t, 'avans')) {
            return 'avans';
        }
        if (str_contains($t, 'kona')) {
            return 'konacna';
        }
        if (str_contains($t, 'privrem')) {
            return 'privremena';
        }

        return null;
    }

    private function formatDate(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }
        try {
            if ($value instanceof \DateTimeInterface) {
                return $value->format('Y-m-d');
            }

            return (new \DateTimeImmutable((string) $value))->format('Y-m-d');
        } catch (\Throwable) {
            return null;
        }
    }
}
