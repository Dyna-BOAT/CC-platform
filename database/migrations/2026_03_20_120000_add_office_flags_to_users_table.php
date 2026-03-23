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
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('office_srbija')->default(false)->after('google_token_expires_at');
            $table->boolean('office_hrvatska')->default(false)->after('office_srbija');
            $table->boolean('office_makedonija')->default(false)->after('office_hrvatska');
            $table->boolean('office_crna_gora')->default(false)->after('office_makedonija');
            $table->boolean('office_sm_net')->default(false)->after('office_crna_gora');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'office_srbija',
                'office_hrvatska',
                'office_makedonija',
                'office_crna_gora',
                'office_sm_net',
            ]);
        });
    }
};
