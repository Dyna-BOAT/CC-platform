<?php

namespace Tests\Unit;

use App\Services\Predmer\PredmerDinamikaMatcher;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;

class PredmerDinamikaMatcherTest extends TestCase
{
    public function test_unique_pozicija_links_existing_dinamika(): void
    {
        $m = new PredmerDinamikaMatcher;
        $dinamika = new Collection([
            $this->din(11, 'ViK cevi', grupa: 1, vrsta: 2, pozicija: 30),
            $this->din(12, 'Neki drugi rad', grupa: 1, vrsta: 3, pozicija: 40),
        ]);

        $row = $m->matchRow([
            'opis_aktivnosti' => 'Potpuno drugi opis predmera',
            'sifra' => 'X.9',
            'grupa_radova_id' => 1,
            'vrsta_radova_id' => 2,
            'pozicija_radova_id' => 30,
        ], $dinamika);

        $this->assertSame('link', $row['match_action']);
        $this->assertSame(11, $row['match_dinamika_id']);
        $this->assertGreaterThanOrEqual(PredmerDinamikaMatcher::LINK_SCORE, $row['match_score']);
    }

    public function test_falls_back_to_vrsta_when_pozicija_has_no_dinamika(): void
    {
        $m = new PredmerDinamikaMatcher;
        $dinamika = new Collection([
            $this->din(21, 'Instalacija vode', grupa: 1, vrsta: 2, pozicija: null),
        ]);

        $row = $m->matchRow([
            'opis_aktivnosti' => 'Nova pozicija u istoj vrsti',
            'grupa_radova_id' => 1,
            'vrsta_radova_id' => 2,
            'pozicija_radova_id' => 99,
        ], $dinamika);

        $this->assertSame('link', $row['match_action']);
        $this->assertSame(21, $row['match_dinamika_id']);
    }

    public function test_multiple_in_grupa_need_opis_to_auto_link(): void
    {
        $m = new PredmerDinamikaMatcher;
        $dinamika = new Collection([
            $this->din(31, 'Iskop zemlje', grupa: 5),
            $this->din(32, 'Nasip šljunka', grupa: 5),
        ]);

        $row = $m->matchRow([
            'opis_aktivnosti' => 'Potpuno nevezan opis',
            'grupa_radova_id' => 5,
        ], $dinamika);

        $this->assertSame('create', $row['match_action']);
    }

    public function test_opis_picks_best_among_same_vrsta(): void
    {
        $m = new PredmerDinamikaMatcher;
        $dinamika = new Collection([
            $this->din(41, 'Montaža PVC cevi', grupa: 1, vrsta: 8),
            $this->din(42, 'Ugradnja slavina', grupa: 1, vrsta: 8),
        ]);

        $row = $m->matchRow([
            'opis_aktivnosti' => 'Montaža PVC cevi DN110',
            'grupa_radova_id' => 1,
            'vrsta_radova_id' => 8,
        ], $dinamika);

        $this->assertSame(41, $row['match_dinamika_id']);
        $this->assertSame('link', $row['match_action']);
    }

    public function test_no_dinamika_in_category_creates_new(): void
    {
        $m = new PredmerDinamikaMatcher;
        $dinamika = new Collection([
            $this->din(51, 'Fasada', grupa: 9, vrsta: 10),
        ]);

        $row = $m->matchRow([
            'opis_aktivnosti' => 'Fasada aluminijum',
            'grupa_radova_id' => 1,
            'vrsta_radova_id' => 2,
        ], $dinamika);

        $this->assertSame('create', $row['match_action']);
        $this->assertNull($row['match_dinamika_id']);
        $this->assertSame([], $row['match_candidates']);
    }

    private function din(
        int $id,
        string $opis,
        ?int $grupa = null,
        ?int $vrsta = null,
        ?int $pozicija = null,
        ?int $pod = null
    ): object {
        return (object) [
            'id' => $id,
            'sifra' => (string) $id,
            'sifra_ugovaranja' => (string) $id,
            'pozicija_predmera' => null,
            'opis_radova' => $opis,
            'grupa_radova_id' => $grupa,
            'vrsta_radova_id' => $vrsta,
            'pozicija_radova_id' => $pozicija,
            'podpozicija_radova_id' => $pod,
            'jedinica_mere' => 'm',
            'kolicina' => 1,
        ];
    }
}
