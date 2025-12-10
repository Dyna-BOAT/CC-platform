<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('ponuda_dokuments', function (Blueprint $table) {
            $table->foreignId('tender_ponuda_id')
                ->nullable()
                ->after('tender_id')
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
