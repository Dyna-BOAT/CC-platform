<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('poslovni_partners')) return;

        Schema::table('poslovni_partners', function (Blueprint $table) {
            if (!Schema::hasColumn('poslovni_partners', 'website')) {
                $table->string('website', 255)->nullable();
            }
            if (!Schema::hasColumn('poslovni_partners', 'primarna_delatnost')) {
                $table->text('primarna_delatnost')->nullable();
            }
            if (!Schema::hasColumn('poslovni_partners', 'partner_status')) {
                $table->string('partner_status', 40)->nullable();
                $table->index('partner_status');
            }
            if (!Schema::hasColumn('poslovni_partners', 'partner_status_komentar')) {
                $table->text('partner_status_komentar')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('poslovni_partners')) return;

        Schema::table('poslovni_partners', function (Blueprint $table) {
            if (Schema::hasColumn('poslovni_partners', 'partner_status')) {
                $table->dropIndex(['partner_status']);
            }
            $cols = [];
            foreach (['website', 'primarna_delatnost', 'partner_status', 'partner_status_komentar'] as $c) {
                if (Schema::hasColumn('poslovni_partners', $c)) $cols[] = $c;
            }
            if (!empty($cols)) {
                $table->dropColumn($cols);
            }
        });
    }
};

