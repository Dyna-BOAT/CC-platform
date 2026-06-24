<?php

namespace App\Services\Finance;

use App\Support\SituacijaObracunHelper;
use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;

class SituacijaFakturaDocxExporter
{
    /** @var array<string, mixed> */
    private array $tableBorder = [
        'borderSize' => 6,
        'borderColor' => '333333',
        'cellMargin' => 80,
    ];

    /**
     * @param  array<string, mixed>  $invoice
     */
    public function exportToTempFile(array $invoice): string
    {
        $phpWord = new PhpWord();
        $phpWord->setDefaultFontName('Arial');
        $phpWord->setDefaultFontSize(10);

        $section = $phpWord->addSection([
            'marginTop' => 720,
            'marginBottom' => 720,
            'marginLeft' => 900,
            'marginRight' => 900,
        ]);

        $this->buildDocument($section, $invoice);

        $tmp = tempnam(sys_get_temp_dir(), 'faktura_');
        $path = $tmp.'.docx';
        @unlink($tmp);

        $writer = IOFactory::createWriter($phpWord, 'Word2007');
        $writer->save($path);

        return $path;
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    private function buildDocument(Section $section, array $invoice): void
    {
        $isUlazna = ($invoice['direction'] ?? 'izlazna') === 'ulazna';
        $title = $isUlazna ? 'ULAZNA FAKTURA' : 'IZLAZNA FAKTURA';

        $section->addText($title, ['bold' => true, 'size' => 14], ['alignment' => Jc::CENTER]);
        $section->addTextBreak(1);
        $section->addText('Tip: '.$this->tipLabel((string) ($invoice['invoice_type'] ?? '')), ['bold' => true, 'size' => 11]);
        $section->addTextBreak(1);

        $this->addMetaTable($section, $invoice, $isUlazna);
        $section->addTextBreak(1);

        $obr = is_array($invoice['obracun'] ?? null) ? $invoice['obracun'] : [];
        $opis = trim((string) ($obr['opis'] ?? ''));
        if ($opis !== '') {
            $section->addText('Obračun', ['bold' => true, 'size' => 10, 'underline' => 'single']);
            $section->addTextBreak(1);
            $section->addText($opis, ['size' => 9]);
            $section->addTextBreak(1);
        }

        $valuta = (string) ($invoice['valuta'] ?? 'RSD');
        $items = $this->resolveItems($invoice);
        $totals = is_array($invoice['totals'] ?? null)
            ? $invoice['totals']
            : $this->totalsFromItems($items, $invoice);

        $obrForSummary = is_array($invoice['obracun'] ?? null) ? $invoice['obracun'] : [];
        $invoiceTip = (string) ($invoice['invoice_type'] ?? '');
        if ($obrForSummary !== [] && in_array($invoiceTip, ['avans', 'privremena', 'konacna'], true)) {
            $this->addObracunSummaryTable($section, $obrForSummary, $valuta, $isUlazna, $invoiceTip);
            $section->addTextBreak(1);
        }

        $section->addText('Stavke', ['bold' => true, 'size' => 10, 'underline' => 'single']);
        $section->addTextBreak(1);
        $this->addItemsTable($section, $items, $valuta);
        $section->addTextBreak(1);
        $this->addTotals($section, $totals, $valuta);

        $section->addTextBreak(2);
        $created = (string) ($invoice['created_at'] ?? now()->format('d.m.Y H:i'));
        $section->addText('Generisano: '.$created, ['italic' => true, 'size' => 8, 'color' => '666666']);
    }

    /**
     * @param  array<string, mixed>  $invoice
     */
    private function addMetaTable(Section $section, array $invoice, bool $isUlazna): void
    {
        $rows = [
            ['Projekat', (string) ($invoice['project_name'] ?? '—')],
            ['Naziv situacije / fakture', (string) ($invoice['naziv_situacije'] ?? '—')],
        ];

        if ($isUlazna) {
            $rows[] = ['Kooperant', (string) ($invoice['kooperant_naziv'] ?? '—')];
        }

        $rows[] = ['Broj računa (BAR)', (string) ($invoice['bar'] ?? '—')];
        $rows[] = ['Datum izdavanja', $this->formatDate($invoice['datum_izdavanja'] ?? null)];
        $rows[] = ['Datum naplate', $this->formatDate($invoice['datum_naplate'] ?? null)];

        if (! $isUlazna) {
            if (! empty($invoice['datum_prometa'])) {
                $rows[] = ['Datum prometa', $this->formatDate($invoice['datum_prometa'])];
            }
            if (! empty($invoice['datum_valuta_placanja'])) {
                $rows[] = ['Valuta plaćanja', $this->formatDate($invoice['datum_valuta_placanja'])];
            }
        }

        if (! empty($invoice['procenat_izvedenih_radova'])) {
            $rows[] = ['Procenat izvedenih radova', $this->formatPercent((float) $invoice['procenat_izvedenih_radova'])];
        }

        $rows[] = ['Valuta', (string) ($invoice['valuta'] ?? 'RSD')];

        if (! empty($invoice['mesto'])) {
            $rows[] = ['Mesto', (string) $invoice['mesto']];
        }

        $table = $section->addTable($this->tableBorder);
        foreach ($rows as [$label, $value]) {
            $row = $table->addRow();
            $row->addCell(2800, ['bgColor' => 'F2F2F2'])->addText($label, ['bold' => true, 'size' => 9]);
            $row->addCell(6200)->addText($value !== '' ? $value : '—', ['size' => 9]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    private function addItemsTable(Section $section, array $items, string $valuta): void
    {
        $table = $section->addTable($this->tableBorder);

        $header = $table->addRow();
        foreach (['Rb', 'Opis', 'Bez PDV', 'PDV %', 'PDV iznos', 'Sa PDV'] as $i => $label) {
            $width = match ($i) {
                0 => 500,
                1 => 3600,
                default => 1100,
            };
            $header->addCell($width)->addText($label, ['bold' => true, 'size' => 8], ['alignment' => $i > 1 ? Jc::END : Jc::START]);
        }

        if ($items === []) {
            $row = $table->addRow();
            $row->addCell(9000, ['gridSpan' => 6])->addText('Nema stavki.', ['italic' => true, 'size' => 9]);

            return;
        }

        foreach ($items as $item) {
            $row = $table->addRow();
            $row->addCell(500)->addText((string) ($item['rb'] ?? ''), ['size' => 9]);
            $row->addCell(3600)->addText((string) ($item['opis'] ?? ''), ['size' => 9]);
            $row->addCell(1100)->addText($this->formatMoney((float) ($item['bezpdv'] ?? 0), $valuta), ['size' => 9], ['alignment' => Jc::END]);
            $row->addCell(1100)->addText($this->formatPercent((float) ($item['pdv_procenat'] ?? 0)), ['size' => 9], ['alignment' => Jc::END]);
            $row->addCell(1100)->addText($this->formatMoney((float) ($item['pdv_iznos'] ?? 0), $valuta), ['size' => 9], ['alignment' => Jc::END]);
            $row->addCell(1100)->addText($this->formatMoney((float) ($item['sa_pdv'] ?? 0), $valuta), ['size' => 9], ['alignment' => Jc::END]);
        }
    }

    /**
     * @param  array<string, mixed>  $totals
     */
    private function addTotals(Section $section, array $totals, string $valuta): void
    {
        $table = $section->addTable([
            'borderSize' => 0,
            'cellMargin' => 60,
        ]);

        foreach ([
            'Ukupno bez PDV' => (float) ($totals['bezpdv'] ?? 0),
            'Ukupno PDV' => (float) ($totals['pdv'] ?? 0),
            'Ukupno sa PDV' => (float) ($totals['sa_pdv'] ?? 0),
        ] as $label => $amount) {
            $row = $table->addRow();
            $row->addCell(7000)->addText($label, ['bold' => true, 'size' => 10], ['alignment' => Jc::END]);
            $row->addCell(2000)->addText($this->formatMoney($amount, $valuta), ['bold' => true, 'size' => 10], ['alignment' => Jc::END]);
        }
    }

    /**
     * @param  array<string, mixed>  $invoice
     * @return array<int, array<string, mixed>>
     */
    private function resolveItems(array $invoice): array
    {
        $items = $invoice['items'] ?? [];
        if (is_array($items) && $items !== []) {
            return $this->normalizeItems($items);
        }

        $obr = is_array($invoice['obracun'] ?? null) ? $invoice['obracun'] : [];
        if ($obr === []) {
            return [];
        }

        return $this->itemsFromObracun(
            $obr,
            (string) ($invoice['invoice_type'] ?? ''),
            ($invoice['direction'] ?? 'izlazna') === 'ulazna',
        );
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return array<int, array<string, mixed>>
     */
    private function normalizeItems(array $rawItems): array
    {
        $items = [];
        $i = 1;
        foreach ($rawItems as $row) {
            if (! is_array($row)) {
                continue;
            }
            $bezpdv = (float) ($row['bezpdv'] ?? 0);
            $pdvPct = (float) ($row['pdv_procenat'] ?? $row['pdv'] ?? 0);
            $opis = trim((string) ($row['opis'] ?? ''));
            if ($opis === '' && abs($bezpdv) < 0.0001) {
                continue;
            }
            $pdvAmount = round($bezpdv * $pdvPct / 100, 2);
            $items[] = [
                'rb' => $row['rb'] ?? $i,
                'opis' => $opis !== '' ? $opis : ('Stavka '.$i),
                'bezpdv' => round($bezpdv, 2),
                'pdv_procenat' => round($pdvPct, 2),
                'pdv_iznos' => $pdvAmount,
                'sa_pdv' => round($bezpdv + $pdvAmount, 2),
                'ukupno_za_placanje' => ! empty($row['ukupno_za_placanje']),
                'opravdan_avans' => ! empty($row['opravdan_avans']),
                'vrednost_situacije' => ! empty($row['vrednost_situacije']),
            ];
            $i++;
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $obr
     */
    private function addObracunSummaryTable(Section $section, array $obr, string $valuta, bool $isUlazna, string $tip): void
    {
        $section->addText('Obračun situacije', ['bold' => true, 'size' => 10, 'underline' => 'single']);
        $section->addTextBreak(1);

        $bruto = (float) ($obr['bruto'] ?? 0);
        $retencija = (float) ($obr['retencija'] ?? 0);
        $oslobodjena = (float) ($obr['oslobodjena_retencija'] ?? 0);
        $zaPlacanje = SituacijaObracunHelper::zaPlacanje($obr);
        $placanjeLabel = $isUlazna ? 'Za isplatu' : 'Za naplatu';

        $rows = [
            ['Vrednost situacije (bruto)', $bruto, false, true],
        ];
        if ($tip === 'avans') {
            $rows[] = [$isUlazna ? 'Zadržavanje pri isplati avansa' : 'Retencija pri naplati avansa', SituacijaObracunHelper::pocetnaRetencijaNaAvansu($obr), false, true];
        } elseif ($tip === 'privremena') {
            $odbitakAvans = (float) ($obr['odbitak_avans_iznos'] ?? 0);
            if (abs($odbitakAvans) > 0.0001) {
                $rows[] = ['Odbija se uplaćen avans', -$odbitakAvans, false, true];
            }
            $depozit = (float) ($obr['depozit_iznos'] ?? $retencija);
            if (abs($depozit) > 0.0001) {
                $rows[] = ['Zadržava se depozit', -$depozit, false, true];
            }
        } elseif ($tip === 'konacna' && abs($oslobodjena) > 0.0001) {
            $rows[] = ['Oslobođen depozit (sa privremenih situacija)', $oslobodjena, false, true];
        }
        $rows[] = [$placanjeLabel, $zaPlacanje, true, true];

        $table = $section->addTable($this->tableBorder);
        foreach ($rows as [$label, $amount, $bold, $always]) {
            if (! $always && abs((float) $amount) < 0.0001) {
                continue;
            }
            $row = $table->addRow();
            $row->addCell(4500, ['bgColor' => $bold ? 'FFF3CD' : 'F2F2F2'])
                ->addText($label, ['bold' => $bold, 'size' => 9]);
            $row->addCell(4500)->addText(
                $this->formatMoney((float) $amount, $valuta),
                ['bold' => $bold, 'size' => 9],
                ['alignment' => Jc::END],
            );
        }
    }

    /**
     * @param  array<string, mixed>  $obr
     * @return array<int, array<string, mixed>>
     */
    private function itemsFromObracun(array $obr, string $tip, bool $isUlazna): array
    {
        return $this->normalizeItems(SituacijaObracunHelper::invoiceLineItems($obr, $tip, $isUlazna));
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $invoice
     * @return array{bezpdv: float, pdv: float, sa_pdv: float}
     */
    private function totalsFromItems(array $items, array $invoice): array
    {
        $bez = 0.0;
        $pdv = 0.0;
        $sa = 0.0;
        foreach ($items as $row) {
            $bez += (float) ($row['bezpdv'] ?? 0);
            $pdv += (float) ($row['pdv_iznos'] ?? 0);
            $sa += (float) ($row['sa_pdv'] ?? 0);
        }

        $obr = is_array($invoice['obracun'] ?? null) ? $invoice['obracun'] : [];
        $zaPlacanje = SituacijaObracunHelper::zaPlacanje($obr);

        if ($items === [] || collect($items)->contains(fn ($row) => ! empty($row['ukupno_za_placanje']))) {
            return [
                'bezpdv' => $zaPlacanje,
                'pdv' => 0.0,
                'sa_pdv' => $zaPlacanje,
            ];
        }

        return [
            'bezpdv' => round($bez, 2),
            'pdv' => round($pdv, 2),
            'sa_pdv' => round($sa, 2),
        ];
    }

    private function tipLabel(string $tip): string
    {
        return match ($tip) {
            'avans' => 'Avans',
            'privremena' => 'Privremena situacija',
            'konacna' => 'Konačna situacija',
            'racun' => 'Račun',
            default => $tip !== '' ? $tip : '—',
        };
    }

    private function formatDate(mixed $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        try {
            if ($value instanceof \DateTimeInterface) {
                return $value->format('d.m.Y');
            }

            return \Carbon\Carbon::parse((string) $value)->format('d.m.Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    private function formatMoney(float $amount, string $valuta): string
    {
        return \App\Support\SituacijaObracunHelper::formatIznosValuta($amount, $valuta);
    }

    private function formatPercent(float $value): string
    {
        return \App\Support\SituacijaObracunHelper::formatProcenat($value) . ' %';
    }
}
