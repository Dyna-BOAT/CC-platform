<?php

namespace Tests\Unit;

use App\Models\PlanUgovaranja;
use App\Models\PlanUgovaranjaDocCheck;
use App\Models\User;
use App\Services\PlanUgovaranja\PlanUgovaranjaDocCheckService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PlanUgovaranjaDocCheckServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('plan_ugovaranja_doc_checks');
        Schema::dropIfExists('plan_ugovaranjas');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->string('email')->nullable();
            $table->timestamps();
        });

        Schema::create('plan_ugovaranjas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id')->nullable();
            $table->string('kooperant')->nullable();
            $table->unsignedBigInteger('poslovni_partner_id')->nullable();
            $table->unsignedBigInteger('grupa_radova_id')->nullable();
            $table->unsignedBigInteger('odobrena_document_id')->nullable();
            $table->unsignedBigInteger('odobrena_lista_ponuda_id')->nullable();
            $table->decimal('vrednost_radova', 18, 2)->nullable();
            $table->string('valuta')->nullable();
            $table->date('pocetak_ir')->nullable();
            $table->date('kraj_ir')->nullable();
            $table->string('predlog_ugovaranja')->nullable();
            $table->timestamp('doc_check_confirmed_at')->nullable();
            $table->unsignedBigInteger('doc_check_confirmed_by')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('plan_ugovaranja_doc_checks', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_ugovaranja_id');
            $table->string('check_key', 64);
            $table->string('status', 32)->default('nedostaje');
            $table->string('default_status', 32)->nullable();
            $table->boolean('overridden')->default(false);
            $table->text('note')->nullable();
            $table->unsignedBigInteger('checked_by')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();
            $table->unique(['plan_ugovaranja_id', 'check_key']);
        });

        foreach (['poslovni_partners', 'lista_ponudas', 'ponuda_dokuments', 'grupa_radovas', 'predmer_prepare_drafts'] as $table) {
            Schema::dropIfExists($table);
            Schema::create($table, function (Blueprint $blueprint) use ($table) {
                $blueprint->id();
                if ($table === 'poslovni_partners') {
                    $blueprint->string('naziv')->nullable();
                    $blueprint->string('pib')->nullable();
                }
                if ($table === 'grupa_radovas') {
                    $blueprint->string('naziv')->nullable();
                }
                if ($table === 'predmer_prepare_drafts') {
                    $blueprint->unsignedBigInteger('project_id')->nullable();
                    $blueprint->string('document_type')->nullable();
                    $blueprint->string('status')->nullable();
                    $blueprint->timestamp('confirmed_at')->nullable();
                }
                $blueprint->timestamps();
            });
        }
    }

    public function test_evaluate_defaults_and_confirm_unlocks_gate(): void
    {
        $user = User::query()->create(['name' => 'Tester', 'email' => 't@example.com']);
        $plan = PlanUgovaranja::query()->create([
            'project_id' => 1,
            'kooperant' => 'Partner DOO',
            'grupa_radova_id' => 5,
            'odobrena_lista_ponuda_id' => 9,
            'vrednost_radova' => 1000,
            'valuta' => 'RSD',
            'pocetak_ir' => '2026-01-01',
            'kraj_ir' => '2026-06-01',
        ]);

        $service = new PlanUgovaranjaDocCheckService;
        $rows = collect($service->evaluate($plan))->keyBy('key');

        $this->assertSame('ok', $rows['partner']['status']);
        $this->assertSame('ok', $rows['vrednost_valuta']['status']);
        $this->assertSame('ok', $rows['kategorija']['status']);
        $this->assertSame('nedostaje', $rows['saglasnost']['status']);
        $this->assertFalse($service->allRequiredPassed($plan));

        $payload = [];
        foreach (PlanUgovaranjaDocCheckService::CHECKS as $def) {
            $payload[] = [
                'key' => $def['key'],
                'status' => $def['key'] === 'saglasnost' || $def['key'] === 'predmer_projekta'
                    ? PlanUgovaranjaDocCheck::STATUS_NE_VAZHI
                    : PlanUgovaranjaDocCheck::STATUS_OK,
                'note' => in_array($def['key'], ['saglasnost', 'predmer_projekta'], true)
                    ? 'Nije potrebno za ovaj paket'
                    : null,
            ];
        }

        $service->confirm($plan, $payload, $user);
        $plan->refresh();

        $this->assertNotNull($plan->doc_check_confirmed_at);
        $this->assertTrue($service->allRequiredPassed($plan));
        $this->assertSame(count(PlanUgovaranjaDocCheckService::CHECKS), PlanUgovaranjaDocCheck::query()->count());
    }
}
