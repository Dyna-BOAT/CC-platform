<?php

namespace Tests\Unit;

use App\Imports\PoslovniPartnerKontaktImport;
use App\Models\PoslovniPartner;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PoslovniPartnerKontaktImportTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('kontakt_osobas');
        Schema::dropIfExists('poslovni_partners');

        Schema::create('poslovni_partners', function (Blueprint $table) {
            $table->id();
            $table->string('naziv')->nullable();
            $table->string('email')->nullable();
            $table->string('pib')->nullable();
            $table->string('identifikacioni_broj')->nullable();
            $table->string('mesto')->nullable();
            $table->string('drzava')->nullable();
            $table->string('tip')->nullable();
            $table->json('tip_partnera')->nullable();
            $table->json('delatnost')->nullable();
            $table->text('primarna_delatnost')->nullable();
            $table->string('partner_status')->nullable();
            $table->text('partner_status_komentar')->nullable();
            $table->unsignedBigInteger('subcategory_id')->nullable();
            $table->unsignedInteger('broj_dana_placanja')->nullable();
            $table->date('datum_placanja')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('kontakt_osobas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('partner_id');
            $table->string('ime')->nullable();
            $table->string('prezime')->nullable();
            $table->string('email')->nullable();
            $table->string('telefon')->nullable();
            $table->string('pozicija')->nullable();
            $table->timestamps();
        });
    }

    public function test_prazna_lokacija_i_pib_ne_odbijaju_red(): void
    {
        $import = new PoslovniPartnerKontaktImport(null);
        $import->collection(collect([
            [
                'partner_naziv' => 'Firma bez lokacije',
                'partner_mesto' => '',
                'partner_drzava' => '',
                'partner_pib' => '',
                'partner_identifikacioni_broj' => '',
            ],
        ]));

        $result = $import->result();
        $this->assertSame([], $result['errors']);
        $this->assertSame(1, $result['partners_created']);
        $this->assertDatabaseHas('poslovni_partners', [
            'naziv' => 'Firma bez lokacije',
            'pib' => null,
        ]);
    }

    public function test_postojeci_partner_se_ne_menja(): void
    {
        PoslovniPartner::query()->create([
            'naziv' => 'Stari naziv',
            'pib' => '123456789',
            'mesto' => 'Beograd',
            'drzava' => 'Srbija',
        ]);

        $import = new PoslovniPartnerKontaktImport(null);
        $import->collection(collect([
            [
                'partner_naziv' => 'Novi naziv',
                'partner_pib' => '123456789',
                'partner_mesto' => 'Zagreb',
                'partner_drzava' => 'Hrvatska',
                'kontakt_ime' => 'Novi kontakt',
            ],
        ]));

        $srpski = PoslovniPartner::query()->where('drzava', 'Srbija')->where('pib', '123456789')->first();
        $this->assertSame('Stari naziv', $srpski->naziv);
        $this->assertSame('Beograd', $srpski->mesto);
        $this->assertSame(0, $srpski->kontakti()->count());

        $hrvatski = PoslovniPartner::query()->where('drzava', 'Hrvatska')->where('pib', '123456789')->first();
        $this->assertNotNull($hrvatski);
        $this->assertSame('Novi naziv', $hrvatski->naziv);
        $this->assertSame(1, $import->result()['partners_created']);
        $this->assertSame(0, $import->result()['partners_skipped']);
    }

    public function test_isti_broj_u_istoj_drzavi_se_ne_menja(): void
    {
        PoslovniPartner::query()->create([
            'naziv' => 'Stari naziv',
            'pib' => '123456789',
            'mesto' => 'Zagreb',
            'drzava' => 'Hrvatska',
        ]);

        $import = new PoslovniPartnerKontaktImport(null);
        $import->collection(collect([
            [
                'partner_naziv' => 'Drugi naziv',
                'partner_pib' => '123456789',
                'partner_drzava' => 'Republika Hrvatska',
                'partner_mesto' => 'Split',
            ],
        ]));

        $this->assertSame(1, PoslovniPartner::query()->count());
        $this->assertSame('Stari naziv', PoslovniPartner::query()->first()->naziv);
        $this->assertSame('Zagreb', PoslovniPartner::query()->first()->mesto);
        $this->assertSame(1, $import->result()['partners_skipped']);
    }

    public function test_red_bez_naziva_i_pib_ostaje_greska(): void
    {
        $import = new PoslovniPartnerKontaktImport(null);
        $import->collection(collect([
            [
                'partner_naziv' => '',
                'partner_mesto' => 'Zagreb',
            ],
        ]));

        $this->assertSame(0, PoslovniPartner::query()->count());
        $this->assertNotEmpty($import->result()['errors']);
    }
}
