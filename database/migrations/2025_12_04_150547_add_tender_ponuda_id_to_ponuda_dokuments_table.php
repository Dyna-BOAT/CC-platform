<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('ponuda_dokuments', 'tender_ponuda_id')) {
            return;
        }

        Schema::table('ponuda_dokuments', function (Blueprint $table) {
            $table->foreignId('tender_ponuda_id')
                ->nullable()
                ->constrained('tender_ponudas')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('ponuda_dokuments', function (Blueprint $table) {
            $table->dropForeign(['tender_ponuda_id']);
            $table->dropColumn('tender_ponuda_id');
        });
    }
};
