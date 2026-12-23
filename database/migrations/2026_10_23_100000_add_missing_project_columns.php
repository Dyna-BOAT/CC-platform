<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('projects')) {
            return;
        }

        Schema::table('projects', function (Blueprint $table) {
            if (! Schema::hasColumn('projects', 'zavodni_broj')) {
                $table->string('zavodni_broj')->nullable();
            }
            if (! Schema::hasColumn('projects', 'tender_id')) {
                $table->unsignedBigInteger('tender_id')->nullable();
            }
            if (! Schema::hasColumn('projects', 'drzava')) {
                $table->string('drzava')->nullable();
            }
            if (! Schema::hasColumn('projects', 'grad')) {
                $table->string('grad')->nullable();
            }
            if (! Schema::hasColumn('projects', 'adresa')) {
                $table->string('adresa')->nullable();
            }
            if (! Schema::hasColumn('projects', 'projektant')) {
                $table->text('projektant')->nullable();
            }
            if (! Schema::hasColumn('projects', 'izvodjac_radova')) {
                $table->text('izvodjac_radova')->nullable();
            }
            if (! Schema::hasColumn('projects', 'status')) {
                $table->string('status')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('projects')) {
            return;
        }

        Schema::table('projects', function (Blueprint $table) {
            foreach ([
                'zavodni_broj',
                'tender_id',
                'drzava',
                'grad',
                'adresa',
                'projektant',
                'izvodjac_radova',
                'status',
            ] as $column) {
                if (Schema::hasColumn('projects', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
