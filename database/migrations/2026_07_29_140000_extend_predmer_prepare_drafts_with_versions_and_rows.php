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
                $table->string('document_type', 32)->default('predmer');
            }
            if (! Schema::hasColumn('predmer_prepare_drafts', 'version_no')) {
                $table->unsignedInteger('version_no')->default(1);
            }
            if (! Schema::hasColumn('predmer_prepare_drafts', 'source_count')) {
                $table->unsignedInteger('source_count')->default(0);
            }
            if (! Schema::hasColumn('predmer_prepare_drafts', 'confirmed_at')) {
                $table->timestamp('confirmed_at')->nullable();
            }
            if (! Schema::hasColumn('predmer_prepare_drafts', 'confirmed_by')) {
                $table->unsignedBigInteger('confirmed_by')->nullable();
            }
        });

        if (
            Schema::hasColumn('predmer_prepare_drafts', 'confirmed_by')
            && ! $this->foreignKeyExists('predmer_prepare_drafts', 'ppd_confirmed_by_fk')
        ) {
            Schema::table('predmer_prepare_drafts', function (Blueprint $table) {
                $table->foreign('confirmed_by', 'ppd_confirmed_by_fk')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
            });
        }

        if (! $this->indexExists('predmer_prepare_drafts', 'ppd_project_type_version_idx')) {
            Schema::table('predmer_prepare_drafts', function (Blueprint $table) {
                $table->index(['project_id', 'document_type', 'version_no'], 'ppd_project_type_version_idx');
            });
        }

        if (! Schema::hasTable('predmer_prepare_draft_sources')) {
            Schema::create('predmer_prepare_draft_sources', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('predmer_prepare_draft_id');
                $table->string('source_key', 500)->nullable();
                $table->string('source_file', 500)->nullable();
                $table->string('source_sheet', 255)->nullable();
                $table->string('source_label', 255)->nullable();
                $table->string('file_path', 1000)->nullable();
                $table->unsignedInteger('row_count')->default(0);
                $table->unsignedInteger('sort_order')->default(0);
                $table->json('meta')->nullable();
                $table->timestamps();

                $table->foreign('predmer_prepare_draft_id', 'ppds_draft_fk')
                    ->references('id')
                    ->on('predmer_prepare_drafts')
                    ->cascadeOnDelete();
                $table->index(['predmer_prepare_draft_id', 'sort_order'], 'ppds_draft_sort_idx');
            });
        }

        if (! Schema::hasTable('predmer_prepare_draft_rows')) {
            Schema::create('predmer_prepare_draft_rows', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('predmer_prepare_draft_id');
                $table->unsignedBigInteger('predmer_prepare_draft_source_id')->nullable();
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
                $table->unsignedBigInteger('grupa_radova_id')->nullable();
                $table->unsignedBigInteger('vrsta_radova_id')->nullable();
                $table->unsignedBigInteger('pozicija_radova_id')->nullable();
                $table->unsignedBigInteger('podpozicija_radova_id')->nullable();
                $table->longText('napomene')->nullable();
                $table->string('planirani_pocetak', 20)->nullable();
                $table->string('planirani_kraj', 20)->nullable();
                $table->string('pocetak_ir', 20)->nullable();
                $table->string('kraj_ir', 20)->nullable();
                $table->json('row_payload')->nullable();
                $table->timestamps();

                $table->foreign('predmer_prepare_draft_id', 'ppdr_draft_fk')
                    ->references('id')
                    ->on('predmer_prepare_drafts')
                    ->cascadeOnDelete();
                $table->foreign('predmer_prepare_draft_source_id', 'ppdr_source_fk')
                    ->references('id')
                    ->on('predmer_prepare_draft_sources')
                    ->nullOnDelete();
                $table->foreign('grupa_radova_id', 'ppdr_grupa_fk')
                    ->references('id')
                    ->on('grupa_radovas')
                    ->nullOnDelete();
                $table->foreign('vrsta_radova_id', 'ppdr_vrsta_fk')
                    ->references('id')
                    ->on('vrsta_radovas')
                    ->nullOnDelete();
                $table->foreign('pozicija_radova_id', 'ppdr_pozicija_fk')
                    ->references('id')
                    ->on('pozicija_radovas')
                    ->nullOnDelete();
                $table->foreign('podpozicija_radova_id', 'ppdr_podpozicija_fk')
                    ->references('id')
                    ->on('podpozicija_radovas')
                    ->nullOnDelete();
                $table->index(['predmer_prepare_draft_id', 'row_index'], 'ppdr_draft_row_idx');
                $table->index(['predmer_prepare_draft_source_id', 'sort_index'], 'ppdr_source_sort_idx');
            });
        }

        if (! Schema::hasTable('predmer_prepare_draft_row_histories')) {
            Schema::create('predmer_prepare_draft_row_histories', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('predmer_prepare_draft_row_id');
                $table->unsignedBigInteger('user_id')->nullable();
                $table->string('field_name', 100);
                $table->longText('old_value')->nullable();
                $table->longText('new_value')->nullable();
                $table->string('change_reason', 255)->nullable();
                $table->timestamps();

                $table->foreign('predmer_prepare_draft_row_id', 'ppdrh_row_fk')
                    ->references('id')
                    ->on('predmer_prepare_draft_rows')
                    ->cascadeOnDelete();
                $table->foreign('user_id', 'ppdrh_user_fk')
                    ->references('id')
                    ->on('users')
                    ->nullOnDelete();
                $table->index(['predmer_prepare_draft_row_id', 'field_name'], 'ppdrh_row_field_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('predmer_prepare_draft_row_histories');
        Schema::dropIfExists('predmer_prepare_draft_rows');
        Schema::dropIfExists('predmer_prepare_draft_sources');

        Schema::table('predmer_prepare_drafts', function (Blueprint $table) {
            if (Schema::hasColumn('predmer_prepare_drafts', 'confirmed_by')) {
                if ($this->foreignKeyExists('predmer_prepare_drafts', 'ppd_confirmed_by_fk')) {
                    $table->dropForeign('ppd_confirmed_by_fk');
                }
                $table->dropColumn('confirmed_by');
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
            if ($this->indexExists('predmer_prepare_drafts', 'ppd_project_type_version_idx')) {
                $table->dropIndex('ppd_project_type_version_idx');
            }
        });
    }

    private function foreignKeyExists(string $table, string $foreignKeyName): bool
    {
        $connection = Schema::getConnection();
        if ($connection->getDriverName() === 'sqlite') {
            $rows = $connection->select(
                "SELECT sql FROM sqlite_master WHERE type = 'table' AND name = ?",
                [$table]
            );

            return ! empty($rows) && str_contains((string) ($rows[0]->sql ?? ''), $foreignKeyName);
        }

        $database = $connection->getDatabaseName();

        $result = $connection->select(
            'SELECT 1 FROM information_schema.table_constraints WHERE table_schema = ? AND table_name = ? AND constraint_name = ? AND constraint_type = ? LIMIT 1',
            [$database, $table, $foreignKeyName, 'FOREIGN KEY']
        );

        return ! empty($result);
    }

    private function indexExists(string $table, string $indexName): bool
    {
        $connection = Schema::getConnection();
        if ($connection->getDriverName() === 'sqlite') {
            $rows = $connection->select(
                "SELECT name FROM sqlite_master WHERE type = 'index' AND name = ?",
                [$indexName]
            );

            return ! empty($rows);
        }

        $database = $connection->getDatabaseName();

        $result = $connection->select(
            'SELECT 1 FROM information_schema.statistics WHERE table_schema = ? AND table_name = ? AND index_name = ? LIMIT 1',
            [$database, $table, $indexName]
        );

        return ! empty($result);
    }
};
