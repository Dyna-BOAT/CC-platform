<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('nalogs', function (Blueprint $table) {
            if (!Schema::hasColumn('nalogs', 'status')) {
                $table->string('status')->default('Poruceno')->after('naziv_konta');
            }
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('nalogs', function (Blueprint $table) {
            if (Schema::hasColumn('nalogs', 'status')) {
                $table->dropColumn('status');
            }
        });
    }
};
