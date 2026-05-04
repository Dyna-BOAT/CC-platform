<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('account_mappings')) {
            return;
        }

        if (! Schema::hasColumn('account_mappings', 'report_type')) {
            Schema::table('account_mappings', function (Blueprint $table) {
                $table->string('report_type', 32)->nullable()->after('description')->index();
            });
        }

        $bilansUspehaAops = [
            '1002', '1005', '1011', '1014', '1015', '1016', '1022', '1024', '1028', '1030',
            '1034', '1035', '1041', '1042',
        ];

        DB::table('account_mappings')->whereIn('aop_code', $bilansUspehaAops)->update(['report_type' => 'bilans_uspeha']);
        DB::table('account_mappings')->whereNull('report_type')->update(['report_type' => 'bilans_stanja']);
    }

    public function down(): void
    {
        if (! Schema::hasTable('account_mappings')) {
            return;
        }

        if (Schema::hasColumn('account_mappings', 'report_type')) {
            Schema::table('account_mappings', function (Blueprint $table) {
                $table->dropColumn('report_type');
            });
        }
    }
};
