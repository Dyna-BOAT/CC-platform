<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ponuda_dokuments')) {
            return;
        }

        Schema::table('ponuda_dokuments', function (Blueprint $table) {
            if (! Schema::hasColumn('ponuda_dokuments', 'revizija_google_file_id')) {
                $table->string('revizija_google_file_id')->nullable()->after('saglasnost_filename');
            }
            if (! Schema::hasColumn('ponuda_dokuments', 'revizija_filename')) {
                $table->string('revizija_filename')->nullable()->after('revizija_google_file_id');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('ponuda_dokuments')) {
            return;
        }

        Schema::table('ponuda_dokuments', function (Blueprint $table) {
            if (Schema::hasColumn('ponuda_dokuments', 'revizija_filename')) {
                $table->dropColumn('revizija_filename');
            }
            if (Schema::hasColumn('ponuda_dokuments', 'revizija_google_file_id')) {
                $table->dropColumn('revizija_google_file_id');
            }
        });
    }
};
