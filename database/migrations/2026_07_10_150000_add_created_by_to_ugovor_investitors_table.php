<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ugovor_investitors')) {
            return;
        }

        Schema::table('ugovor_investitors', function (Blueprint $table) {
            if (! Schema::hasColumn('ugovor_investitors', 'created_by')) {
                $table->unsignedBigInteger('created_by')->nullable()->after('project_id')->index();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('ugovor_investitors')) {
            return;
        }

        Schema::table('ugovor_investitors', function (Blueprint $table) {
            if (Schema::hasColumn('ugovor_investitors', 'created_by')) {
                $table->dropIndex(['created_by']);
                $table->dropColumn('created_by');
            }
        });
    }
};
