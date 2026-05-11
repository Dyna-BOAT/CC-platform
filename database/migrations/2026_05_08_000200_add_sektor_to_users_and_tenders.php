<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Sektor (npr. "Tehnicka priprema", "Opremanje", "Gradjevina", "MEP"...).
            // Default null = vidi sve sektore. "Tehnicka priprema" se takodje
            // tretira kao "vidi sve" (jer rukovodilac sluzbe TP pokriva sve sektore).
            $table->string('sektor', 100)->nullable()->after('email_greeting');
            $table->index('sektor');
        });

        Schema::table('tenders', function (Blueprint $table) {
            $table->string('sektor', 100)->nullable()->after('vrsta_projekta');
            $table->index('sektor');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['sektor']);
            $table->dropColumn('sektor');
        });
        Schema::table('tenders', function (Blueprint $table) {
            $table->dropIndex(['sektor']);
            $table->dropColumn('sektor');
        });
    }
};
