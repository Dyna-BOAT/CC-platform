<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('email_signature_templates', function (Blueprint $table) {
            if (!Schema::hasColumn('email_signature_templates', 'body_title')) {
                $table->string('body_title')->nullable()->after('body_html');
            }
            if (!Schema::hasColumn('email_signature_templates', 'company_name')) {
                $table->string('company_name')->nullable()->after('body_title');
            }
            if (!Schema::hasColumn('email_signature_templates', 'company_address')) {
                $table->string('company_address')->nullable()->after('company_name');
            }
            if (!Schema::hasColumn('email_signature_templates', 'company_website')) {
                $table->string('company_website')->nullable()->after('company_address');
            }
        });
    }

    public function down(): void
    {
        Schema::table('email_signature_templates', function (Blueprint $table) {
            $cols = ['company_website', 'company_address', 'company_name', 'body_title'];
            foreach ($cols as $col) {
                if (Schema::hasColumn('email_signature_templates', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
