<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('plan_nabavka_napomena_logs')) {
            return;
        }

        Schema::create('plan_nabavka_napomena_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('plan_nabavka_id')->index();
            $table->unsignedBigInteger('lista_ponuda_id')->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->string('source', 50)->nullable(); // poruceno|plan_edit|manual
            $table->text('napomena_old')->nullable();
            $table->text('napomena_new')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_nabavka_napomena_logs');
    }
};
