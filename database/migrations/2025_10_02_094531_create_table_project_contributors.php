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
        Schema::create('project_contributors', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->timestamps();
        });

            DB::table('project_contributors')->insert([
            ['name' => 'Client / Investitor, Narucialc', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Client Representative', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Project Manager / Menadžer projekta', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Project Coordinator / Koordinator projekta', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Lead Engineer / Odgovorni inženjer', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Project Engineer / Inženjer na projektu', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Architect', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Structural Engineer ', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'MEP Engineer', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Civil Engineer', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Quantity Surveyor', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Cost Consultant', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Contractor / Izvođač radova', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Main Contractor / Odogovorni izvođeč', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Subcontractor', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Supplier', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Consultant / Savetnik naručioca', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Legal Advisor / Pravni zastupnik', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Financial Advisor', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Regulatory Authority', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Community Representative', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Environmental Consultant', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Health and Safety Officer / BZnR koordinator', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Quality Assurance Manager', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Supervisor / Nadzor', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Foreman', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Development Manager', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Cosultant', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Building Contractor', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Main Constractor', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Designer', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Site Manager', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Construction Manager', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Civil Works Contractor', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Desing-Build Contractor', 'created_at' => now(), 'updated_at' => now()],
            ['name' => 'Coordinator for Safety and Health Matters / BZnR Glavnog izvođača', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('project_contributors');
    }
};
