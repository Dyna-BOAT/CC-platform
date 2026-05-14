<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Standalone "Ponude investitoru" funkcionalnost je objedinjena u
     * Komunikacija → mail (Dopunske ponude). Pivot i glavnu tabelu uklanjamo
     * jer evidencija sada živi u "project_comm_mail_dopunske_ponude".
     */
    public function up(): void
    {
        Schema::dropIfExists('ponuda_investitoru_dinamika');
        Schema::dropIfExists('ponude_investitoru');
    }

    public function down(): void
    {
        // Bez vraćanja – funkcionalnost je trajno premeštena u Komunikaciju.
    }
};
