<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('project_weekly_reports')) {
            return;
        }

        Schema::table('project_weekly_reports', function (Blueprint $table) {
            if (! Schema::hasColumn('project_weekly_reports', 'sections')) {
                $table->json('sections')->nullable()->after('plan_naredne_nedelje');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('project_weekly_reports')) {
            return;
        }

        Schema::table('project_weekly_reports', function (Blueprint $table) {
            if (Schema::hasColumn('project_weekly_reports', 'sections')) {
                $table->dropColumn('sections');
            }
        });
    }
};
