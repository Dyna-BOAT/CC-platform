<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('offer_comparison_view_prefs')) {
            return;
        }

        Schema::create('offer_comparison_view_prefs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('offer_comparison_id');
            $table->json('prefs');
            $table->timestamps();

            $table->unique(['user_id', 'offer_comparison_id'], 'oc_view_pref_user_cmp');
            $table->foreign('user_id', 'oc_view_pref_user_fk')
                ->references('id')->on('users')->cascadeOnDelete();
            $table->foreign('offer_comparison_id', 'oc_view_pref_cmp_fk')
                ->references('id')->on('offer_comparisons')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_comparison_view_prefs');
    }
};
