<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    public function up(): void
    {
        DB::table('tenders')
            ->where('nacin_obracuna', 'kljuć u ruke')
            ->update(['nacin_obracuna' => 'ključ u ruke']);
    }

    public function down(): void
    {
        DB::table('tenders')
            ->where('nacin_obracuna', 'ključ u ruke')
            ->update(['nacin_obracuna' => 'kljuć u ruke']);
    }
};
