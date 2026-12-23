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
            if (! Schema::hasColumn('users', 'office_srbija')) {
                $table->boolean('office_srbija')->default(false);
            }
            if (! Schema::hasColumn('users', 'office_hrvatska')) {
                $table->boolean('office_hrvatska')->default(false);
            }
            if (! Schema::hasColumn('users', 'office_makedonija')) {
                $table->boolean('office_makedonija')->default(false);
            }
            if (! Schema::hasColumn('users', 'office_crna_gora')) {
                $table->boolean('office_crna_gora')->default(false);
            }
            if (! Schema::hasColumn('users', 'office_sm_net')) {
                $table->boolean('office_sm_net')->default(false);
            }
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
