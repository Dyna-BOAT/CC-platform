<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

class NalogExport implements FromArray, WithHeadings
{
    protected array $rows;
    public function __construct(array $rows) { $this->rows = $rows; }
    public function array(): array { return $this->rows; }
    public function headings(): array {
        return ['Red. Br.', 'Naziv materijala / opreme (opis, standard, dimenzije i sl.)', 'Jedinica mere', 'Količina', 'Napomena'];
    }
}