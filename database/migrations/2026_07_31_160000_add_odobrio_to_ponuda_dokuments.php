<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ponuda_dokuments', function (Blueprint $table) {
            if (! Schema::hasColumn('ponuda_dokuments', 'odobrio_user_id')) {
                $table->unsignedBigInteger('odobrio_user_id')->nullable()->after('approved');
                $table->foreign('odobrio_user_id')->references('id')->on('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('ponuda_dokuments', 'odobreno_at')) {
                $table->timestamp('odobreno_at')->nullable()->after('odobrio_user_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('ponuda_dokuments', function (Blueprint $table) {
            if (Schema::hasColumn('ponuda_dokuments', 'odobrio_user_id')) {
                $table->dropForeign(['odobrio_user_id']);
                $table->dropColumn('odobrio_user_id');
            }
            if (Schema::hasColumn('ponuda_dokuments', 'odobreno_at')) {
                $table->dropColumn('odobreno_at');
            }
        });
    }
};
