<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('predmer_prepare_drafts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('projects')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 32)->default('draft'); // draft|proposed|applied
            $table->unsignedInteger('row_count')->default(0);
            $table->unsignedInteger('dinamika_verzija_br')->nullable();
            $table->json('payload');
            $table->timestamps();

            $table->index(['project_id', 'status']);
        });

        if (Schema::hasTable('dinamika_izvodjenjas') && ! Schema::hasColumn('dinamika_izvodjenjas', 'tip_angazovanja')) {
            Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
                $table->string('tip_angazovanja', 32)->nullable()->after('status_aktivnosti');
                $table->index('tip_angazovanja');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('predmer_prepare_drafts');

        if (Schema::hasTable('dinamika_izvodjenjas') && Schema::hasColumn('dinamika_izvodjenjas', 'tip_angazovanja')) {
            Schema::table('dinamika_izvodjenjas', function (Blueprint $table) {
                $table->dropIndex(['tip_angazovanja']);
                $table->dropColumn('tip_angazovanja');
            });
        }
    }
};
