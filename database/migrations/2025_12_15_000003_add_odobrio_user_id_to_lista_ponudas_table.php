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
        Schema::table('lista_ponudas', function (Blueprint $table) {
            $table->unsignedBigInteger('odobrio_user_id')->nullable()->after('user_id');
            $table->foreign('odobrio_user_id')->references('id')->on('users');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('lista_ponudas', function (Blueprint $table) {
            $table->dropForeign(['odobrio_user_id']);
            $table->dropColumn('odobrio_user_id');
        });
    }
};