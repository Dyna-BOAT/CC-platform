<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nalog_items', function (Blueprint $table) {
            $table->boolean('obradjena')->default(false)->after('napomena');
            $table->text('napomena_obrade')->nullable()->after('obradjena');
        });
    }

    public function down(): void
    {
        Schema::table('nalog_items', function (Blueprint $table) {
            $table->dropColumn(['obradjena', 'napomena_obrade']);
        });
    }
};

