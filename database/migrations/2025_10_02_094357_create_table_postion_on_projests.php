<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('position_on_projects', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

        DB::table('position_on_projects')->insert([
            ['name' => 'Project Director', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Deputy Project Director', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Chief Engineer / PM', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Structural Engineer', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'HVAC Engineer & Lift', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'LV Electrical Engineer', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Design Manager', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'ULV Electrical Engineer', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'W&S Manager', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Traffic Engineer', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Planning Manager', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Cost and Commercial Manager', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Document Controller', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Responsible Contractor', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'odgovorni izvođač radova', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'šef gradilišta', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'geodeta', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Tehnički direktor', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'COO', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Odgovorni izvodjač radova', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Odgovorni izvođač radova sprinkler instalacija', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Odgovorni izvodjač VIK radova', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Planiranje i Analiza', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Odgovorni izvodjač radova za jaku struju', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Odgovorni izvodjač radova za slabu struju', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Odgovorni izvodjač radova za dojavu požara', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Odgovorni izvodjač za HVAC radove', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Koordinator za ViK radove', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Rukovodilac radova Lamela A i B', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Koordinator projekta', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Projektni inženjer (AG/ Tehnička dokumentacija)', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Projektni inženjer (Gradilišna dokumentacija)', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Document Control', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Tehnička priprema', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Kordinator razrade AG projekta (fasada)', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Kordinator BZNR', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Lice za BZNR', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Kordinator IMS', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Vodeći Konsultant', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Projekat Arhitekture I Arhitektonski projekat Trafo-stanice', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Projekat Konstrukcije', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Projekat hidrotehničkih instalacija', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Projekat Elektroenergetskig instalacija, Elektroenergetskih instalacija - toplotne podstanice', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Napajanje i upravljanje sistemom za odvođenje dima i toplote iz garažnog prostora i stepenišnog prostora', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Projekat telekomunikacionih i signalnih instalacija', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Projekat stabilne instalacije automatske dojave požara i detekcije CO', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Projekat video nadzora', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Projekat mašinskih instalacija - termotehničkih instalacija', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Projekat mašinskih instalacija - toplotne podstanice', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Projekat mašinskih instalacija - sprinkler sistema za gašenje požara', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Projekat mašinskih instalacija - projekat putničkih liftova', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Projekat mašinskih instalacija - projekat ventilacija i odimljavanja garaže', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Projekat saobraćaja i saobraćajne signalizacije', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Projekat spoljašnjeg uređenja sa sinhron planom instalacija i priključaka, pejzažna arhitektura i hortikultura', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Projekat pripremnih radova - projekat obezbeđenja temeljne jame i susednih objekata', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Projekat pripremnih radova - projekat rušenja', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Glavni projekat zaštite od požara', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('postion_on_projests');
    }
};
