<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lista_ponudas', function (Blueprint $table) {
            $table->boolean('odustali')->default(false);
            $table->string('odustali_komentar')->nullable();
            $table->foreignId('odustali_user_id')
                ->nullable()
                
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('odustali_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('lista_ponudas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('odustali_user_id');
            $table->dropColumn(['odustali', 'odustali_komentar', 'odustali_at']);
        });
    }
};
