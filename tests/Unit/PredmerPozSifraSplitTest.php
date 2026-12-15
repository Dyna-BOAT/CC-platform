<?php

namespace Tests\Unit;

use App\Models\OfferComparisonLine;
use App\Services\Finance\OdobrenaPonudaKolicinaExtractor;
use App\Services\Predmer\PredmerExcelReader;
use App\Services\Predmer\PredmerRowNormalizer;
use App\Support\PredmerSifra;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

class PredmerPozSifraSplitTest extends TestCase
{
    public function test_hierarchical_sifra_detection(): void
    {
        $this->assertTrue(PredmerSifra::isHierarchical('7.1'));
        $this->assertTrue(PredmerSifra::isHierarchical('7.1.2'));
        $this->assertFalse(PredmerSifra::isHierarchical('7'));
        $this->assertFalse(PredmerSifra::isHierarchical('RB-1'));
        $this->assertFalse(PredmerSifra::isHierarchical(null));
    }

    public function test_normalizer_keeps_rb_and_hierarchical_poz_apart(): void
    {
        $n = new PredmerRowNormalizer;
        $row = $n->normalize([
            'redni_broj' => '1',
            'poz' => '7.1',
            'opis' => 'Granitna keramika',
            'jedinica_mere' => 'm2',
            'kolicina' => 12,
        ]);

        $this->assertNotNull($row);
        $this->assertSame('1', $row['redni_broj_pozicije']);
        $this->assertSame('7.1', $row['pozicija_predmera']);
        $this->assertSame('7.1', $row['sifra']);
        $this->assertSame('Granitna keramika', $row['opis_aktivnosti']);
    }

    public function test_normalizer_does_not_copy_plain_rb_into_sifra(): void
    {
        $n = new PredmerRowNormalizer;
        $row = $n->normalize([
            'poz' => '5',
            'opis' => 'Iskop zemlje',
            'jedinica_mere' => 'm3',
            'kolicina' => 20,
        ]);

        $this->assertNotNull($row);
        $this->assertSame('5', $row['pozicija_predmera']);
        $this->assertNull($row['sifra']);
    }

    public function test_extractor_map_cells_stores_both_poz_and_sifra(): void
    {
        $extractor = (new ReflectionClass(OdobrenaPonudaKolicinaExtractor::class))->newInstanceWithoutConstructor();
        $m = new ReflectionMethod($extractor, 'mapCellsToRow');
        $m->setAccessible(true);

        $row = $m->invoke($extractor, [
            'redni_broj' => '1',
            'poz' => '7.1',
            'opis' => 'Granitna keramika 60x60',
            'jm' => 'm2',
            'kolicina' => 10,
        ]);

        $this->assertIsArray($row);
        $this->assertSame('7.1', $row['sifra']);
        $this->assertSame('7.1', $row['pozicija_predmera']);
        $this->assertSame('1', $row['redni_broj']);
        $this->assertSame('Granitna keramika 60x60', $row['opis']);
    }

    public function test_extractor_does_not_use_rb_as_sifra(): void
    {
        $extractor = (new ReflectionClass(OdobrenaPonudaKolicinaExtractor::class))->newInstanceWithoutConstructor();
        $m = new ReflectionMethod($extractor, 'mapCellsToRow');
        $m->setAccessible(true);

        $row = $m->invoke($extractor, [
            'redni_broj' => '3',
            'opis' => 'Nasip šljunka',
            'jm' => 'm3',
            'kolicina' => 8,
        ]);

        $this->assertIsArray($row);
        $this->assertNull($row['sifra']);
        $this->assertSame('3', $row['pozicija_predmera']);
        $this->assertSame('3', $row['redni_broj']);
    }

    public function test_excel_reader_maps_rb_and_sifra_to_separate_keys(): void
    {
        $reader = new PredmerExcelReader;
        $canonical = new ReflectionMethod($reader, 'canonicalKey');
        $canonical->setAccessible(true);
        $build = new ReflectionMethod($reader, 'buildColumnMap');
        $build->setAccessible(true);

        $this->assertSame('redni_broj', $canonical->invoke($reader, 'r_br', 'R.br.'));
        $this->assertSame('poz', $canonical->invoke($reader, 'poz', 'POZ'));
        $this->assertSame('sifra', $canonical->invoke($reader, 'sifra', 'Šifra'));

        $map = $build->invoke($reader, ['R.br.', 'POZ', 'Opis', 'JM', 'Količina']);
        $this->assertSame(0, $map['redni_broj']);
        $this->assertSame(1, $map['poz']);
        $this->assertSame(2, $map['opis']);
        $this->assertNull($map['sifra']);
    }

