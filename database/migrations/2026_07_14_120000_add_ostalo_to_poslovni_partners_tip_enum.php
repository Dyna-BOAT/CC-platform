<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('poslovni_partners') || ! Schema::hasColumn('poslovni_partners', 'tip')) {
            return;
        }

        DB::statement("ALTER TABLE poslovni_partners MODIFY COLUMN tip ENUM('investitor', 'podizvodjac', 'dobavljac', 'projektant', 'ostalo') NULL");
    }

    public function down(): void
    {
        if (! Schema::hasTable('poslovni_partners') || ! Schema::hasColumn('poslovni_partners', 'tip')) {
            return;
        }

        DB::table('poslovni_partners')->where('tip', 'ostalo')->update(['tip' => null]);

        DB::statement("ALTER TABLE poslovni_partners MODIFY COLUMN tip ENUM('investitor', 'podizvodjac', 'dobavljac', 'projektant') NULL");
    }
};
