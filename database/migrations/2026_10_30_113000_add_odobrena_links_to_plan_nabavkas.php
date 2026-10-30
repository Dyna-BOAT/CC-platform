<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('plan_nabavkas')) {
            return;
        }

        Schema::table('plan_nabavkas', function (Blueprint $table) {
            if (! Schema::hasColumn('plan_nabavkas', 'odobrena_lista_ponuda_id')) {
                $table->unsignedBigInteger('odobrena_lista_ponuda_id')->nullable()->after('poslovni_partner_id');
                $table->index('odobrena_lista_ponuda_id');
            }
            if (! Schema::hasColumn('plan_nabavkas', 'odobrena_document_id')) {
                $table->unsignedBigInteger('odobrena_document_id')->nullable()->after('odobrena_lista_ponuda_id');
                $table->index('odobrena_document_id');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('plan_nabavkas')) {
            return;
        }

        Schema::table('plan_nabavkas', function (Blueprint $table) {
            if (Schema::hasColumn('plan_nabavkas', 'odobrena_document_id')) {
                $table->dropIndex(['odobrena_document_id']);
                $table->dropColumn('odobrena_document_id');
            }
            if (Schema::hasColumn('plan_nabavkas', 'odobrena_lista_ponuda_id')) {
                $table->dropIndex(['odobrena_lista_ponuda_id']);
                $table->dropColumn('odobrena_lista_ponuda_id');
            }
        });
    }
};
