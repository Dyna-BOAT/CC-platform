<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('tender_ponudas')) {
            return;
        }

        Schema::table('tender_ponudas', function (Blueprint $table) {
            if (! Schema::hasColumn('tender_ponudas', 'izlazna_draft_id')) {
                $table->unsignedBigInteger('izlazna_draft_id')->nullable();
                $table->index('izlazna_draft_id');
            }
            if (! Schema::hasColumn('tender_ponudas', 'mail_za')) {
                $table->string('mail_za')->nullable();
            }
            if (! Schema::hasColumn('tender_ponudas', 'mail_naslov')) {
                $table->string('mail_naslov')->nullable();
            }
            if (! Schema::hasColumn('tender_ponudas', 'mail_poslat_at')) {
                $table->timestamp('mail_poslat_at')->nullable();
            }
            if (! Schema::hasColumn('tender_ponudas', 'mail_user_id')) {
                $table->unsignedBigInteger('mail_user_id')->nullable();
                $table->index('mail_user_id');
            }
            if (! Schema::hasColumn('tender_ponudas', 'gmail_message_id')) {
                $table->string('gmail_message_id')->nullable();
            }
            if (! Schema::hasColumn('tender_ponudas', 'gmail_thread_id')) {
                $table->string('gmail_thread_id')->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('tender_ponudas')) {
            return;
        }

        Schema::table('tender_ponudas', function (Blueprint $table) {
            foreach ([
                'gmail_thread_id',
                'gmail_message_id',
                'mail_poslat_at',
                'mail_naslov',
                'mail_za',
            ] as $column) {
                if (Schema::hasColumn('tender_ponudas', $column)) {
                    $table->dropColumn($column);
                }
            }
            if (Schema::hasColumn('tender_ponudas', 'mail_user_id')) {
                $table->dropIndex(['mail_user_id']);
                $table->dropColumn('mail_user_id');
            }
            if (Schema::hasColumn('tender_ponudas', 'izlazna_draft_id')) {
                $table->dropIndex(['izlazna_draft_id']);
                $table->dropColumn('izlazna_draft_id');
            }
        });
    }
};
