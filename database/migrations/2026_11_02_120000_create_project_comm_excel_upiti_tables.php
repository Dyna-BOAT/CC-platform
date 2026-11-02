<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('project_comm_excel_upiti')) {
            Schema::create('project_comm_excel_upiti', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('project_id')->index();
                $table->unsignedBigInteger('user_id')->nullable()->index();
                $table->string('title', 160);
                $table->string('list_key', 40)->nullable()->index();
                $table->json('headers');
                $table->boolean('with_status')->default(false);
                $table->string('drive_file_id', 128)->nullable();
                $table->string('drive_url', 1000)->nullable();
                $table->string('message_table', 64)->nullable();
                $table->unsignedBigInteger('message_id')->nullable();
                $table->timestamps();

                $table->index(['message_table', 'message_id']);
            });
        }

        if (! Schema::hasTable('project_comm_excel_rows')) {
            Schema::create('project_comm_excel_rows', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('upit_id')->index();
                $table->unsignedInteger('row_index')->default(0);
                $table->string('status', 1)->nullable()->index();
                $table->json('cells');
                $table->timestamps();

                $table->foreign('upit_id')
                    ->references('id')
                    ->on('project_comm_excel_upiti')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('project_comm_excel_rows');
        Schema::dropIfExists('project_comm_excel_upiti');
    }
};
