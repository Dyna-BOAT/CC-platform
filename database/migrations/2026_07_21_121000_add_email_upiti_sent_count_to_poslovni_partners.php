<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('poslovni_partners')) {
            return;
        }

        Schema::table('poslovni_partners', function (Blueprint $table) {
            if (! Schema::hasColumn('poslovni_partners', 'email_upiti_sent_count')) {
                $table->unsignedInteger('email_upiti_sent_count')->default(0)->after('email');
            }
            if (! Schema::hasColumn('poslovni_partners', 'email_upiti_last_sent_at')) {
                $table->timestamp('email_upiti_last_sent_at')->nullable()->after('email_upiti_sent_count');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('poslovni_partners')) {
            return;
        }

        Schema::table('poslovni_partners', function (Blueprint $table) {
            foreach (['email_upiti_last_sent_at', 'email_upiti_sent_count'] as $col) {
                if (Schema::hasColumn('poslovni_partners', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
