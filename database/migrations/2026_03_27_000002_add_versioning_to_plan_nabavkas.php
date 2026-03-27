<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plan_nabavkas', function (Blueprint $table) {
            if (!Schema::hasColumn('plan_nabavkas', 'verzija_br')) {
                $table->integer('verzija_br')->default(1)->after('tender_id');
            }
            if (!Schema::hasColumn('plan_nabavkas', 'status_verzije')) {
                $table->string('status_verzije', 20)->default('draft')->after('verzija_br');
            }
            if (!Schema::hasColumn('plan_nabavkas', 'tip_verzije')) {
                $table->string('tip_verzije', 20)->nullable()->after('status_verzije');
            }
            if (!Schema::hasColumn('plan_nabavkas', 'copied_from_id')) {
                $table->unsignedBigInteger('copied_from_id')->nullable()->after('tip_verzije');
                $table->foreign('copied_from_id')->references('id')->on('plan_nabavkas')->nullOnDelete();
            }
            if (!Schema::hasColumn('plan_nabavkas', 'is_changed')) {
                $table->boolean('is_changed')->default(false)->after('copied_from_id');
            }
            if (!Schema::hasColumn('plan_nabavkas', 'potvrdjena_verzija_at')) {
                $table->timestamp('potvrdjena_verzija_at')->nullable()->after('is_changed');
            }
            if (!Schema::hasColumn('plan_nabavkas', 'potvrdio_user_id')) {
                $table->unsignedBigInteger('potvrdio_user_id')->nullable()->after('potvrdjena_verzija_at');
            }
            if (!Schema::hasColumn('plan_nabavkas', 'import_file_name')) {
                $table->string('import_file_name')->nullable()->after('potvrdio_user_id');
            }
            if (!Schema::hasColumn('plan_nabavkas', 'import_file_google_id')) {
                $table->string('import_file_google_id')->nullable()->after('import_file_name');
            }
            if (!Schema::hasColumn('plan_nabavkas', 'import_date')) {
                $table->timestamp('import_date')->nullable()->after('import_file_google_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('plan_nabavkas', function (Blueprint $table) {
            if (Schema::hasColumn('plan_nabavkas', 'import_date')) $table->dropColumn('import_date');
            if (Schema::hasColumn('plan_nabavkas', 'import_file_google_id')) $table->dropColumn('import_file_google_id');
            if (Schema::hasColumn('plan_nabavkas', 'import_file_name')) $table->dropColumn('import_file_name');
            if (Schema::hasColumn('plan_nabavkas', 'potvrdio_user_id')) $table->dropColumn('potvrdio_user_id');
            if (Schema::hasColumn('plan_nabavkas', 'potvrdjena_verzija_at')) $table->dropColumn('potvrdjena_verzija_at');
            if (Schema::hasColumn('plan_nabavkas', 'is_changed')) $table->dropColumn('is_changed');
            if (Schema::hasColumn('plan_nabavkas', 'copied_from_id')) {
                $table->dropForeign(['copied_from_id']);
                $table->dropColumn('copied_from_id');
            }
            if (Schema::hasColumn('plan_nabavkas', 'tip_verzije')) $table->dropColumn('tip_verzije');
            if (Schema::hasColumn('plan_nabavkas', 'status_verzije')) $table->dropColumn('status_verzije');
            if (Schema::hasColumn('plan_nabavkas', 'verzija_br')) $table->dropColumn('verzija_br');
        });
    }
};

