<?php

namespace Tests\Unit\Ponude;

use App\Models\Kategorije\GrupaRadova;
use App\Models\Kategorije\PozicijaRadova;
use App\Models\Kategorije\VrstaRadova;
use App\Models\PartnerKategorijeRadova;
use App\Models\PoslovniPartner;
use App\Services\Ponude\PredlozeniPartneriService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PredlozeniPartneriServiceTest extends TestCase
{
    private PredlozeniPartneriService $service;

    private GrupaRadova $grupa;

    private VrstaRadova $vrsta;

    private PozicijaRadova $pozicija;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createMinimalSchema();
        $this->service = new PredlozeniPartneriService();

        $this->grupa = GrupaRadova::create([
            'naziv' => 'Elektro',
            'opis' => null,
        ]);
        $this->vrsta = VrstaRadova::create([
            'grupa_radova_id' => $this->grupa->id,
            'naziv' => 'Instalacije',
            'opis' => null,
        ]);
        $this->pozicija = PozicijaRadova::create([
            'vrsta_radova_id' => $this->vrsta->id,
            'sifra' => 'E-1',
            'opis' => 'Kabeli',
            'naziv' => 'Kabeli',
        ]);
    }

    public function test_excludes_partners_marked_nije_za_saradnju(): void
    {
        $ok = $this->makePartner('Dobavljač OK', 'ok@test.rs');
        $blocked = $this->makePartner('Blokiran', 'blok@test.rs', [
            'partner_status' => 'nije_za_saradnju',
        ]);

        $this->attachCategory($ok->id, grupa: true);
        $this->attachCategory($blocked->id, grupa: true);

        $rows = $this->service->suggest((int) $this->grupa->id);

        $ids = array_column($rows, 'id');
        $this->assertContains($ok->id, $ids);
        $this->assertNotContains($blocked->id, $ids);
    }

    public function test_ranks_deeper_category_match_higher(): void
    {
        $byGrupa = $this->makePartner('Samo grupa', 'grupa@test.rs');
        $byPozicija = $this->makePartner('Po poziciji', 'poz@test.rs');

        $this->attachCategory($byGrupa->id, grupa: true);
        $this->attachCategory($byPozicija->id, grupa: true, vrsta: true, pozicija: true);

        $rows = $this->service->suggest(
            (int) $this->grupa->id,
            [(int) $this->vrsta->id],
            [(int) $this->pozicija->id]
        );

        $this->assertCount(2, $rows);
        $this->assertSame($byPozicija->id, $rows[0]['id']);
        $this->assertGreaterThan($rows[1]['score'], $rows[0]['score']);
        $this->assertStringContainsString('poziciji', $rows[0]['reasons'][0]);
    }

    public function test_marks_recently_contacted_and_applies_penalty(): void
    {
        $recent = $this->makePartner('Skorašnji', 'recent@test.rs', [
            'email_upiti_last_sent_at' => now()->subDays(3),
            'email_upiti_sent_count' => 1,
        ]);
        $old = $this->makePartner('Stari kontakt', 'old@test.rs', [
            'email_upiti_last_sent_at' => now()->subDays(40),
            'email_upiti_sent_count' => 1,
        ]);

        $this->attachCategory($recent->id, grupa: true, vrsta: true);
        $this->attachCategory($old->id, grupa: true, vrsta: true);

        $rows = $this->service->suggest(
            (int) $this->grupa->id,
            [(int) $this->vrsta->id]
        );

        $byId = collect($rows)->keyBy('id');
        $this->assertTrue($byId[$recent->id]['recently_contacted']);
        $this->assertFalse($byId[$old->id]['recently_contacted']);
        $this->assertLessThan($byId[$old->id]['score'], $byId[$recent->id]['score']);
    }

    public function test_empty_categories_return_empty_list(): void
    {
        $this->assertSame([], $this->service->suggest(null, [], []));
    }

    public function test_drzava_filter_keeps_only_partners_in_that_country(): void
    {
        $srbija = $this->makePartner('Domaći', 'sr@test.rs', ['drzava' => 'Srbija']);
        $nemacka = $this->makePartner('Ino', 'de@test.rs', ['drzava' => 'Nemačka']);

        $this->attachCategory($srbija->id, grupa: true);
        $this->attachCategory($nemacka->id, grupa: true);

        $all = $this->service->suggestionPayload((int) $this->grupa->id);
        $this->assertEqualsCanonicalizing(['Nemačka', 'Srbija'], $all['drzave']);
        $this->assertCount(2, $all['data']);

        $filtered = $this->service->suggest((int) $this->grupa->id, [], [], 10, 'srbija');
        $this->assertCount(1, $filtered);
        $this->assertSame($srbija->id, $filtered[0]['id']);
    }

    private function createMinimalSchema(): void
    {
        foreach ([
            'partner_kategorije_radova',
            'pozicija_radovas',
            'vrsta_radovas',
            'grupa_radovas',
            'lista_ponudas',
            'ponuda_dokuments',
            'ugovor_podizvodjacs',
            'kontakt_osobas',
            'poslovni_partners',
        ] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('poslovni_partners', function (Blueprint $table) {
            $table->id();
            $table->string('naziv');
            $table->string('email')->nullable();
            $table->unsignedInteger('email_upiti_sent_count')->default(0);
            $table->timestamp('email_upiti_last_sent_at')->nullable();
            $table->string('mesto')->nullable();
            $table->string('drzava')->nullable();
            $table->string('pib')->nullable();
            $table->string('identifikacioni_broj')->nullable();
            $table->string('tip')->nullable();
            $table->string('primarna_delatnost')->nullable();
            $table->string('partner_status')->nullable();
            $table->timestamps();
        });

        Schema::create('kontakt_osobas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('partner_id');
            $table->string('ime')->nullable();
            $table->string('prezime')->nullable();
            $table->string('email')->nullable();
            $table->boolean('inactive')->nullable();
            $table->timestamps();
        });

        Schema::create('grupa_radovas', function (Blueprint $table) {
            $table->id();
            $table->string('naziv');
            $table->text('opis')->nullable();
            $table->timestamps();
        });

        Schema::create('vrsta_radovas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('grupa_radova_id');
            $table->string('naziv');
            $table->text('opis')->nullable();
            $table->timestamps();
        });

        Schema::create('pozicija_radovas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vrsta_radova_id');
            $table->string('sifra')->nullable();
            $table->string('opis');
            $table->string('naziv')->nullable();
            $table->timestamps();
        });

        Schema::create('partner_kategorije_radova', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('partner_id');
            $table->unsignedBigInteger('grupa_radova_id')->nullable();
            $table->unsignedBigInteger('vrsta_radova_id')->nullable();
            $table->unsignedBigInteger('pozicija_radova_id')->nullable();
            $table->unsignedBigInteger('podpozicija_radova_id')->nullable();
            $table->timestamps();
        });

        Schema::create('lista_ponudas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('poslovni_partner_id')->nullable();
            $table->string('email_status')->nullable();
            $table->string('finalna')->nullable();
            $table->text('odgovor_tekst')->nullable();
            $table->date('datum_ponude')->nullable();
            $table->timestamps();
        });

        Schema::create('ponuda_dokuments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lista_ponuda_id');
            $table->timestamps();
        });

        Schema::create('ugovor_podizvodjacs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('poslovni_partner_id');
            $table->timestamps();
        });
    }

    private function makePartner(string $naziv, string $email, array $extra = []): PoslovniPartner
    {
        return PoslovniPartner::create(array_merge([
            'naziv' => $naziv,
            'email' => $email,
            'mesto' => 'Beograd',
            'drzava' => 'Srbija',
            'pib' => (string) random_int(100000000, 999999999),
            'identifikacioni_broj' => (string) random_int(10000000, 99999999),
            'tip' => PoslovniPartner::TIP_DOBAVLJAC,
        ], $extra));
    }

    private function attachCategory(int $partnerId, bool $grupa = false, bool $vrsta = false, bool $pozicija = false): void
    {
        PartnerKategorijeRadova::create([
            'partner_id' => $partnerId,
            'grupa_radova_id' => $grupa ? $this->grupa->id : null,
            'vrsta_radova_id' => $vrsta ? $this->vrsta->id : null,
            'pozicija_radova_id' => $pozicija ? $this->pozicija->id : null,
        ]);
    }
}
