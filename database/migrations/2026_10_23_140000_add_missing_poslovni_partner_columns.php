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
            if (! Schema::hasColumn('poslovni_partners', 'tip')) {
                $table->string('tip', 32)->nullable();
            }
            if (! Schema::hasColumn('poslovni_partners', 'email')) {
                $table->string('email')->nullable();
            }
            if (! Schema::hasColumn('poslovni_partners', 'user_id')) {
                $table->unsignedBigInteger('user_id')->nullable();
            }
        });

        if (Schema::hasTable('pozicija_radovas') && ! Schema::hasColumn('pozicija_radovas', 'naziv')) {
            Schema::table('pozicija_radovas', function (Blueprint $table) {
                $table->string('naziv')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('poslovni_partners')) {
            return;
        }

        Schema::table('poslovni_partners', function (Blueprint $table) {
            foreach (['tip', 'email', 'user_id'] as $column) {
                if (Schema::hasColumn('poslovni_partners', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        if (Schema::hasTable('pozicija_radovas') && Schema::hasColumn('pozicija_radovas', 'naziv')) {
            Schema::table('pozicija_radovas', function (Blueprint $table) {
                $table->dropColumn('naziv');
            });
        }
    }
};
