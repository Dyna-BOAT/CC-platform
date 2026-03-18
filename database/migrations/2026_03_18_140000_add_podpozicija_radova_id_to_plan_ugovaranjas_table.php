<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_ugovaranjas', function (Blueprint $table) {
            if (!Schema::hasColumn('plan_ugovaranjas', 'podpozicija_radova_id')) {
                $table->unsignedBigInteger('podpozicija_radova_id')
                    ->nullable()
                    ->after('pozicija_radova_id');
                $table->index('podpozicija_radova_id');
            }
        });

        // Add FK only if the referenced table exists (some envs may not have it)
        if (Schema::hasTable('podpozicija_radovas')) {
            Schema::table('plan_ugovaranjas', function (Blueprint $table) {
                // avoid duplicate FK creation in case of partial runs
                $table->foreign('podpozicija_radova_id')
                    ->references('id')
                    ->on('podpozicija_radovas')
                    ->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('plan_ugovaranjas') && Schema::hasColumn('plan_ugovaranjas', 'podpozicija_radova_id')) {
            Schema::table('plan_ugovaranjas', function (Blueprint $table) {
                // drop FK if exists (name is convention-based)
                try {
                    $table->dropForeign(['podpozicija_radova_id']);
                } catch (\Throwable $e) {
                    // ignore if FK wasn't created
                }
                $table->dropIndex(['podpozicija_radova_id']);
                $table->dropColumn('podpozicija_radova_id');
            });
        }
    }
};

