<?php

namespace App\Console\Commands;

use App\Jobs\ProcessDocumentForAIJob;
use App\Models\AiDocument;
use App\Models\DinamikaIzvodjenja;
use App\Models\PlanNabavka;
use App\Models\PlanUgovaranja;
use App\Models\ProjectWeeklyReport;
use App\Models\Tender;
use App\Models\UgovorInvestitor;
use App\Models\UgovorPodizvodjac;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class AiIndexDocumentsCommand extends Command
{
    protected $signature = 'ai:index-documents
                            {--sync : Run jobs synchronously}
                            {--seed-from-mysql : Seed ai_documents from MySQL text fields}
                            {--project= : Limit seed/index to one project_id}
                            {--id= : Index only this ai_documents.id}
                            {--source= : Limit by source (e.g. manual, mysql)}
                            {--limit=500 : Max documents to process after seed}';

    protected $description = 'Index ai_documents into Qdrant (chunk + embed + upsert)';

    public function handle(): int
    {
        if ($this->option('seed-from-mysql')) {
            $seeded = $this->seedFromMysql();
            $this->info("Seeded {$seeded} document(s) from MySQL text fields.");
        }

        $limit = max(1, (int) $this->option('limit'));
        $query = AiDocument::query()
            ->where('status', 'active')
            ->whereNotNull('content')
            ->where('content', '!=', '')
            ->orderBy('id');

        if ($this->option('id')) {
            $query->where('id', (int) $this->option('id'));
        } else {
            $query->limit($limit);
        }

        if ($this->option('project')) {
            $query->where('project_id', (int) $this->option('project'));
        }

        if ($this->option('source')) {
            $query->where('source', (string) $this->option('source'));
        }

        $docs = $query->get();
        if ($docs->isEmpty()) {
            $this->warn('No active ai_documents with content found.');

            return self::SUCCESS;
        }

        $this->info('OLLAMA_BASE_URL: '.(string) config('ai.ollama.base_url'));
        $this->info('Embedding model: '.(string) config('ai.ollama.embedding_model'));

        $sync = (bool) $this->option('sync');
        $indexed = 0;
        $skipped = 0;
        foreach ($docs as $doc) {
            if (! $doc->needsAiIndexing()) {
                $skipped++;
                $this->line("Skip #{$doc->id} [{$doc->document_type}] {$doc->title} (already indexed)");
                continue;
            }

            if ($sync) {
                ProcessDocumentForAIJob::dispatchSync($doc->id);
                $this->line("Indexed #{$doc->id} [{$doc->document_type}] {$doc->title}");
            } else {
                ProcessDocumentForAIJob::dispatch($doc->id);
                $this->line("Queued #{$doc->id} [{$doc->document_type}] {$doc->title}");
            }
            $indexed++;
        }

        $this->info("Done: indexed/queued={$indexed}, skipped_already_indexed={$skipped}.");

        return self::SUCCESS;
    }

    private function seedFromMysql(): int
    {
        $count = 0;
        $projectId = $this->option('project') ? (int) $this->option('project') : null;

        $count += $this->seedWeeklyReports($projectId);
        $count += $this->seedCommMails($projectId);
        $count += $this->seedUgovoriInvestitor($projectId);
        $count += $this->seedUgovoriPodizvodjac($projectId);
        $count += $this->seedDinamika($projectId);
        $count += $this->seedPlanUgovaranja($projectId);
        $count += $this->seedPlanNabavka($projectId);
        $count += $this->seedTenders($projectId);
        $count += $this->seedRiskSignals($projectId);

        return $count;
    }

    private function seedWeeklyReports(?int $projectId): int
    {
        if (! Schema::hasTable('project_weekly_reports')) {
            return 0;
        }

        $count = 0;
        $query = ProjectWeeklyReport::query()->orderByDesc('id')->limit(100);
        if ($projectId) {
            $query->where('project_id', $projectId);
        }

        foreach ($query->get() as $report) {
            $content = $this->joinParts([
                $report->rezime_nedelje ?? null,
                $report->vreme_uslovi ?? null,
                $report->odstupanja ?? null,
                $report->bznr_kvalitet ?? null,
                $report->plan_naredne_nedelje ?? null,
            ]);
            if ($content === '') {
                continue;
            }

            $this->upsertAiDoc(
                externalId: 'weekly_report:'.$report->id,
                projectId: $report->project_id,
                documentType: 'site_report',
                title: 'Nedeljni izveštaj #'.$report->id,
                content: $content,
                collectionKey: 'site_reports',
            );
            $count++;
        }

        return $count;
    }

    private function seedCommMails(?int $projectId): int
    {
        $count = 0;
        foreach ($this->commMailTables() as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $query = DB::table($table)
                ->whereNotNull('body')
                ->where('body', '!=', '')
                ->orderByDesc('id')
                ->limit(50);

            if ($projectId && Schema::hasColumn($table, 'project_id')) {
                $query->where('project_id', $projectId);
            }

            $cols = ['id', 'body'];
            if (Schema::hasColumn($table, 'project_id')) {
                $cols[] = 'project_id';
            }
            if (Schema::hasColumn($table, 'subject')) {
                $cols[] = 'subject';
            }

            foreach ($query->get($cols) as $row) {
                $content = trim(strip_tags((string) $row->body));
                if ($content === '') {
                    continue;
                }

                $this->upsertAiDoc(
                    externalId: $table.':'.$row->id,
                    projectId: $row->project_id ?? null,
                    documentType: 'comm_mail',
                    title: ($row->subject ?? null) ?: Str::limit($content, 60),
                    content: $content,
                    collectionKey: 'meetings',
                );
                $count++;
            }
        }

        return $count;
    }

    private function seedUgovoriInvestitor(?int $projectId): int
    {
        if (! Schema::hasTable('ugovor_investitors')) {
            return 0;
        }

        $count = 0;
        $query = UgovorInvestitor::query()->orderByDesc('id')->limit(100);
        if ($projectId) {
            $query->where('project_id', $projectId);
        }

        foreach ($query->get() as $ugovor) {
            $content = $this->joinLabeled([
                'Predmet' => $ugovor->predmet_ugovora ?? null,
                'Grupa radova' => $ugovor->grupa_radova ?? null,
                'Vrsta radova' => $ugovor->vrsta_radova ?? null,
                'Uslovi plaćanja' => $ugovor->uslovi_placanja ?? null,
                'Obaveza izvođača' => $ugovor->obaveza_izvodjaca ?? null,
                'Obaveza investitora' => $ugovor->obaveza_investitora ?? null,
                'Primopredaja' => $ugovor->primopredaja ?? null,
                'Raskid' => $ugovor->raskid_ugovora ?? null,
                'Rešavanje sporova' => $ugovor->resavanje_sporova ?? null,
                'Izmene i dopune' => $ugovor->izmene_dopune ?? null,
                'Prelazne odredbe' => $ugovor->prelazne_odredbe ?? null,
                'Završne odredbe' => $ugovor->zavrsne_odredbe ?? null,
                'Garantni rok' => $ugovor->garantni_rok ?? null,
            ]);
            if ($content === '') {
                continue;
            }

            $this->upsertAiDoc(
                externalId: 'ugovor_investitor:'.$ugovor->id,
                projectId: $ugovor->project_id,
                documentType: 'contract',
                title: 'Ugovor investitor #'.$ugovor->id.($ugovor->predmet_ugovora ? ' — '.Str::limit($ugovor->predmet_ugovora, 50) : ''),
                content: $content,
                collectionKey: 'contracts',
            );
            $count++;
        }

        if (Schema::hasTable('anex_ugovor_investitors')) {
            $anexQuery = DB::table('anex_ugovor_investitors')->orderByDesc('id')->limit(100);
            if ($projectId) {
                $anexQuery->where('project_id', $projectId);
            }
            foreach ($anexQuery->get() as $anex) {
                $content = $this->joinLabeled([
                    'Predmet aneksa' => $anex->predmet_ugovora ?? null,
                    'Uslovi plaćanja' => $anex->uslovi_placanja ?? null,
                ]);
                if ($content === '') {
                    continue;
                }
                $this->upsertAiDoc(
                    externalId: 'anex_ugovor_investitor:'.$anex->id,
                    projectId: $anex->project_id ?? null,
                    documentType: 'contract_annex',
                    title: 'Aneks ugovora investitor #'.$anex->id,
                    content: $content,
                    collectionKey: 'contracts',
                );
                $count++;
            }
        }

        return $count;
    }

    private function seedUgovoriPodizvodjac(?int $projectId): int
    {
        if (! Schema::hasTable('ugovor_podizvodjacs')) {
            return 0;
        }

        $count = 0;
        $query = UgovorPodizvodjac::query()
            ->with([
                'planUgovaranja:id,project_id,opis,sifra,sifra_ugovaranja,kooperant',
                'partner:id,naziv',
            ])
            ->orderByDesc('id')
            ->limit(150);

        if ($projectId) {
            $query->whereHas('planUgovaranja', fn ($q) => $q->where('project_id', $projectId));
        }

        foreach ($query->get() as $ugovor) {
            $avansIznos = $ugovor->izracunatiAvansIznos();
            $content = $this->joinLabeled([
                'Partner' => $ugovor->partner?->naziv ?? $ugovor->planUgovaranja?->kooperant ?? null,
                'Stavka plana' => $ugovor->planUgovaranja?->opis ?? null,
                'Šifra' => $ugovor->planUgovaranja?->sifra_ugovaranja ?? $ugovor->planUgovaranja?->sifra ?? null,
                'Ugovorena vrednost' => $ugovor->vrednost !== null
                    ? number_format((float) $ugovor->vrednost, 2, ',', '.').' '.($ugovor->valuta ?: 'RSD')
                    : null,
                'Avans ugovoren' => $ugovor->avans ? 'da' : 'ne',
                'Avans procenat' => $ugovor->avans ? number_format($ugovor->avansProcenat(), 2, ',', '.').'%' : null,
                'Avans iznos' => $avansIznos > 0
                    ? number_format($avansIznos, 2, ',', '.').' '.($ugovor->valuta ?: 'RSD')
                    : null,
                'Početak' => $ugovor->pocetak?->format('d.m.Y'),
                'Kraj' => $ugovor->kraj?->format('d.m.Y'),
                'Uslovi plaćanja' => $ugovor->uslovi_placanja ?? null,
                'Napomene' => $ugovor->napomene ?? null,
                'Valuta' => $ugovor->valuta ?? null,
            ]);
            if ($content === '') {
                continue;
            }

            $this->upsertAiDoc(
                externalId: 'ugovor_podizvodjac:'.$ugovor->id,
                projectId: $ugovor->planUgovaranja?->project_id,
                documentType: 'subcontract',
                title: 'Ugovor podizvođač #'.$ugovor->id.($ugovor->partner?->naziv ? ' — '.$ugovor->partner->naziv : ''),
                content: $content,
                collectionKey: 'contracts',
            );
            $count++;
        }

        return $count;
    }

    private function seedDinamika(?int $projectId): int
    {
        if (! Schema::hasTable('dinamika_izvodjenjas')) {
            return 0;
        }

        $count = 0;
        $query = DinamikaIzvodjenja::query()
            ->orderByDesc('id')
            ->limit(300);

        if ($projectId) {
            $query->where('project_id', $projectId);
        }

        // Prefer latest verzija per project when possible
        if (Schema::hasColumn('dinamika_izvodjenjas', 'verzija_br')) {
            // Still take recent rows; content filter below skips empties
        }

        foreach ($query->get() as $row) {
            $content = $this->joinLabeled([
                'Šifra' => $row->sifra ?? $row->sifra_ugovaranja ?? null,
                'WBS' => $row->wbs_kod ?? null,
                'Opis radova' => $row->opis_radova ?? null,
                'Lokacija' => $row->lokacija_na_objektu_opis ?? null,
                'Napomene' => $row->napomene ?? null,
                'Status' => $row->status_aktivnosti ?? null,
                'Jedinica mere' => $row->jedinica_mere ?? null,
            ]);
            if ($content === '' || mb_strlen($content) < 20) {
                continue;
            }

            $this->upsertAiDoc(
                externalId: 'dinamika:'.$row->id,
                projectId: $row->project_id,
                documentType: 'dinamika',
                title: 'Dinamika #'.$row->id.($row->opis_radova ? ' — '.Str::limit($row->opis_radova, 50) : ''),
                content: $content,
                collectionKey: 'documents',
            );
            $count++;
        }

        return $count;
    }

    private function seedPlanUgovaranja(?int $projectId): int
    {
        if (! Schema::hasTable('plan_ugovaranjas')) {
            return 0;
        }

        $count = 0;
        $query = PlanUgovaranja::query()->orderByDesc('id')->limit(300);
        if ($projectId) {
            $query->where('project_id', $projectId);
        }
        if (method_exists(PlanUgovaranja::class, 'bootSoftDeletes') || in_array('Illuminate\\Database\\Eloquent\\SoftDeletes', class_uses_recursive(PlanUgovaranja::class), true)) {
            // SoftDeletes already excludes deleted via global scope
        }

        foreach ($query->get() as $row) {
            $content = $this->joinLabeled([
                'Šifra' => $row->sifra ?? $row->sifra_ugovaranja ?? null,
                'Opis' => $row->opis ?? null,
                'Napomene' => Schema::hasColumn('plan_ugovaranjas', 'napomene') ? ($row->napomene ?? null) : null,
                'Predlog ugovaranja' => Schema::hasColumn('plan_ugovaranjas', 'predlog_ugovaranja') ? ($row->predlog_ugovaranja ?? null) : null,
                'Razlog odbijanja' => Schema::hasColumn('plan_ugovaranjas', 'razlog_odbijanja_ponude') ? ($row->razlog_odbijanja_ponude ?? null) : null,
                'Dinamika plaćanja' => Schema::hasColumn('plan_ugovaranjas', 'dinamika_placanja') ? ($row->dinamika_placanja ?? null) : null,
                'Kooperant' => $row->kooperant ?? null,
                'Status' => $row->status ?? null,
                'Vrsta obračuna' => Schema::hasColumn('plan_ugovaranjas', 'vrsta_obracuna') ? ($row->vrsta_obracuna ?? null) : null,
            ]);
            if ($content === '' || mb_strlen($content) < 15) {
                continue;
            }

            $this->upsertAiDoc(
                externalId: 'plan_ugovaranja:'.$row->id,
                projectId: $row->project_id,
                documentType: 'plan_ugovaranja',
                title: 'Plan ugovaranja #'.$row->id.($row->opis ? ' — '.Str::limit($row->opis, 50) : ''),
                content: $content,
                collectionKey: 'documents',
            );
            $count++;
        }

        return $count;
    }

    private function seedPlanNabavka(?int $projectId): int
    {
        if (! Schema::hasTable('plan_nabavkas')) {
            return 0;
        }

        $count = 0;
        $query = PlanNabavka::query()->orderByDesc('id')->limit(300);
        if ($projectId) {
            $query->where('project_id', $projectId);
        }

        foreach ($query->get() as $row) {
            $content = $this->joinLabeled([
                'Naziv materijala' => $row->naziv_materijala ?? null,
                'Opis materijala' => $row->opis_materijala ?? null,
                'Napomena' => $row->napomena ?? null,
                'Proizvođač' => $row->proizvodjac ?? null,
                'Poreklo' => $row->poreklo ?? null,
                'Uslovi plaćanja' => $row->uslovi_placanja ?? null,
                'Grupa radova' => $row->grupa_radova ?? null,
                'Pozicija' => $row->pozicija ?? $row->pozicija_predmera ?? null,
                'Status' => $row->status ?? null,
            ]);
            if ($content === '' || mb_strlen($content) < 10) {
                continue;
            }

            $this->upsertAiDoc(
                externalId: 'plan_nabavka:'.$row->id,
                projectId: $row->project_id,
                documentType: 'plan_nabavka',
                title: 'Plan nabavke #'.$row->id.($row->naziv_materijala ? ' — '.Str::limit($row->naziv_materijala, 50) : ''),
                content: $content,
                collectionKey: 'documents',
            );
            $count++;
        }

        return $count;
    }

    private function seedTenders(?int $projectId): int
    {
        if (! Schema::hasTable('tenders')) {
            return 0;
        }

        // Tenderi nemaju project_id; --project filtrira preko projekata koji su vezani na tender (ako postoji veza).
        $count = 0;
        $query = Tender::query()->orderByDesc('id')->limit(200);

        if ($projectId && Schema::hasTable('projects') && Schema::hasColumn('projects', 'tender_id')) {
            $tenderIds = DB::table('projects')->where('id', $projectId)->whereNotNull('tender_id')->pluck('tender_id');
            if ($tenderIds->isEmpty()) {
                return 0;
            }
            $query->whereIn('id', $tenderIds);
        } elseif ($projectId) {
            // Nema direktne veze — seed svih tendera i dalje (project filter se ne primenjuje)
            $this->warn('Tenderi nemaju project_id; --project se ignoriše za seed tenders.');
        }

        foreach ($query->get() as $tender) {
            $content = $this->joinLabeled([
                'Naziv' => $tender->name ?? null,
                'Zavodni broj' => $tender->zavodni_broj ?? null,
                'Investitor' => $tender->investitor ?? null,
                'Projektant' => $tender->projektant ?? null,
                'Vrsta projekta' => $tender->vrsta_projekta ?? null,
                'Tip objekta' => $tender->tip_objekta ?? null,
                'Prioritet' => $tender->prioritet_tendera ?? null,
                'Način tenderisanja' => $tender->nacin_tenderisanja ?? null,
                'Način obračuna' => $tender->nacin_obracuna ?? null,
                'Sektor' => $tender->sektor ?? null,
                'Lokacija' => trim(implode(', ', array_filter([
                    $tender->drzava ?? null,
                    $tender->grad ?? null,
                    $tender->adresa ?? null,
                ]))) ?: null,
                'Status' => $tender->status ?? null,
                'Napomena' => $tender->napomena ?? null,
            ]);

            if ($content === '' || mb_strlen($content) < 10) {
                continue;
            }

            $linkedProjectId = null;
            if (Schema::hasTable('projects') && Schema::hasColumn('projects', 'tender_id')) {
                $linkedProjectId = DB::table('projects')->where('tender_id', $tender->id)->value('id');
                $linkedProjectId = $linkedProjectId ? (int) $linkedProjectId : null;
            }

            $this->upsertAiDoc(
                externalId: 'tender:'.$tender->id,
                projectId: $linkedProjectId,
                documentType: 'tender',
                title: 'Tender #'.$tender->id.($tender->name ? ' — '.Str::limit($tender->name, 50) : ''),
                content: $content,
                collectionKey: 'tenders',
            );
            $count++;
        }

        return $count;
    }

    /**
     * Sve što može predstavljati rizik → scp_risks (za Risk Agent RAG).
     */
    private function seedRiskSignals(?int $projectId): int
    {
        $count = 0;

        // Dinamika sa signalima kašnjenja / rizika
        if (Schema::hasTable('dinamika_izvodjenjas')) {
            $q = DinamikaIzvodjenja::query()->orderByDesc('id')->limit(200);
            if ($projectId) {
                $q->where('project_id', $projectId);
            }
            foreach ($q->get() as $row) {
                $blob = mb_strtolower(trim(implode(' ', array_filter([
                    $row->status_aktivnosti ?? null,
                    $row->napomene ?? null,
                    $row->opis_radova ?? null,
                ]))));
                if ($blob === '' || ! preg_match('/kasn|kašn|rizik|reklam|odlag|blokad|problem/u', $blob)) {
                    continue;
                }
                $content = $this->joinLabeled([
                    'Tip signala' => 'dinamika',
                    'Šifra' => $row->sifra ?? null,
                    'Opis radova' => $row->opis_radova ?? null,
                    'Status' => $row->status_aktivnosti ?? null,
                    'Napomene' => $row->napomene ?? null,
                    'Lokacija' => $row->lokacija_na_objektu_opis ?? null,
                ]);
                if ($content === '') {
                    continue;
                }
                $this->upsertAiDoc(
                    externalId: 'risk_dinamika:'.$row->id,
                    projectId: $row->project_id,
                    documentType: 'risk_signal',
                    title: 'Risk signal dinamika #'.$row->id,
                    content: $content,
                    collectionKey: 'risks',
                );
                $count++;
            }
        }

        // Plan ugovaranja — odbijanja / rizik napomene
        if (Schema::hasTable('plan_ugovaranjas')) {
            $hasRazlog = Schema::hasColumn('plan_ugovaranjas', 'razlog_odbijanja_ponude');
            $hasNapomene = Schema::hasColumn('plan_ugovaranjas', 'napomene');
            $q = PlanUgovaranja::query()->orderByDesc('id')->limit(150);
            if ($projectId) {
                $q->where('project_id', $projectId);
            }
            foreach ($q->get() as $row) {
                $blob = mb_strtolower(trim(implode(' ', array_filter([
                    $hasRazlog ? ($row->razlog_odbijanja_ponude ?? null) : null,
                    $hasNapomene ? ($row->napomene ?? null) : null,
                    $row->status ?? null,
                ]))));
                if ($blob === '' || ! preg_match('/odbij|rizik|kasn|kašn|problem|reklam/u', $blob)) {
                    continue;
                }
                $content = $this->joinLabeled([
                    'Tip signala' => 'plan_ugovaranja',
                    'Opis' => $row->opis ?? null,
                    'Status' => $row->status ?? null,
                    'Kooperant' => $row->kooperant ?? null,
                    'Razlog odbijanja' => $hasRazlog ? ($row->razlog_odbijanja_ponude ?? null) : null,
                    'Napomene' => $hasNapomene ? ($row->napomene ?? null) : null,
                ]);
                $this->upsertAiDoc(
                    externalId: 'risk_plan_ug:'.$row->id,
                    projectId: $row->project_id,
                    documentType: 'risk_signal',
                    title: 'Risk signal plan ugovaranja #'.$row->id,
                    content: $content,
                    collectionKey: 'risks',
                );
                $count++;
            }
        }

        // Sačuvani risk_events
        if (Schema::hasTable('risk_events')) {
            $q = \App\Models\RiskEvent::query()->orderByDesc('id')->limit(200);
            if ($projectId) {
                $q->where('project_id', $projectId);
            }
            foreach ($q->get() as $row) {
                $content = $this->joinLabeled([
                    'Tip rizika' => $row->risk_type,
                    'Naslov' => $row->title,
                    'Opis' => $row->description,
                    'Verovatnoća' => $row->probability,
                    'Uticaj' => $row->impact,
                    'Status' => $row->status,
                    'Akcija' => $row->recommended_action,
                    'Izvor' => $row->source,
                ]);
                $this->upsertAiDoc(
                    externalId: 'risk_event:'.$row->id,
                    projectId: $row->project_id,
                    documentType: 'risk_event',
                    title: 'Risk event #'.$row->id.' — '.$row->title,
                    content: $content,
                    collectionKey: 'risks',
                );
                $count++;
            }
        }

        return $count;
    }

    private function upsertAiDoc(
        string $externalId,
        ?int $projectId,
        string $documentType,
        string $title,
        string $content,
        string $collectionKey,
    ): void {
        AiDocument::query()->updateOrCreate(
            [
                'source' => 'mysql',
                'external_id' => $externalId,
            ],
            [
                'project_id' => $projectId,
                'document_type' => $documentType,
                'title' => $title,
                'content' => $content,
                'version' => 1,
                'status' => 'active',
                'collection_key' => $collectionKey,
            ]
        );
    }

    /**
     * @param  list<mixed>  $parts
     */
    private function joinParts(array $parts): string
    {
        $clean = array_values(array_filter(
            array_map(fn ($v) => is_string($v) ? trim(strip_tags($v)) : (filled($v) ? trim((string) $v) : ''), $parts),
            fn ($v) => $v !== ''
        ));

        return trim(implode("\n\n", $clean));
    }

    /**
     * @param  array<string, mixed>  $labeled
     */
    private function joinLabeled(array $labeled): string
    {
        $lines = [];
        foreach ($labeled as $label => $value) {
            if (! filled($value)) {
                continue;
            }
            $text = trim(strip_tags((string) $value));
            if ($text === '') {
                continue;
            }
            $lines[] = $label.': '.$text;
        }

        return trim(implode("\n", $lines));
    }

    /**
     * @return list<string>
     */
    private function commMailTables(): array
    {
        return [
            'project_comm_mail_dopisi',
            'project_comm_mail_rfi',
            'project_comm_mail_rfc',
            'project_comm_mail_ms',
            'project_comm_mail_obavestenja',
        ];
    }
}
