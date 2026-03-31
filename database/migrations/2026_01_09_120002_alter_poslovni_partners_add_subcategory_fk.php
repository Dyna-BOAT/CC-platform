<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('poslovni_partners', function (Blueprint $table) {
            $table->foreignId('subcategory_id')->nullable()->constrained('poslovni_partner_subcategories')->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('poslovni_partners', function (Blueprint $table) {
            $table->dropForeign(['subcategory_id']);
            $table->dropColumn('subcategory_id');
        });
    }
};
