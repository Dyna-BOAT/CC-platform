<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('poslovni_partners')) {
            return;
        }

        Schema::table('poslovni_partners', function (Blueprint $table) {
            if (! Schema::hasColumn('poslovni_partners', 'tip_partnera')) {
                $table->string('tip_partnera', 80)->nullable()->after('tip');
            }
            if (! Schema::hasColumn('poslovni_partners', 'delatnost')) {
                $table->string('delatnost', 80)->nullable()->after('tip_partnera');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('poslovni_partners')) {
            return;
        }

        Schema::table('poslovni_partners', function (Blueprint $table) {
            $cols = [];
            if (Schema::hasColumn('poslovni_partners', 'delatnost')) {
                $cols[] = 'delatnost';
            }
            if (Schema::hasColumn('poslovni_partners', 'tip_partnera')) {
                $cols[] = 'tip_partnera';
            }
            if ($cols !== []) {
                $table->dropColumn($cols);
            }
        });
    }
};
