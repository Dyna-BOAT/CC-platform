<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('dinamika_plan_links')) {
            return;
        }

        Schema::create('dinamika_plan_links', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('project_id');
            $table->unsignedBigInteger('dinamika_id');
            $table->unsignedBigInteger('plan_id');
            $table->string('tip_angazovanja', 32)->nullable(); // rad|materijal|radimaterijal
            $table->timestamps();

            $table->index(['project_id', 'tip_angazovanja']);
            $table->unique(['dinamika_id', 'plan_id', 'tip_angazovanja'], 'dinamika_plan_tip_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dinamika_plan_links');
    }
};

