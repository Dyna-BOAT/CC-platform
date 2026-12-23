<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up()
    {
        // Table is created by a later migration. On a fresh database there is nothing to alter yet.
        if (! Schema::hasTable('podugovaranja_dinamika')) {
            return;
        }

        if (Schema::hasColumn('podugovaranja_dinamika', 'document_type')) {
            return;
        }

        Schema::table('podugovaranja_dinamika', function (Blueprint $table) {
            $table->string('document_type', 20)->default('ugovor');
        });

        // Postojeći redovi su svi ugovori
        \Illuminate\Support\Facades\DB::table('podugovaranja_dinamika')->update(['document_type' => 'ugovor']);

        Schema::table('podugovaranja_dinamika', function (Blueprint $table) {
            $table->index(['document_type', 'document_id']);
        });

        // Ukloni FK na document_id da document_id može referencirati i ugovor i anex (različite tabele)
        try {
            Schema::table('podugovaranja_dinamika', function (Blueprint $table) {
                $table->dropForeign(['document_id']);
            });
        } catch (\Throwable $e) {
            // Ako FK ne postoji ili je drugačije ime, ignoriši
        }
    }

    public function down()
    {
        Schema::table('podugovaranja_dinamika', function (Blueprint $table) {
            $table->dropIndex(['document_type', 'document_id']);
        });
        Schema::table('podugovaranja_dinamika', function (Blueprint $table) {
            $table->dropColumn('document_type');
        });
    }
};
