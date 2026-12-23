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
            if (! Schema::hasColumn('lista_ponudas', 'dinamika_placanja')) {
                $table->text('dinamika_placanja')->nullable();
            }
            if (! Schema::hasColumn('lista_ponudas', 'datum_ponude')) {
                $table->date('datum_ponude')->nullable();
            }
            if (! Schema::hasColumn('lista_ponudas', 'poslovni_partner_name')) {
                $table->string('poslovni_partner_name')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('lista_ponudas')) {
            return;
        }

        Schema::table('lista_ponudas', function (Blueprint $table) {
            if (Schema::hasColumn('lista_ponudas', 'dinamika_placanja')) {
                $table->dropColumn('dinamika_placanja');
            }
            if (Schema::hasColumn('lista_ponudas', 'datum_ponude')) {
                $table->dropColumn('datum_ponude');
            }
        });
    }
};
