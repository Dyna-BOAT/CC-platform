<?php

namespace App\Services\Tender;

/**
 * Mapira naziv fajla / sheetova na grupu radova (za analizu po grupama).
 */
class TenderWorkGroupMapper
{
    /** @var list<array{code: string, label: string, patterns: list<string>}> */
    private const GROUPS = [
        [
            'code' => 'AG',
            'label' => 'AG / Građevinski radovi',
            'patterns' => ['/_ag_', ' ag_', 'ag rad', 'zemljan', 'betonsk', 'armira', 'zidarsk', 'hidroizol', 'termoizol', 'suvomonta', 'stolarii', 'stolarij', 'bravar', 'kerami', 'podopolag', 'kamenorez', 'molersk', 'fasaders', 'razni rad'],
        ],
        [
            'code' => 'HVAC',
            'label' => 'HVAC / Termotehnika',
            'patterns' => ['hvac', 'ventilac', 'klimatiz', 'termo', 'energetski blok', 'automatska regul'],
        ],
        [
            'code' => 'EE',
            'label' => 'EE / Elektroenergetske instalacije',
            'patterns' => ['/_ee_', ' ee_', 'elektro', 'gromobran', 'ats', 'dea', 'razvod'],
        ],
        [
            'code' => 'VIK',
            'label' => 'ViK / Hidrotehnika',
            'patterns' => ['hidro', 'vodovod', 'kanaliz', 'vik', 'glavni_vk'],
        ],
        [
            'code' => 'TKS',
            'label' => 'TKS / Slabostruje',
            'patterns' => ['tks', 'sks', 'strukturn', 'video obezbed', 'video nadzor'],
        ],
        [
            'code' => 'FP',
            'label' => 'Dojava požara / CO',
            'patterns' => ['dojava', 'požar', 'pozar', 'detekcija co', 'protivpozar'],
        ],
        [
            'code' => 'SAO',
            'label' => 'Saobraćajnice',
            'patterns' => ['saobracajn', 'saobraćajn', 'staze', 'plato'],
        ],
        [
            'code' => 'SIG',
            'label' => 'Saobraćajna signalizacija',
            'patterns' => ['signalizac', 'saobr.sig', 'saobr_sig'],
        ],
        [
            'code' => 'ZEL',
            'label' => 'Uređenje i zelenilo',
            'patterns' => ['zelenil', 'uređenje', 'uredjenje', 'pejza'],
        ],
        [
            'code' => 'SEC',
            'label' => 'Obezbeđenje',
            'patterns' => ['obezbed', 'obezbjed', 'security', 'tj'],
        ],
        [
            'code' => 'OPSTI',
            'label' => 'Opšti / zajednički dokumenti',
            'patterns' => ['opsti', 'opšti', 'rekapitul', 'naslovn', 'ponuda_', 'ju ', 'opsti uslov', 'tehnički opis', 'tehnicki opis'],
        ],
    ];

    /**
     * @param  list<string>|null  $sheets
     * @return array{code: string, label: string}
     */
    public function resolve(string $filename, ?array $sheets = null): array
    {
        $hay = mb_strtolower($filename.' '.implode(' ', $sheets ?? []));
        // Normalizuj razmake / underscore
        $hay = str_replace(['-', '.'], ['_', '_'], $hay);

        foreach (self::GROUPS as $group) {
            foreach ($group['patterns'] as $pattern) {
                if (str_contains($hay, mb_strtolower($pattern))) {
                    return ['code' => $group['code'], 'label' => $group['label']];
                }
            }
        }

        return ['code' => 'OSTALO', 'label' => 'Ostalo / nerasvrstano'];
    }

    /**
     * @return list<array{code: string, label: string}>
     */
    public function all(): array
    {
        return array_map(
            fn ($g) => ['code' => $g['code'], 'label' => $g['label']],
            self::GROUPS
        );
    }
}
