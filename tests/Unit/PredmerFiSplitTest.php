<?php

namespace Tests\Unit;

use App\Support\PredmerFiSplit;
use PHPUnit\Framework\TestCase;

class PredmerFiSplitTest extends TestCase
{
    public function test_different_slot_fi_is_returned(): void
    {
        $meta = [
            'izbor_fi' => [
                '9' => [
                    'margin_percent' => 8,
                    'source' => 'pecat',
                    'slots' => [
                        'rad' => ['bid_id' => 1, 'margin_percent' => 5],
                        'materijal' => ['bid_id' => 2, 'margin_percent' => 8],
                    ],
                ],
            ],
        ];

        $diff = PredmerFiSplit::differingMargins($meta, 9, 1, 2, 5);

        $this->assertSame(['rad' => 5.0, 'materijal' => 8.0], $diff);
    }

    public function test_same_fi_hides_the_breakdown(): void
    {
        $meta = [
            'izbor_fi' => [
                '9' => [
                    'margin_percent' => 5,
                    'source' => 'izbor',
                    'slots' => [
                        'rad' => ['bid_id' => 1, 'margin_percent' => 5],
                        'materijal' => ['bid_id' => 2, 'margin_percent' => 5],
                    ],
                ],
            ],
        ];

        $this->assertNull(PredmerFiSplit::differingMargins($meta, 9, 1, 2, 5));
        $this->assertSame(
            ['rad' => 5.0, 'materijal' => 5.0],
            PredmerFiSplit::margins($meta, 9, 1, 2, 5)
        );
    }

    public function test_objedinjena_izmena_predmera_sklanja_podelu(): void
    {
        $meta = [
            'izbor_fi' => [
                '9' => [
                    'margin_percent' => 12,
                    'source' => 'predmer_fi_objedinjeno',
                    'slots' => [
                        'rad' => ['bid_id' => 1, 'margin_percent' => 5],
                        'materijal' => ['bid_id' => 2, 'margin_percent' => 8],
                    ],
                ],
            ],
            'predmer_jc_izmena' => [
                '9' => ['source' => 'objedinjeno', 'cena' => 100],
            ],
        ];

        $this->assertTrue(PredmerFiSplit::isObjedinjeno($meta, 9));
        $this->assertNull(PredmerFiSplit::differingMargins($meta, 9, 1, 2, 5));
    }

    public function test_stamp_keeps_the_other_slots_fi(): void
    {
        $slots = PredmerFiSplit::recordStamp([
            'margin_percent' => 5,
            'slots' => [
                'rad' => ['bid_id' => 1, 'margin_percent' => 5],
                'materijal' => ['bid_id' => 2, 'margin_percent' => 5],
            ],
        ], 'materijal', 2, 8, 1, 2, 5);

        $this->assertSame(5.0, $slots['rad']['margin_percent']);
        $this->assertSame(8.0, $slots['materijal']['margin_percent']);
    }

    public function test_old_pecat_without_slots_uses_tep_for_the_other_role(): void
    {
        $meta = [
            'izbor_fi' => [
                '4' => [
                    'margin_percent' => 8,
                    'source' => 'pecat',
                ],
            ],
            'pecat_linije' => [
                '4' => [
                    'bid_id' => 1,
                    'margin_percent' => 8,
                ],
            ],
        ];

        $this->assertSame(
            ['rad' => 8.0, 'materijal' => 5.0],
            PredmerFiSplit::differingMargins($meta, 4, 1, 2, 5)
        );
    }
}
