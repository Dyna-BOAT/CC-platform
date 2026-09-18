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

        DB::table('ui_menu_templates')
            ->where('code', 'level_2')
            ->update(['name' => 'Template 2']);
    }

    public function down(): void
    {
        if (! Schema::hasTable('ui_menu_templates')) {
            return;
        }

        DB::table('ui_menu_templates')
            ->where('code', 'level_2')
            ->update(['name' => 'Level 2']);
    }
};
