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
        // tip is not created by the base table migration. Skip on a fresh database.
        if (! Schema::hasTable('poslovni_partners') || ! Schema::hasColumn('poslovni_partners', 'tip')) {
            return;
        }

        DB::statement("ALTER TABLE poslovni_partners MODIFY COLUMN tip ENUM('investitor', 'podizvodjac', 'dobavljac', 'projektant') NULL");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('poslovni_partners', 'tip')) {
            return;
        }

        DB::statement("ALTER TABLE poslovni_partners MODIFY COLUMN tip ENUM('investitor', 'podizvodjac', 'dobavljac') NULL");
    }
};
