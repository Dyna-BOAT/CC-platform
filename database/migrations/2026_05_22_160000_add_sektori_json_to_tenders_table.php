<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('tenders', function (Blueprint $table) {
            $table->json('sektori')->nullable()->after('sektor');
        });

        if (Schema::hasColumn('tenders', 'sektor')) {
            DB::table('tenders')
                ->whereNotNull('sektor')
                ->where('sektor', '!=', '')
                ->orderBy('id')
                ->chunkById(200, function ($rows) {
                    foreach ($rows as $row) {
                        DB::table('tenders')
                            ->where('id', $row->id)
                            ->update(['sektori' => json_encode([(string) $row->sektor], JSON_UNESCAPED_UNICODE)]);
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::table('tenders', function (Blueprint $table) {
            $table->dropColumn('sektori');
        });
    }
};
