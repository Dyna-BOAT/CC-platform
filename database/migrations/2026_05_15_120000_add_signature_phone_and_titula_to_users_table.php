<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (!Schema::hasColumn('users', 'signature_phone')) {
                $table->string('signature_phone', 80)->nullable()->after('email_greeting');
            }
            if (!Schema::hasColumn('users', 'signature_titula')) {
                $table->string('signature_titula', 255)->nullable()->after('signature_phone');
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $columns = [];
            if (Schema::hasColumn('users', 'signature_titula')) {
                $columns[] = 'signature_titula';
            }
            if (Schema::hasColumn('users', 'signature_phone')) {
                $columns[] = 'signature_phone';
            }
            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
