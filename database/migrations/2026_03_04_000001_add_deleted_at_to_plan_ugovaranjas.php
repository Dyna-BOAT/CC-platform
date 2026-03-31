<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::table('plan_ugovaranjas', function (Blueprint $table) {
            if (!Schema::hasColumn('plan_ugovaranjas', 'deleted_at')) {
                $table->softDeletes();
            }
        });
    }

    public function down()
    {
        Schema::table('plan_ugovaranjas', function (Blueprint $table) {
            if (Schema::hasColumn('plan_ugovaranjas', 'deleted_at')) {
                $table->dropSoftDeletes();
            }
        });
    }
};
