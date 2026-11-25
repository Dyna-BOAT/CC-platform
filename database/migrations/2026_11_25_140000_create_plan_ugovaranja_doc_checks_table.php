<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('plan_ugovaranja_doc_checks')) {
            return;
        }

        Schema::create('plan_ugovaranja_doc_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plan_ugovaranja_id')->constrained('plan_ugovaranjas')->cascadeOnDelete();
            $table->string('check_key', 64);
            $table->string('status', 32)->default('nedostaje'); // ok | nedostaje | ne_vazhi
            $table->string('default_status', 32)->nullable();
            $table->boolean('overridden')->default(false);
            $table->text('note')->nullable();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('checked_at')->nullable();
            $table->timestamps();

            $table->unique(['plan_ugovaranja_id', 'check_key'], 'plan_ugovaranja_doc_checks_unique');
        });

        if (! Schema::hasColumn('plan_ugovaranjas', 'doc_check_confirmed_at')) {
            Schema::table('plan_ugovaranjas', function (Blueprint $table) {
                $table->timestamp('doc_check_confirmed_at')->nullable()->after('predlog_ugovaranja');
                $table->foreignId('doc_check_confirmed_by')->nullable()->after('doc_check_confirmed_at')
                    ->constrained('users')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('plan_ugovaranjas', 'doc_check_confirmed_at')) {
            Schema::table('plan_ugovaranjas', function (Blueprint $table) {
                $table->dropConstrainedForeignId('doc_check_confirmed_by');
                $table->dropColumn('doc_check_confirmed_at');
            });
        }

        Schema::dropIfExists('plan_ugovaranja_doc_checks');
    }
};
