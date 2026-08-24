<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ugovor_gk_kolicinas')) {
            return;
        }

        $toAdd = [];
        foreach ([
            'grupa_radova_id' => fn (Blueprint $table) => $table->unsignedBigInteger('grupa_radova_id')->nullable()->after('napomena'),
            'vrsta_radova_id' => fn (Blueprint $table) => $table->unsignedBigInteger('vrsta_radova_id')->nullable(),
            'pozicija_radova_id' => fn (Blueprint $table) => $table->unsignedBigInteger('pozicija_radova_id')->nullable(),
            'podpozicija_radova_id' => fn (Blueprint $table) => $table->unsignedBigInteger('podpozicija_radova_id')->nullable(),
            'kat_label' => fn (Blueprint $table) => $table->string('kat_label', 500)->nullable(),
            'kat_score' => fn (Blueprint $table) => $table->unsignedSmallInteger('kat_score')->nullable(),
        ] as $col => $add) {
            if (! Schema::hasColumn('ugovor_gk_kolicinas', $col)) {
                $toAdd[$col] = $add;
            }
        }
        if ($toAdd !== []) {
            Schema::table('ugovor_gk_kolicinas', function (Blueprint $table) use ($toAdd) {
                foreach ($toAdd as $add) {
                    $add($table);
                }
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('ugovor_gk_kolicinas')) {
            return;
        }

        $cols = [];
        foreach (['grupa_radova_id', 'vrsta_radova_id', 'pozicija_radova_id', 'podpozicija_radova_id', 'kat_label', 'kat_score'] as $col) {
            if (Schema::hasColumn('ugovor_gk_kolicinas', $col)) {
                $cols[] = $col;
            }
        }
        if ($cols !== []) {
            Schema::table('ugovor_gk_kolicinas', function (Blueprint $table) use ($cols) {
                $table->dropColumn($cols);
            });
        }
    }
};
