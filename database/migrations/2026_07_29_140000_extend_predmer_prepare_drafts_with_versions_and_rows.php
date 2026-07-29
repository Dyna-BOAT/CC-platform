<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('predmer_prepare_drafts', function (Blueprint $table) {
            if (! Schema::hasColumn('predmer_prepare_drafts', 'document_type')) {
                $table->string('document_type', 32)->default('predmer')->after('user_id');
            }
            if (! Schema::hasColumn('predmer_prepare_drafts', 'version_no')) {
                $table->unsignedInteger('version_no')->default(1)->after('document_type');
            }
            if (! Schema::hasColumn('predmer_prepare_drafts', 'source_count')) {
                $table->unsignedInteger('source_count')->default(0)->after('row_count');
            }
            if (! Schema::hasColumn('predmer_prepare_drafts', 'confirmed_at')) {
                $table->timestamp('confirmed_at')->nullable()->after('dinamika_verzija_br');
            }
            if (! Schema::hasColumn('predmer_prepare_drafts', 'confirmed_by')) {
                $table->foreignId('confirmed_by')->nullable()->after('confirmed_at')->constrained('users')->nullOnDelete();
            }
        });

        Schema::table('predmer_prepare_drafts', function (Blueprint $table) {
            $table->index(['project_id', 'document_type', 'version_no'], 'ppd_project_type_version_idx');
        });

        Schema::create('predmer_prepare_draft_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('predmer_prepare_draft_id')
                ->constrained('predmer_prepare_drafts')
                ->cascadeOnDelete();
            $table->string('source_key', 500)->nullable();
            $table->string('source_file', 500)->nullable();
            $table->string('source_sheet', 255)->nullable();
            $table->string('source_label', 255)->nullable();
            $table->string('file_path', 1000)->nullable();
            $table->unsignedInteger('row_count')->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['predmer_prepare_draft_id', 'sort_order'], 'ppds_draft_sort_idx');
        });

        Schema::create('predmer_prepare_draft_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('predmer_prepare_draft_id')
                ->constrained('predmer_prepare_drafts')
                ->cascadeOnDelete();
            $table->foreignId('predmer_prepare_draft_source_id')
                ->nullable()
                ->constrained('predmer_prepare_draft_sources')
                ->nullOnDelete();
            $table->unsignedInteger('row_index')->default(0);
            $table->unsignedInteger('sort_index')->default(0);
            $table->unsignedInteger('source_row')->nullable();
            $table->string('row_type', 32)->default('stavka');
            $table->string('pozicija_predmera', 100)->nullable();
            $table->string('sifra', 100)->nullable();
            $table->longText('opis_aktivnosti')->nullable();
            $table->string('jedinica_mere', 50)->nullable();
            $table->decimal('kolicina', 18, 4)->nullable();
            $table->decimal('kolicina_predmer', 18, 4)->nullable();
            $table->decimal('cena', 18, 4)->nullable();
            $table->decimal('vrednost_izlazna_ponuda', 18, 4)->nullable();
            $table->string('tip_angazovanja', 32)->nullable();
            $table->foreignId('grupa_radova_id')->nullable()->constrained('grupa_radovas')->nullOnDelete();
            $table->foreignId('vrsta_radova_id')->nullable()->constrained('vrsta_radovas')->nullOnDelete();
            $table->foreignId('pozicija_radova_id')->nullable()->constrained('pozicija_radovas')->nullOnDelete();
            $table->foreignId('podpozicija_radova_id')->nullable()->constrained('podpozicija_radovas')->nullOnDelete();
            $table->longText('napomene')->nullable();
            $table->string('planirani_pocetak', 20)->nullable();
            $table->string('planirani_kraj', 20)->nullable();
            $table->string('pocetak_ir', 20)->nullable();
            $table->string('kraj_ir', 20)->nullable();
            $table->json('row_payload')->nullable();
            $table->timestamps();

            $table->index(['predmer_prepare_draft_id', 'row_index'], 'ppdr_draft_row_idx');
            $table->index(['predmer_prepare_draft_source_id', 'sort_index'], 'ppdr_source_sort_idx');
        });

        Schema::create('predmer_prepare_draft_row_histories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('predmer_prepare_draft_row_id')
                ->constrained('predmer_prepare_draft_rows')
                ->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('field_name', 100);
            $table->longText('old_value')->nullable();
            $table->longText('new_value')->nullable();
            $table->string('change_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['predmer_prepare_draft_row_id', 'field_name'], 'ppdrh_row_field_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('predmer_prepare_draft_row_histories');
        Schema::dropIfExists('predmer_prepare_draft_rows');
        Schema::dropIfExists('predmer_prepare_draft_sources');

        Schema::table('predmer_prepare_drafts', function (Blueprint $table) {
            if (Schema::hasColumn('predmer_prepare_drafts', 'confirmed_by')) {
                $table->dropConstrainedForeignId('confirmed_by');
            }
            if (Schema::hasColumn('predmer_prepare_drafts', 'confirmed_at')) {
                $table->dropColumn('confirmed_at');
            }
            if (Schema::hasColumn('predmer_prepare_drafts', 'source_count')) {
                $table->dropColumn('source_count');
            }
            if (Schema::hasColumn('predmer_prepare_drafts', 'version_no')) {
                $table->dropColumn('version_no');
            }
            if (Schema::hasColumn('predmer_prepare_drafts', 'document_type')) {
                $table->dropColumn('document_type');
            }
            $table->dropIndex('ppd_project_type_version_idx');
        });
    }
};
