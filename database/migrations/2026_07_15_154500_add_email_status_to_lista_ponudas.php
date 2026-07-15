<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('lista_ponudas')) {
            return;
        }

        Schema::table('lista_ponudas', function (Blueprint $table) {
            if (! Schema::hasColumn('lista_ponudas', 'email_status')) {
                // posto / nije_poslato / delimicno / bez_maila (ručni unos / uvoz)
                $table->string('email_status', 32)->nullable()->after('user_id');
            }
            if (! Schema::hasColumn('lista_ponudas', 'email_error')) {
                $table->text('email_error')->nullable()->after('email_status');
            }
            if (! Schema::hasColumn('lista_ponudas', 'emails_sent_count')) {
                $table->unsignedSmallInteger('emails_sent_count')->nullable()->after('email_error');
            }
            if (! Schema::hasColumn('lista_ponudas', 'email_sent_at')) {
                $table->timestamp('email_sent_at')->nullable()->after('emails_sent_count');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('lista_ponudas')) {
            return;
        }

        Schema::table('lista_ponudas', function (Blueprint $table) {
            foreach (['email_sent_at', 'emails_sent_count', 'email_error', 'email_status'] as $col) {
                if (Schema::hasColumn('lista_ponudas', $col)) {
                    $table->dropColumn($col);
                }
            }
        });
    }
};
