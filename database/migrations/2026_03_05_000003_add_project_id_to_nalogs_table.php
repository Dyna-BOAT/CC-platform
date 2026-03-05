<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up()
    {
        if (!Schema::hasTable('nalogs')) {
            return;
        }

        Schema::table('nalogs', function (Blueprint $table) {
            if (!Schema::hasColumn('nalogs', 'project_id')) {
                $table->unsignedBigInteger('project_id')->nullable()->after('projekat')->index();
            }
        });

        // copy existing projekat values into project_id for backward compatibility
        try {
            DB::table('nalogs')->whereNotNull('projekat')->update([ 'project_id' => DB::raw('projekat') ]);
        } catch (\Exception $e) {
            // ignore if copy fails (e.g., permissions) — column still added
        }

        // add foreign key if projects table exists
        if (Schema::hasTable('projects')) {
            Schema::table('nalogs', function (Blueprint $table) {
                // avoid adding the same foreign key twice
                $sm = Schema::getConnection()->getDoctrineSchemaManager();
                // best effort: attempt to add FK; if it fails, let migration continue
                try {
                    $table->foreign('project_id')->references('id')->on('projects')->onDelete('set null');
                } catch (\Exception $e) {
                    // ignore
                }
            });
        }
    }

    public function down()
    {
        if (!Schema::hasTable('nalogs')) {
            return;
        }

        Schema::table('nalogs', function (Blueprint $table) {
            if (Schema::hasColumn('nalogs', 'project_id')) {
                // drop FK if exists
                try {
                    $table->dropForeign(['project_id']);
                } catch (\Exception $e) {
                    // ignore
                }

                $table->dropColumn('project_id');
            }
        });
    }
};
