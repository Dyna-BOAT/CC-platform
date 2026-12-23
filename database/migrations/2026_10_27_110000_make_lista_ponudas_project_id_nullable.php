<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tender-stage upiti (pre konverzije u projekat) nemaju project_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lista_ponudas') || ! Schema::hasColumn('lista_ponudas', 'project_id')) {
            return;
        }

        if (Schema::getConnection()->getDriverName() === 'sqlite') {
            Schema::table('lista_ponudas', function (Blueprint $table) {
                $table->unsignedBigInteger('project_id')->nullable()->change();
            });

            return;
        }

        DB::statement('ALTER TABLE lista_ponudas MODIFY project_id BIGINT UNSIGNED NULL');
    }

    public function down(): void
    {
        if (! Schema::hasTable('lista_ponudas') || ! Schema::hasColumn('lista_ponudas', 'project_id')) {
            return;
        }

        DB::statement('ALTER TABLE lista_ponudas MODIFY project_id BIGINT UNSIGNED NOT NULL');
    }
};
