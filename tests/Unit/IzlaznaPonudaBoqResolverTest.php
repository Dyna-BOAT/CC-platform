<?php

namespace Tests\Unit;

use App\Models\Project;
use App\Services\Predmer\IzlaznaPonudaBoqResolver;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class IzlaznaPonudaBoqResolverTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('tender_ponudas');
        Schema::dropIfExists('offer_comparison_izlazna_drafts');
        Schema::dropIfExists('tenders');
        Schema::dropIfExists('projects');

        Schema::create('projects', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->unsignedBigInteger('tender_id')->nullable();
            $table->timestamps();
        });

        Schema::create('tenders', function (Blueprint $table) {
            $table->id();
            $table->string('name')->nullable();
            $table->timestamps();
        });

        Schema::create('tender_ponudas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tender_id');
            $table->string('prihvacena')->nullable();
            $table->unsignedInteger('verzija_br')->nullable();
            $table->unsignedBigInteger('izlazna_draft_id')->nullable();
            $table->timestamps();
        });

        Schema::create('offer_comparison_izlazna_drafts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tender_ponuda_id')->nullable();
            $table->string('predmer_disk_path')->nullable();
            $table->string('predmer_original_name')->nullable();
            $table->string('predracun_disk_path')->nullable();
            $table->string('predracun_original_name')->nullable();
            $table->json('snapshot_json')->nullable();
            $table->timestamps();
        });
    }

    public function test_resolve_returns_empty_without_prihvacena_ponuda(): void
    {
        $project = Project::query()->create([
            'name' => 'P1',
            'tender_id' => null,
        ]);

        $resolved = (new IzlaznaPonudaBoqResolver)->resolve($project);

        $this->assertNull($resolved['ponuda']);
        $this->assertNull($resolved['predmer']);
    }
}
