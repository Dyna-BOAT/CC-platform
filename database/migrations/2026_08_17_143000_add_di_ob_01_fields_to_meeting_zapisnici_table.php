<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meeting_zapisnici', function (Blueprint $table) {
            $table->string('meeting_number', 50)->nullable();
            $table->string('storage_location')->default('Server');
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->text('absent_participants')->nullable();
            $table->date('record_date')->nullable();
            $table->string('prepared_by')->nullable();
            $table->text('distribution_list')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('meeting_zapisnici', function (Blueprint $table) {
            $table->dropColumn([
                'meeting_number',
                'storage_location',
                'start_time',
                'end_time',
                'absent_participants',
                'record_date',
                'prepared_by',
                'distribution_list',
            ]);
        });
    }
};
