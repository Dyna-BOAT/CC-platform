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
        // Za MySQL, moramo koristiti raw SQL za modifikaciju ENUM kolone
        DB::statement("ALTER TABLE poslovni_partners MODIFY COLUMN tip ENUM('investitor', 'podizvodjac', 'dobavljac', 'projektant') NULL");
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Vraćamo na prethodne opcije
        DB::statement("ALTER TABLE poslovni_partners MODIFY COLUMN tip ENUM('investitor', 'podizvodjac', 'dobavljac') NULL");
    }
};
