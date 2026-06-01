<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('project_weekly_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->date('week_start');
            $table->date('week_end');
            $table->text('rezime_nedelje')->nullable();
            $table->text('vreme_uslovi')->nullable();
            $table->text('odstupanja')->nullable();
            $table->text('bznr_kvalitet')->nullable();
            $table->text('plan_naredne_nedelje')->nullable();
            $table->string('drive_file_path')->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['project_id', 'week_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_weekly_reports');
    }
};
