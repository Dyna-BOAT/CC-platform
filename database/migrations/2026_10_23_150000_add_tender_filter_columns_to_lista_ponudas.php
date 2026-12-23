<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lista_ponudas')) {
            return;
        }

        Schema::table('lista_ponudas', function (Blueprint $table) {
            if (! Schema::hasColumn('lista_ponudas', 'tender_id')) {
                $table->unsignedBigInteger('tender_id')->nullable()->index();
            }
            if (! Schema::hasColumn('lista_ponudas', 'grupa_radova_id')) {
                $table->unsignedBigInteger('grupa_radova_id')->nullable()->index();
            }
            if (! Schema::hasColumn('lista_ponudas', 'finalna')) {
                $table->string('finalna', 10)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('lista_ponudas')) {
            return;
        }

        Schema::table('lista_ponudas', function (Blueprint $table) {
            foreach (['tender_id', 'grupa_radova_id', 'finalna'] as $column) {
                if (! Schema::hasColumn('lista_ponudas', $column)) {
                    continue;
                }
                if (in_array($column, ['tender_id', 'grupa_radova_id'], true)) {
                    $table->dropIndex([$column]);
                }
                $table->dropColumn($column);
            }
        });
    }
};
