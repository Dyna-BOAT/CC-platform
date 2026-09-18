<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('predmer_prepare_drafts') && Schema::hasColumn('predmer_prepare_drafts', 'ponuda_dokument_id')) {
            if (! $this->indexExists('predmer_prepare_drafts', 'ppd_ponuda_dokument_idx')) {
                Schema::table('predmer_prepare_drafts', function (Blueprint $table) {
                    $table->index('ponuda_dokument_id', 'ppd_ponuda_dokument_idx');
                });
            }
        }

        if (! Schema::hasTable('predmer_prepare_draft_rows')) {
            return;
        }

        Schema::table('predmer_prepare_draft_rows', function (Blueprint $table) {
            if (! $this->indexExists('predmer_prepare_draft_rows', 'ppdr_sifra_idx')) {
                $table->index('sifra', 'ppdr_sifra_idx');
            }
            if (! $this->indexExists('predmer_prepare_draft_rows', 'ppdr_pozicija_predmera_idx')) {
                $table->index('pozicija_predmera', 'ppdr_pozicija_predmera_idx');
            }
            if (! $this->indexExists('predmer_prepare_draft_rows', 'ppdr_draft_sifra_idx')) {
                $table->index(['predmer_prepare_draft_id', 'sifra'], 'ppdr_draft_sifra_idx');
            }
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('predmer_prepare_drafts') && $this->indexExists('predmer_prepare_drafts', 'ppd_ponuda_dokument_idx')) {
            Schema::table('predmer_prepare_drafts', function (Blueprint $table) {
                $table->dropIndex('ppd_ponuda_dokument_idx');
            });
        }

        if (! Schema::hasTable('predmer_prepare_draft_rows')) {
            return;
        }

        Schema::table('predmer_prepare_draft_rows', function (Blueprint $table) {
            if ($this->indexExists('predmer_prepare_draft_rows', 'ppdr_sifra_idx')) {
                $table->dropIndex('ppdr_sifra_idx');
            }
            if ($this->indexExists('predmer_prepare_draft_rows', 'ppdr_pozicija_predmera_idx')) {
                $table->dropIndex('ppdr_pozicija_predmera_idx');
            }
            if ($this->indexExists('predmer_prepare_draft_rows', 'ppdr_draft_sifra_idx')) {
                $table->dropIndex('ppdr_draft_sifra_idx');
            }
        });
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
