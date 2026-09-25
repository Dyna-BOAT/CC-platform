<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ui_menu_templates')) {
            return;
        }

        // Template 2 je podrazumevani meni za sve korisnike.
        DB::table('ui_menu_templates')
            ->where('code', 'level_2')
            ->update([
                'is_enabled' => true,
                'updated_at' => now(),
            ]);

        // Template 1 ostaje dostupan adminima za lični izbor.
        DB::table('ui_menu_templates')
            ->where('code', 'template_1')
            ->update([
                'is_enabled' => true,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('ui_menu_templates')) {
            return;
        }

        DB::table('ui_menu_templates')
            ->where('code', 'level_2')
            ->update([
                'is_enabled' => false,
                'updated_at' => now(),
            ]);
    }
};
