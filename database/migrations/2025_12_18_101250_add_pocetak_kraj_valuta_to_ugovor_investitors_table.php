<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('ugovor_investitors', function (Blueprint $table) {
            $table->date('pocetak')->nullable();
            $table->date('kraj')->nullable();
            $table->string('valuta_placanja')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ugovor_investitors', function (Blueprint $table) {
            $table->dropColumn(['pocetak', 'kraj', 'valuta_placanja']);
        });
    }
};
