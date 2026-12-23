<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lista_ponudas')) {
            return;
        }

        Schema::table('lista_ponudas', function (Blueprint $table) {
            if (! Schema::hasColumn('lista_ponudas', 'grupa_radova')) {
                $table->string('grupa_radova', 500)->nullable();
            }
        });

        // Offer inquiries are created without a procurement plan.
        if (Schema::hasColumn('lista_ponudas', 'plan_ugovaranja_id')) {
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                Schema::table('lista_ponudas', function (Blueprint $table) {
                    $table->unsignedBigInteger('plan_ugovaranja_id')->nullable()->change();
                });
            } else {
                DB::statement('ALTER TABLE lista_ponudas MODIFY plan_ugovaranja_id BIGINT UNSIGNED NULL');
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('lista_ponudas')) {
            return;
        }

        Schema::table('lista_ponudas', function (Blueprint $table) {
            if (Schema::hasColumn('lista_ponudas', 'grupa_radova')) {
                $table->dropColumn('grupa_radova');
            }
        });
    }
};
