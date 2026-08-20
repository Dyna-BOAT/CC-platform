<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'pecat_path')) {
                $table->string('pecat_path', 255)->nullable();
            }
            if (! Schema::hasColumn('users', 'signature_width')) {
                $table->unsignedSmallInteger('signature_width')->nullable();
            }
            if (! Schema::hasColumn('users', 'signature_default_position')) {
                $table->string('signature_default_position', 32)->nullable();
            }
            if (! Schema::hasColumn('users', 'signature_show_signed')) {
                $table->boolean('signature_show_signed')->nullable();
            }
            if (! Schema::hasColumn('users', 'signature_show_date')) {
                $table->boolean('signature_show_date')->nullable();
            }
            if (! Schema::hasColumn('users', 'signature_show_name')) {
                $table->boolean('signature_show_name')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            foreach ([
                'pecat_path',
                'signature_width',
                'signature_default_position',
                'signature_show_signed',
                'signature_show_date',
                'signature_show_name',
            ] as $column) {
                if (Schema::hasColumn('users', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
