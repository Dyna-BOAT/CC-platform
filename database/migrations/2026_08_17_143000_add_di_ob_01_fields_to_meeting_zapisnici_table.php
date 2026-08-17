<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meeting_zapisnici', function (Blueprint $table) {
            $table->string('meeting_number', 50)->nullable()->after('title');
            $table->string('storage_location')->default('Server')->after('location');
            $table->time('start_time')->nullable()->after('storage_location');
            $table->time('end_time')->nullable()->after('start_time');
            $table->text('absent_participants')->nullable()->after('participants');
            $table->date('record_date')->nullable()->after('meeting_date');
            $table->string('prepared_by')->nullable()->after('action_items');
            $table->text('distribution_list')->nullable()->after('prepared_by');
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