    public function test_excel_reader_does_not_guess_amount_columns_beside_opis(): void
    {
        $reader = new PredmerExcelReader;
        $build = new ReflectionMethod($reader, 'buildColumnMap');
        $build->setAccessible(true);

        $map = $build->invoke($reader, ['Opis', 'Napomena', 'A', 'B', 'C']);

        $this->assertSame(0, $map['opis']);
        $this->assertNull($map['jm']);
        $this->assertNull($map['kolicina']);
        $this->assertNull($map['cena']);
        $this->assertNull($map['ukupno']);
    }

    public function test_excel_reader_keeps_cena_per_jm_as_price_and_recognizes_positions(): void
    {
        $reader = new PredmerExcelReader;
        $build = new ReflectionMethod($reader, 'buildColumnMap');
        $build->setAccessible(true);
        $headersMethod = new ReflectionMethod($reader, 'headers');
        $headersMethod->setAccessible(true);
        $assocMethod = new ReflectionMethod($reader, 'assoc');
        $assocMethod->setAccessible(true);
        $apply = new ReflectionMethod($reader, 'applyColumnMap');
        $apply->setAccessible(true);
        $score = new ReflectionMethod($reader, 'scoreHeaderRow');
        $score->setAccessible(true);

        $headers = ['Opis', 'J.m.', 'Količina', 'Cena/j.m.'];
        $map = $build->invoke($reader, $headers);
        $this->assertSame(1, $map['jm']);
        $this->assertSame(2, $map['kolicina']);
        $this->assertSame(3, $map['cena']);

        $values = ['Keramičke pločice', 'm2', 12, 1500];
        $assoc = $assocMethod->invoke($reader, $headersMethod->invoke($reader, $headers), $headers, $values);
        $mapped = $apply->invoke($reader, $assoc, $values, $map);
        $normalized = (new PredmerRowNormalizer)->normalize($mapped);

        $this->assertSame('m2', $normalized['jedinica_mere']);
        $this->assertSame(12.0, $normalized['kolicina']);
        $this->assertSame(1500.0, $normalized['cena']);
        $this->assertSame(4, $score->invoke($reader, ['Opis', 'Količina', 'Cena/j.m.']));

        $line = new OfferComparisonLine([
            'opis' => $normalized['opis_aktivnosti'],
            'jm' => $normalized['jedinica_mere'],
            'predmer_kolicina' => $normalized['kolicina'],
        ]);
        $this->assertTrue($line->isObradaPosition());
    }

    public function test_obracun_po_unutar_opisa_ostaje_pozicija(): void
    {
        $line = new OfferComparisonLine([
            'opis' => 'Nabavka, transport i isporuka armaturnih koševa za šipove. Obračun po stvarno ugrađenoj količini armature.',
            'jm' => 'kg',
            'predmer_kolicina' => 56000,
        ]);

        $this->assertTrue($line->isObradaPosition());
        $this->assertFalse(OfferComparisonLine::opisIsMeasurementClause((string) $line->opis));
    }

    public function test_samostalan_red_obracun_po_sa_jm_je_pozicija(): void
    {
        $line = new OfferComparisonLine([
            'opis' => 'Obračun po m3',
            'jm' => 'm3',
            'predmer_kolicina' => 10,
        ]);

        $this->assertTrue($line->isObradaPosition());
        $this->assertTrue(OfferComparisonLine::opisIsMeasurementClause((string) $line->opis));
    }

    public function test_opis_koji_se_zavrsava_sa_ukupno_ostaje_pozicija(): void
    {
        $line = new OfferComparisonLine([
            'opis' => 'SVEGA IZRADA ŠIPOVA ukupno',
            'jm' => 'm',
            'predmer_kolicina' => 50,
        ]);

        $this->assertTrue($line->isObradaPosition());
    }
}
