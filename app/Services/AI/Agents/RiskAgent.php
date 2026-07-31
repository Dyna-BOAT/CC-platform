<?php

namespace App\Services\AI\Agents;

use App\Models\DinamikaIzvodjenja;
use App\Models\PlanUgovaranja;
use App\Models\Project;
use App\Models\RiskEvent;
use App\Models\UgovorPodizvodjac;
use App\Services\AI\Chat\OllamaChatService;
use App\Services\AI\Chat\ProjectRagRetriever;
use App\Services\AI\Risk\DinamikaProgressAnalyzer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class RiskAgent implements AiAgentInterface
{
    public function __construct(
        private readonly ProjectRagRetriever $retriever,
        private readonly OllamaChatService $ollama,
        private readonly DinamikaProgressAnalyzer $dinamikaProgress,
    ) {}

    public function name(): string
    {
        return 'risk';
    }

    public function intents(): array
    {
        return ['risk', 'risk_analyze', 'risk_delay', 'risk_weekly'];
    }

    public function canHandle(string $question): bool
    {
        $q = mb_strtolower($question);

        return (bool) preg_match(
            '/rizik|ka[sš]njen|delay|reklamacij|incident|upozoren|mitigac|risk\b|predvidi\s+ka[sš]njen|nedeljn\w*\s+risk|analiz\w*\s+rizik/u',
            $q
        );
    }

    public function handle(Project $project, string $question): array
    {
        $q = mb_strtolower($question);

        if (preg_match('/nedeljn|weekly\s+report|izve[sš]taj/u', $q)) {
            return $this->generateWeeklyReport($project, $question);
        }

        if (preg_match('/predvidi|predict|ka[sš]njen/u', $q) && ! preg_match('/analiz/u', $q)) {
            return $this->predictDelay($project, $question);
        }

        if (preg_match('/preporu[cč]i|akcij|mitig/u', $q)) {
            return $this->recommendAction($project, $question);
        }

        return $this->analyzeProject($project, $question);
    }

    /**
     * @return array{answer: string, sources: list<array<string, mixed>>, context_used: bool, agent: string, risks: list<array<string, mixed>>}
     */
    public function analyzeProject(Project $project, string $question = 'Analiziraj rizike projekta'): array
    {
        return $this->runRiskLlm($project, $question, 'analyze');
    }

    /**
     * @return array{answer: string, sources: list<array<string, mixed>>, context_used: bool, agent: string, risks: list<array<string, mixed>>}
     */
    public function detectRisks(Project $project, string $question = 'Detektuj rizike'): array
    {
        return $this->runRiskLlm($project, $question, 'detect');
    }

    /**
     * @return array{answer: string, sources: list<array<string, mixed>>, context_used: bool, agent: string, risks: list<array<string, mixed>>}
     */
    public function predictDelay(Project $project, string $question = 'Predvidi kašnjenja'): array
    {
        return $this->runRiskLlm(
            $project,
            $question."\nFokus: predviđanje kašnjenja. Koristi DINAMIKA NAPREDAK "
            .'(broj/procenat završenih pozicija, zaostatak vs plan IR, liste sa proteklim kraj_ir). '
            .'Poveži i sa rizikom plaćanja ako % dinamike i situacije divergiraju.',
            'delay'
        );
    }

    /**
     * @return array{answer: string, sources: list<array<string, mixed>>, context_used: bool, agent: string, risks: list<array<string, mixed>>}
     */
    public function recommendAction(Project $project, string $question = 'Preporuči akcije'): array
    {
        $open = RiskEvent::query()
            ->where('project_id', $project->id)
            ->whereIn('status', ['open', 'mitigating'])
            ->orderByDesc('id')
            ->limit(30)
            ->get();

        if ($open->isEmpty()) {
            $detected = $this->detectRisks($project, 'Detektuj rizike pa predloži akcije');
            $openText = $detected['answer'];
        } else {
            $openText = $open->map(function (RiskEvent $r) {
                return sprintf(
                    '- [%s] %s (P%d×I%d) status=%s | %s',
                    $r->risk_type,
                    $r->title,
                    $r->probability ?? 0,
                    $r->impact ?? 0,
                    $r->status,
                    Str::limit((string) $r->description, 160)
                );
            })->implode("\n");
        }

        $system = RiskPrompt::system($project->name, (int) $project->id)
            ."\nFokus: preporuke akcija za postojeće/otvorene rizike.";

        $answer = $this->ollama->chat([
            ['role' => 'system', 'content' => $system],
            ['role' => 'user', 'content' => "Otvoreni rizici / kontekst:\n{$openText}\n\nPitanje:\n{$question}"],
        ]);

        $risks = $this->parseRisksJson($answer);
        $this->persistRisks($project, $risks, 'agent_recommend');

        return [
            'answer' => $this->stripRisksJson($answer),
            'sources' => [],
            'context_used' => true,
            'agent' => $this->name(),
            'risks' => $risks,
        ];
    }

    /**
     * @return array{answer: string, sources: list<array<string, mixed>>, context_used: bool, agent: string, risks: list<array<string, mixed>>}
     */
    public function generateWeeklyReport(Project $project, string $question = 'Nedeljni risk izveštaj'): array
    {
        $bundle = $this->buildContextBundle($project, $question);

        $answer = $this->ollama->chat([
            ['role' => 'system', 'content' => RiskPrompt::weeklyReportSystem($project->name)],
            ['role' => 'user', 'content' => $bundle['text']."\n\nZahtev:\n{$question}"],
        ]);

        return [
            'answer' => $answer,
            'sources' => $bundle['sources'],
            'context_used' => $bundle['sources'] !== [],
            'agent' => $this->name(),
            'risks' => [],
        ];
    }

    /**
     * @return array{answer: string, sources: list<array<string, mixed>>, context_used: bool, agent: string, risks: list<array<string, mixed>>}
     */
    private function runRiskLlm(Project $project, string $question, string $mode): array
    {
        $bundle = $this->buildContextBundle($project, $question);

        $answer = $this->ollama->chat([
            ['role' => 'system', 'content' => RiskPrompt::system($project->name, (int) $project->id)],
            ['role' => 'user', 'content' => $bundle['text']."\n\nMode: {$mode}\nPitanje:\n{$question}"],
        ]);

        $risks = $this->parseRisksJson($answer);
        $this->persistRisks($project, $risks, 'agent_'.$mode);

        return [
            'answer' => $this->stripRisksJson($answer),
            'sources' => $bundle['sources'],
            'context_used' => $bundle['sources'] !== [] || $bundle['structured'] !== '',
            'agent' => $this->name(),
            'risks' => $risks,
        ];
    }

    /**
     * @return array{text: string, sources: list<array<string, mixed>>, structured: string}
     */
    private function buildContextBundle(Project $project, string $question): array
    {
        $hits = $this->retriever->retrieve($project, $question.' rizik kašnjenje reklamacija ugovor dinamika', 6);
        // Prefer risks collection hits by re-query boost: merge extra from risks collection via general retrieve already

        $rag = $this->retriever->buildContext($hits);
        $structured = $this->structuredSignals($project);
        $existing = $this->existingRisksText($project);

        $sources = array_map(fn ($h) => $h->toArray(), $hits);

        $text = "=== RAG kontekst (Qdrant) ===\n{$rag}\n\n=== MySQL signali ===\n{$structured}\n\n=== Postojeći risk_events ===\n{$existing}";

        return [
            'text' => $text,
            'sources' => $sources,
            'structured' => $structured,
        ];
    }

    private function structuredSignals(Project $project): string
    {
        $lines = [];

        // 1) Napredak dinamike — ključ za delay + payment
        $progress = $this->dinamikaProgress->analyze($project);
        $lines[] = $progress['text'];

        // 2) Pojedinačne problematične stavke dinamike (status / napomena)
        if (Schema::hasTable('dinamika_izvodjenjas')) {
            $hasNapomene = Schema::hasColumn('dinamika_izvodjenjas', 'napomene');
            $hasStatus = Schema::hasColumn('dinamika_izvodjenjas', 'status_aktivnosti');

            $select = ['id', 'opis_radova', 'sifra'];
            if ($hasStatus) {
                $select[] = 'status_aktivnosti';
            }
            if ($hasNapomene) {
                $select[] = 'napomene';
            }

            $rows = DinamikaIzvodjenja::query()
                ->where('project_id', $project->id)
                ->where(function ($q) use ($hasStatus, $hasNapomene) {
                    if ($hasStatus) {
                        $q->whereIn('status_aktivnosti', ['kasni', 'kašnjenje', 'u_tocu', 'u toku', 'rizik', 'u_toku', 'odlozeno'])
                            ->orWhere('status_aktivnosti', 'like', '%kasn%');
                    }
                    if ($hasNapomene) {
                        $q->orWhere('napomene', 'like', '%kasn%')
                            ->orWhere('napomene', 'like', '%rizik%');
                    }
                    if (! $hasStatus && ! $hasNapomene) {
                        $q->whereRaw('1=0');
                    }
                })
                ->orderByDesc('id')
                ->limit(15)
                ->get($select);

            foreach ($rows as $row) {
                $lines[] = sprintf(
                    'DINAMIKA #%d [%s] %s | status=%s | napomena=%s',
                    $row->id,
                    $row->sifra ?? '',
                    Str::limit((string) $row->opis_radova, 80),
                    $hasStatus ? (string) ($row->status_aktivnosti ?? '') : '',
                    $hasNapomene ? Str::limit((string) ($row->napomene ?? ''), 80) : ''
                );
            }
        }

        // Plan ugovaranja — rejected / notes (kolone variraju po migracijama na serveru)
        if (Schema::hasTable('plan_ugovaranjas')) {
            $hasRazlog = Schema::hasColumn('plan_ugovaranjas', 'razlog_odbijanja_ponude');
            $hasNapomene = Schema::hasColumn('plan_ugovaranjas', 'napomene');
            $hasStatus = Schema::hasColumn('plan_ugovaranjas', 'status');
            $hasKooperant = Schema::hasColumn('plan_ugovaranjas', 'kooperant');

            $select = ['id', 'opis'];
            if ($hasStatus) {
                $select[] = 'status';
            }
            if ($hasRazlog) {
                $select[] = 'razlog_odbijanja_ponude';
            }
            if ($hasNapomene) {
                $select[] = 'napomene';
            }
            if ($hasKooperant) {
                $select[] = 'kooperant';
            }

            $plansQuery = PlanUgovaranja::query()
                ->where('project_id', $project->id)
                ->where(function ($q) use ($hasRazlog, $hasNapomene, $hasStatus) {
                    $added = false;
                    if ($hasRazlog) {
                        $q->whereNotNull('razlog_odbijanja_ponude')
                            ->where('razlog_odbijanja_ponude', '!=', '');
                        $added = true;
                    }
                    if ($hasStatus) {
                        $added ? $q->orWhere('status', 'like', '%odbijen%') : $q->where('status', 'like', '%odbijen%');
                        $added = true;
                    }
                    if ($hasNapomene) {
                        $added ? $q->orWhere('napomene', 'like', '%rizik%') : $q->where('napomene', 'like', '%rizik%');
                        $added = true;
                    }
                    if (! $added) {
                        // Nema risk kolona — uzmi poslednje stavke kao slab signal
                        $q->whereRaw('1=1');
                    }
                })
                ->orderByDesc('id')
                ->limit($hasRazlog || $hasNapomene ? 30 : 10);

            foreach ($plansQuery->get($select) as $p) {
                $lines[] = sprintf(
                    'PLAN_UG #%d %s | status=%s | kooperant=%s | odbijanje=%s | napomena=%s',
                    $p->id,
                    Str::limit((string) ($p->opis ?? ''), 60),
                    $hasStatus ? (string) ($p->status ?? '') : '',
                    $hasKooperant ? (string) ($p->kooperant ?? '') : '',
                    $hasRazlog ? Str::limit((string) ($p->razlog_odbijanja_ponude ?? ''), 80) : '',
                    $hasNapomene ? Str::limit((string) ($p->napomene ?? ''), 60) : ''
                );
            }
        }

        // Ugovori bez avansa / missing dates (light financial/org signals)
        if (Schema::hasTable('ugovor_podizvodjacs')) {
            $ugs = UgovorPodizvodjac::query()
                ->whereHas('planUgovaranja', fn ($q) => $q->where('project_id', $project->id))
                ->with(['partner:id,naziv', 'planUgovaranja:id,opis'])
                ->limit(20)
                ->get();

            foreach ($ugs as $ug) {
                $flags = [];
                if (! $ug->imaAvans()) {
                    $flags[] = 'bez_avansa';
                }
                if (! $ug->pocetak || ! $ug->kraj) {
                    $flags[] = 'nepotpuni_rokovi';
                }
                if ($flags === []) {
                    continue;
                }
                $lines[] = sprintf(
                    'UGOVOR_POD #%d %s | %s | flags=%s',
                    $ug->id,
                    $ug->partner?->naziv ?? '—',
                    Str::limit((string) ($ug->planUgovaranja?->opis ?? ''), 50),
                    implode(',', $flags)
                );
            }
        }

        // Mail keywords
        foreach (['project_comm_mail_dopisi', 'project_comm_mail_rfi', 'project_comm_mail_rfc', 'project_comm_mail_obavestenja'] as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'body')) {
                continue;
            }
            $mails = DB::table($table)
                ->where('project_id', $project->id)
                ->where(function ($q) {
                    $q->where('body', 'like', '%reklam%')
                        ->orWhere('body', 'like', '%kasn%')
                        ->orWhere('body', 'like', '%kašn%')
                        ->orWhere('body', 'like', '%rizik%')
                        ->orWhere('subject', 'like', '%reklam%')
                        ->orWhere('subject', 'like', '%kasn%');
                })
                ->orderByDesc('id')
                ->limit(15)
                ->get(['id', 'subject', 'body']);

            foreach ($mails as $m) {
                $lines[] = sprintf(
                    'MAIL %s #%d | %s | %s',
                    $table,
                    $m->id,
                    Str::limit((string) ($m->subject ?? ''), 60),
                    Str::limit(strip_tags((string) $m->body), 100)
                );
            }
        }

        return $lines === []
            ? '(Nema jakih MySQL risk signala — osloni se na RAG ako postoji.)'
            : implode("\n", $lines);
    }

    private function existingRisksText(Project $project): string
    {
        if (! Schema::hasTable('risk_events')) {
            return '(Tabela risk_events još nije migrirana.)';
        }

        $rows = RiskEvent::query()
            ->where('project_id', $project->id)
            ->orderByDesc('id')
            ->limit(40)
            ->get();

        if ($rows->isEmpty()) {
            return '(Nema sačuvanih risk_events.)';
        }

        return $rows->map(function (RiskEvent $r) {
            return sprintf(
                '#%d [%s/%s] P%d I%d — %s | %s',
                $r->id,
                $r->risk_type,
                $r->status,
                $r->probability ?? 0,
                $r->impact ?? 0,
                $r->title,
                Str::limit((string) $r->recommended_action, 80)
            );
        })->implode("\n");
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function parseRisksJson(string $answer): array
    {
        if (! preg_match('/<<<RISKS_JSON\s*(\[.*?\])\s*RISKS_JSON/s', $answer, $m)) {
            return [];
        }

        $decoded = json_decode($m[1], true);
        if (! is_array($decoded)) {
            return [];
        }

        $out = [];
        foreach ($decoded as $row) {
            if (! is_array($row) || empty($row['title'])) {
                continue;
            }
            $type = (string) ($row['risk_type'] ?? 'other');
            $type = strtolower(str_replace(['/', ' '], ['_', '_'], $type));
            if (str_contains($type, 'quality') && str_contains($type, 'safety')) {
                $type = 'quality';
            } elseif (str_contains($type, 'quality')) {
                $type = 'quality';
            } elseif (str_contains($type, 'safety') || str_contains($type, 'bezbed')) {
                $type = 'safety';
            } elseif (str_contains($type, 'delay') || str_contains($type, 'kasn')) {
                $type = 'delay';
            } elseif (str_contains($type, 'financ')) {
                $type = 'financial';
            } elseif (str_contains($type, 'organiz')) {
                $type = 'organizational';
            } elseif (str_contains($type, 'contract') || str_contains($type, 'ugovor')) {
                $type = 'contractual';
            }
            if (! in_array($type, RiskEvent::TYPES, true)) {
                $type = 'other';
            }
            $out[] = [
                'title' => Str::limit((string) $row['title'], 240),
                'risk_type' => $type,
                'probability' => max(1, min(5, (int) ($row['probability'] ?? 3))),
                'impact' => max(1, min(5, (int) ($row['impact'] ?? 3))),
                'description' => (string) ($row['description'] ?? ''),
                'recommended_action' => (string) ($row['recommended_action'] ?? ''),
                'source' => (string) ($row['source'] ?? 'agent'),
            ];
        }

        return $out;
    }

    private function stripRisksJson(string $answer): string
    {
        return trim(preg_replace('/<<<RISKS_JSON.*?RISKS_JSON/s', '', $answer) ?? $answer);
    }

    /**
     * @param  list<array<string, mixed>>  $risks
     */
    private function persistRisks(Project $project, array $risks, string $source): void
    {
        if ($risks === [] || ! Schema::hasTable('risk_events')) {
            return;
        }

        foreach ($risks as $risk) {
            RiskEvent::query()->updateOrCreate(
                [
                    'project_id' => $project->id,
                    'title' => $risk['title'],
                    'risk_type' => $risk['risk_type'],
                ],
                [
                    'description' => $risk['description'],
                    'probability' => $risk['probability'],
                    'impact' => $risk['impact'],
                    'status' => 'open',
                    'source' => $source,
                    'recommended_action' => $risk['recommended_action'],
                    'detected_at' => now(),
                    'meta' => ['agent' => 'risk'],
                ]
            );
        }
    }
}
