<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_nabavkas', function (Blueprint $table) {
            if (!Schema::hasColumn('plan_nabavkas', 'updated_by')) {
                $table->foreignId('updated_by')
                    ->nullable()
                    ->after('potvrdio_user_id')
                    ->constrained('users')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('plan_nabavkas', function (Blueprint $table) {
            if (Schema::hasColumn('plan_nabavkas', 'updated_by')) {
                $table->dropConstrainedForeignId('updated_by');
            }
        });
    }
};
