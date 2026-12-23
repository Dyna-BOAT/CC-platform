<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ponuda_dokuments', function (Blueprint $table) {
            if (! Schema::hasColumn('ponuda_dokuments', 'user_id')) {
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('ponuda_dokuments', 'poslovni_partner_id')) {
                $table->foreignId('poslovni_partner_id')->nullable()->constrained('poslovni_partners')->nullOnDelete();
            }
            if (! Schema::hasColumn('ponuda_dokuments', 'poslovni_partner_name')) {
                $table->string('poslovni_partner_name')->nullable();
            }
            if (! Schema::hasColumn('ponuda_dokuments', 'tender_id')) {
                $table->foreignId('tender_id')->nullable()->constrained('tenders')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('ponuda_dokuments', function (Blueprint $table) {
            if (Schema::hasColumn('ponuda_dokuments', 'tender_id')) {
                $table->dropConstrainedForeignId('tender_id');
            }
            if (Schema::hasColumn('ponuda_dokuments', 'poslovni_partner_name')) {
                $table->dropColumn('poslovni_partner_name');
            }
            if (Schema::hasColumn('ponuda_dokuments', 'poslovni_partner_id')) {
                $table->dropConstrainedForeignId('poslovni_partner_id');
            }
            if (Schema::hasColumn('ponuda_dokuments', 'user_id')) {
                $table->dropConstrainedForeignId('user_id');
            }
        });
    }
};
