<?php

namespace Tests\Feature;

use App\Models\ListaPonuda;
use App\Models\PonudaDokument;
use App\Models\User;
use App\Services\AI\Docling\DoclingClient;
use App\Services\RoleAwareMenuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DirectorVoiceAssistantTest extends TestCase
{
    use RefreshDatabase;

    public function test_director_can_open_page_and_procurement_cannot(): void
    {
        Role::create(['name' => 'Direktor']);
        Role::create(['name' => 'Referent službe nabavke']);
        $director = User::factory()->create();
        $director->assignRole('Direktor');
        $procurement = User::factory()->create();
        $procurement->assignRole('Referent službe nabavke');

        $this->actingAs($director)
            ->get(route('asistent-direktora'))
            ->assertOk()
            ->assertSee('Počni', false);

        $this->actingAs($procurement)
            ->get(route('asistent-direktora'))
            ->assertForbidden();
    }

    public function test_transcribe_requires_audio(): void
    {
        Role::create(['name' => 'Direktor']);
        $director = User::factory()->create();
        $director->assignRole('Direktor');

        $status = $this->actingAs($director)
            ->postJson(route('asistent-direktora.transcribe'), [])
            ->status();

        $this->assertContains($status, [422, 503]);
    }

    public function test_menu_shows_director_assistant_for_director(): void
    {
        Role::create(['name' => 'Direktor']);
        $director = User::factory()->create();
        $director->assignRole('Direktor');

        $keys = collect(app(RoleAwareMenuService::class)->sections($director))
            ->pluck('items')
            ->flatten(1)
            ->pluck('key')
            ->all();

        $this->assertContains('director_assistant', $keys);
    }

    public function test_lists_processed_material_offers_oldest_to_newest(): void
    {
        Role::create(['name' => 'Direktor']);
        $director = User::factory()->create();
        $director->assignRole('Direktor');

        $newer = $this->makeMaterialOffer($director, 'Novi dobavljač', '2026-03-01');
        $older = $this->makeMaterialOffer($director, 'Stari dobavljač', '2024-01-15');
        $this->makeMaterialOffer($director, 'Samo rad', '2023-01-01', materijal: false);

        $response = $this->actingAs($director)
            ->postJson(route('asistent-direktora.ask'), [
                'message' => 'daj mi pristigle ponude za matrijale od najstarijeg datuma',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('intent', 'search_offers')
            ->assertJsonPath('ukupno', 2);

        $this->assertSame($older->id, $response->json('items.0.id'));
        $this->assertSame($newer->id, $response->json('items.1.id'));
        $this->assertStringContainsString('Stari dobavljač', (string) $response->json('answer'));
    }

    public function test_reads_first_listed_pdf(): void
    {
        Role::create(['name' => 'Direktor']);
        $director = User::factory()->create();
        $director->assignRole('Direktor');

        $dir = storage_path('app/director-voice-tests');
        File::ensureDirectoryExists($dir);
        $pdfPath = $dir.'/stara-ponuda.pdf';
        file_put_contents($pdfPath, '%PDF-1.1 test');

        $docling = \Mockery::mock(DoclingClient::class);
        $docling->shouldReceive('enabled')->andReturn(true);
        $docling->shouldReceive('convertFile')->andReturn([
            'text' => 'Ponuda za cement, 12.000 evra, rok 14 dana.',
            'markdown' => 'Ponuda za cement, **12.000** evra, rok 14 dana.',
            'pages' => 1,
            'source' => 'docling',
        ]);
        $this->app->instance(DoclingClient::class, $docling);

        $this->makeMaterialOffer($director, 'Stari dobavljač', '2024-01-15', filename: 'stara-ponuda.pdf', path: $pdfPath);

        $this->actingAs($director)
            ->postJson(route('asistent-direktora.ask'), [
                'message' => 'daj mi pristigle ponude za materijale',
            ])
            ->assertOk();

        $this->actingAs($director)
            ->postJson(route('asistent-direktora.ask'), [
                'message' => 'pročitaj mi prvu ponudu',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('intent', 'read_offer')
            ->assertJsonPath('filename', 'stara-ponuda.pdf')
            ->assertJsonPath('source', 'docling')
            ->assertSee('Ponuda za cement', false);
    }

    public function test_answers_offer_price_and_currency_after_list(): void
    {
        Role::create(['name' => 'Direktor']);
        $director = User::factory()->create();
        $director->assignRole('Direktor');

        $this->makeMaterialOffer($director, 'Put Inzenjering', '2024-01-15');

        $this->actingAs($director)
            ->postJson(route('asistent-direktora.ask'), [
                'message' => 'daj mi pristigle ponude za materijale',
            ])
            ->assertOk();

        $price = $this->actingAs($director)
            ->postJson(route('asistent-direktora.ask'), [
                'message' => 'koja je cena ponude',
            ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('intent', 'ask_offer_price')
            ->assertJsonPath('price', 12000)
            ->assertJsonPath('currency', 'EUR');

        $speak = mb_strtolower((string) $price->json('speak'));
        $this->assertStringContainsString('evro', $speak);
        $this->assertStringContainsString('još pitanja', $speak);

        $currency = $this->actingAs($director)
            ->postJson(route('asistent-direktora.ask'), [
                'message' => 'da li je dinar ili evro',
            ])
            ->assertOk()
            ->assertJsonPath('intent', 'ask_offer_price')
            ->assertJsonPath('currency', 'EUR');

        $this->assertStringContainsString('evro', mb_strtolower((string) $currency->json('speak')));

        $this->actingAs($director)
            ->postJson(route('asistent-direktora.ask'), [
                'message' => 'ko je ponuđač',
            ])
            ->assertOk()
            ->assertJsonPath('intent', 'ask_offer_partner')
            ->assertJsonPath('partner', 'Put Inzenjering');
    }

    private function makeMaterialOffer(
        User $user,
        string $partner,
        string $date,
        bool $materijal = true,
        string $filename = 'ponuda.pdf',
        ?string $path = null,
    ): ListaPonuda {
        $ponuda = ListaPonuda::query()->create([
            'project_id' => 1,
            'user_id' => $user->id,
            'plan_ugovaranja_id' => 1,
            'poslovni_partner_id' => 1,
            'naziv_ponudjaca' => $partner,
            'materijal' => $materijal,
            'radimaterijal' => false,
            'rad' => ! $materijal,
            'datum_ponude' => $date,
            'vrednost_radova' => 12000,
            'valuta_placanja' => 'EUR',
        ]);

        if ($materijal) {
            PonudaDokument::query()->create([
                'lista_ponuda_id' => $ponuda->id,
                'google_file_id' => 'local',
                'filename' => $filename,
                'path' => $path ?: 'local-missing-'.$ponuda->id,
            ]);
        }

        return $ponuda;
    }
}
