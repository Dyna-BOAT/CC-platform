<?php

namespace Tests\Unit\DocumentAi;

use App\Services\DocumentAi\BoqOpisNormalizer;
use PHPUnit\Framework\TestCase;

class BoqOpisNormalizerTest extends TestCase
{
    public function test_fixes_nosac_and_duzine_ocr(): void
    {
        $n = new BoqOpisNormalizer;

        $this->assertSame(
            'Svetla visina do glavnog nosača',
            $n->clean('Svetla visina do glavnog nosaa')
        );
        $this->assertSame(
            '4. glavni nosač T80',
            $n->clean('4. glavni nosaé T80')
        );
        $this->assertSame(
            '6. sekundarni nosač T60',
            $n->clean('6. sekundarni nosaéT60')
        );
        $this->assertSame('Dužine', $n->clean('duZine'));
    }

    public function test_dimension_line_becomes_readable(): void
    {
        $n = new BoqOpisNormalizer;
        $this->assertSame(
            'Dimenzije objekta 37.1 m × 10.6 m',
            $n->clean('37.1m X 10.6m')
        );
    }

    public function test_strips_izvor_suffix_and_labels(): void
    {
        $n = new BoqOpisNormalizer;
        $this->assertSame(
            'Ukupna površina objekta',
            $n->clean('Ukupna površina objekta odobrena_ponuda')
        );
        $this->assertSame('odobrene pozicije', BoqOpisNormalizer::izvorLabel('odobrena_ponuda'));
        $this->assertSame('ručno', BoqOpisNormalizer::izvorLabel('rucno'));
    }
}
