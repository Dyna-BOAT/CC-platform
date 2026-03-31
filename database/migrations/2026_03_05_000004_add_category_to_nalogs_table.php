<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('nalogs')) {
            return;
        }

        Schema::table('nalogs', function (Blueprint $table) {
            if (!Schema::hasColumn('nalogs', 'category')) {
                $table->string('category')->nullable()->after('dokument');
            }
        });

        // copy existing dokument into category
        try {
            DB::table('nalogs')->whereNotNull('dokument')->update([ 'category' => DB::raw('dokument') ]);
        } catch (\Exception $e) {
            // ignore
        }
    }

    public function down()
    {
        if (!Schema::hasTable('nalogs')) {
            return;
        }

        Schema::table('nalogs', function (Blueprint $table) {
            if (Schema::hasColumn('nalogs', 'category')) {
                $table->dropColumn('category');
            }
        });
    }
};
