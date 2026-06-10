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
            if (! Schema::hasColumn('lista_ponudas', 'revidovanje_comment')) {
                $table->text('revidovanje_comment')->nullable()->after('revidovanje');
            }
            if (! Schema::hasColumn('lista_ponudas', 'revidovanje_comment_user_id')) {
                $table->unsignedBigInteger('revidovanje_comment_user_id')->nullable()->after('revidovanje_comment');
                $table->index('revidovanje_comment_user_id');
            }
            if (! Schema::hasColumn('lista_ponudas', 'revidovanje_comment_at')) {
                $table->timestamp('revidovanje_comment_at')->nullable()->after('revidovanje_comment_user_id');
                $table->index('revidovanje_comment_at');
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('lista_ponudas')) {
            return;
        }

        Schema::table('lista_ponudas', function (Blueprint $table) {
            if (Schema::hasColumn('lista_ponudas', 'revidovanje_comment_at')) {
                $table->dropIndex(['revidovanje_comment_at']);
                $table->dropColumn('revidovanje_comment_at');
            }
            if (Schema::hasColumn('lista_ponudas', 'revidovanje_comment_user_id')) {
                $table->dropIndex(['revidovanje_comment_user_id']);
                $table->dropColumn('revidovanje_comment_user_id');
            }
            if (Schema::hasColumn('lista_ponudas', 'revidovanje_comment')) {
                $table->dropColumn('revidovanje_comment');
            }
        });
    }
};

