<?php

namespace App\Services;

use App\Models\CommunicationPlan;
use App\Models\DinamikaIzvodjenja;
use App\Models\Project;
use App\Models\ProjectLicnaKarta;
use App\Models\ProjectCommMailDopunskePonude;
use App\Models\ProjectCommMailMs;
use App\Models\ProjectWeeklyReport;
use App\Models\ReportPhotoAttachment;
use App\Models\UgovorInvestitor;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class ProjectWeeklyReportService
{
    public const STATUS_OPTIONS = [
        'planirano' => 'Planirano',
        'u_toku' => 'U toku',
        'zavrseno' => 'Završeno',
        'odlozeno' => 'Odloženo',
    ];

    public const LABEL_OPTIONS = [
        'kriticna' => 'Kritična',
        'stop' => 'STOP',
        '_normal' => 'Bez prioriteta',
    ];

    public const TEMPLATE_REFERENCE = 'DI.OB.49 — Prilog 08 Nedeljni izveštaj (public/sabloniIzvodjenje/izvestaji/)';

    /**
     * @param  array{
     *   week_start?: string,
     *   week_end?: string,
     *   week?: string,
     *   verzija?: int|null,
     *   date_mode?: string,
     *   status?: list<string>,
     *   labels?: list<string>,
     * }  $filters
     * @return array<string, mixed>
     */
    public function build(Project $project, array $filters = []): array
    {
        [$weekStart, $weekEnd] = $this->resolveWeekRange($filters);

        $verzija = isset($filters['verzija']) && (int) $filters['verzija'] > 0
            ? (int) $filters['verzija']
            : $this->resolvePreferredVersion($project);

        $dateMode = in_array($filters['date_mode'] ?? 'either', ['plan', 'real', 'either'], true)
            ? ($filters['date_mode'] ?? 'either')
            : 'either';

        $statusFilter = $this->sanitizeStatusFilter($filters['status'] ?? []);
        $labelFilter = $this->sanitizeLabelFilter($filters['labels'] ?? []);

        $dinamika = $this->fetchDinamikaForWeek(
            $project,
            $verzija,
            $weekStart,
            $weekEnd,
            $dateMode,
            $statusFilter,
            $labelFilter
        );

        $rows = $dinamika['rows'];
        $saved = $this->loadSavedReport($project, $weekStart);

        $percentService = app(ProjectWeeklyReportPercentTableService::class);
        $percentTable = $percentService->build(
            $project,
            $verzija,
            $weekEnd,
            $weekStart,
            $weekEnd,
            $statusFilter,
            $labelFilter
        );
        if (
            Schema::hasColumn('project_weekly_reports', 'percent_overrides')
            && ! empty($saved?->percent_overrides)
        ) {
            $percentTable = $percentService->applyOverrides($percentTable, $saved->percent_overrides);
        }

        $manual = $this->manualFieldsFromReport($saved);
        $manual['sections'] = $this->applySuggestedSections(
            is_array($manual['sections'] ?? null) ? $manual['sections'] : [],
            $project,
            $verzija,
            $weekStart,
            $weekEnd,
            $statusFilter,
            $labelFilter
        );

        return [
            'template_reference' => self::TEMPLATE_REFERENCE,
            'week_start' => $weekStart->toDateString(),
            'week_end' => $weekEnd->toDateString(),
            'week_label' => $weekStart->format('d.m.Y').' – '.$weekEnd->format('d.m.Y'),
            'verzija' => $verzija,
            'date_mode' => $dateMode,
            'filters' => [
                'status' => $statusFilter,
                'labels' => $labelFilter,
            ],
            'header' => $this->buildHeader($project, $weekStart, $weekEnd),
            'manual' => $manual,
            'saved_report_id' => $saved?->id,
            'drive_file_path' => $saved?->drive_file_path,
            'dinamika' => $dinamika,
            'dinamika_by_grupa' => $this->groupRowsByGrupa($rows),
            'dinamika_by_status' => $this->groupRowsByStatus($rows),
            'summary' => $this->summarizeDinamika($rows),
            'available_versions' => $this->availableVersions($project),
            'percent_table' => $percentTable,
            'report_photos' => $this->reportPhotos($project, $weekStart, $weekEnd),
        ];
    }

    /**
     * Prazan payload kada build() ne uspe — stranica i dalje prikazuje UI.
     *
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    public function emptyPayload(Project $project, array $filters = []): array
    {
        [$weekStart, $weekEnd] = $this->resolveWeekRange($filters);

        return [
            'template_reference' => self::TEMPLATE_REFERENCE,
            'week_start' => $weekStart->toDateString(),
            'week_end' => $weekEnd->toDateString(),
            'week_label' => $weekStart->format('d.m.Y').' – '.$weekEnd->format('d.m.Y'),
            'verzija' => 0,
            'date_mode' => $filters['date_mode'] ?? 'either',
            'filters' => [
                'status' => $this->sanitizeStatusFilter($filters['status'] ?? []),
                'labels' => $this->sanitizeLabelFilter($filters['labels'] ?? []),
            ],
            'header' => [
                'project_name' => $project->name,
                'investitor' => $project->investitor,
                'lokacija' => null,
                'general_contractor' => config('weekly-report.general_contractor'),
                'ugovor_period' => '—',
            ],
            'manual' => $this->manualFieldsFromReport(null),
            'saved_report_id' => null,
            'drive_file_path' => null,
            'dinamika' => ['rows' => [], 'total_before_date' => 0],
            'dinamika_by_grupa' => [],
            'dinamika_by_status' => [],
            'summary' => ['total' => 0, 'by_status' => [], 'by_label' => [], 'critical_count' => 0],
            'available_versions' => [],
            'percent_table' => [
                'as_of' => $weekEnd->format('d.m.Y'),
                'rows' => [],
                'groups' => [],
                'buckets' => [],
                'summary' => [],
                'method_note' => '',
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $manual
     */
    public function saveManualFields(
        Project $project,
        Carbon $weekStart,
        Carbon $weekEnd,
        array $manual,
        ?int $userId
    ): ProjectWeeklyReport {
        if (! Schema::hasTable('project_weekly_reports')) {
            throw new \RuntimeException(
                'Tabela project_weekly_reports ne postoji. Pokrenite: php artisan migrate'
            );
        }

        $sections = $this->normalizeSectionsInput($manual['sections'] ?? []);

        $attrs = [
            'week_end' => $weekEnd->toDateString(),
            'rezime_nedelje' => $sections['mikro_dinamika'] ?? $manual['rezime_nedelje'] ?? null,
            'vreme_uslovi' => $sections['vreme_uslovi'] ?? $manual['vreme_uslovi'] ?? null,
            'odstupanja' => $sections['kasnjenja'] ?? $manual['odstupanja'] ?? null,
            'bznr_kvalitet' => $sections['bznr_kvalitet'] ?? $manual['bznr_kvalitet'] ?? null,
            'plan_naredne_nedelje' => $sections['radovi_naredne_dve_nedelje'] ?? $manual['plan_naredne_nedelje'] ?? null,
            'updated_by' => $userId,
        ];

        if (Schema::hasColumn('project_weekly_reports', 'sections')) {
            $attrs['sections'] = $sections !== [] ? $sections : null;
        }

        return ProjectWeeklyReport::updateOrCreate(
            [
                'project_id' => $project->id,
                'week_start' => $weekStart->toDateString(),
            ],
            $attrs
        );
    }

    public function recordDrivePath(ProjectWeeklyReport $report, string $path): void
    {
        $report->update(['drive_file_path' => $path]);
    }

    /**
     * @param  array<string, mixed>  $percentInput  request percent_overrides structure
     */
    public function savePercentOverrides(
        Project $project,
        Carbon $weekStart,
        Carbon $weekEnd,
        array $percentInput,
        ?int $userId
    ): ProjectWeeklyReport {
        if (! Schema::hasTable('project_weekly_reports')) {
            throw new \RuntimeException(
                'Tabela project_weekly_reports ne postoji. Pokrenite: php artisan migrate'
            );
        }

        if (! Schema::hasColumn('project_weekly_reports', 'percent_overrides')) {
            throw new \RuntimeException(
                'Kolona percent_overrides ne postoji. Pokrenite: php artisan migrate'
            );
        }

        $sanitized = app(ProjectWeeklyReportPercentTableService::class)
            ->sanitizeOverridesFromRequest($percentInput);

        $report = ProjectWeeklyReport::firstOrNew([
            'project_id' => $project->id,
            'week_start' => $weekStart->toDateString(),
        ]);
        $report->week_end = $weekEnd->toDateString();
        $report->percent_overrides = $sanitized !== [] ? $sanitized : null;
        $report->updated_by = $userId;
        $report->save();

        return $report;
    }

    /**
     * @return array<string, mixed>
     */
    public function buildHeader(Project $project, Carbon $weekStart, Carbon $weekEnd): array
    {
        $ugovor = UgovorInvestitor::query()
            ->where('project_id', $project->id)
            ->with('poslovniPartner')
            ->orderByDesc('id')
            ->first();

        $team = [];
        if (Schema::hasTable('communication_plans')) {
            $teamQuery = CommunicationPlan::query()
                ->where('project_id', $project->id);

            if (Schema::hasColumn('communication_plans', 'inactive')) {
                $teamQuery->where(function ($q) {
                    $q->where('inactive', false)->orWhereNull('inactive');
                });
            }

            $team = $teamQuery
                ->orderBy('name')
                ->get(['name', 'contributor_role', 'position', 'email', 'phone'])
                ->map(fn ($m) => [
                    'name' => $m->name,
                    'role' => trim(($m->contributor_role ?? '').' '.($m->position ?? '')),
                    'email' => $m->email,
                    'phone' => $m->phone,
                ])
                ->all();
        }

        $licnaKarta = Schema::hasTable('project_licna_kartas')
            ? ProjectLicnaKarta::query()->where('project_id', $project->id)->first()
            : null;

        return [
            'project_name' => $project->name,
            'zavodni_broj' => $project->zavodni_broj,
            'investitor' => $ugovor?->poslovniPartner?->naziv ?? $project->investitor,
            'projektant' => $project->projektant,
            'lokacija' => trim(implode(', ', array_filter([
                $project->grad,
                $project->adresa,
                $project->drzava,
            ]))),
            'general_contractor' => config('weekly-report.general_contractor'),
            'izvodjac' => $project->izvodjac_radova,
            'week_label' => $weekStart->format('d.m.Y').' – '.$weekEnd->format('d.m.Y'),
            'ugovor_vrednost' => $ugovor?->vrednost_ugovora,
            'ugovor_valuta' => $ugovor?->valuta ?? 'RSD',
            'ugovor_period' => ($ugovor?->pocetak?->format('d.m.Y') ?? '—').' – '.($ugovor?->kraj?->format('d.m.Y') ?? '—'),
            'team' => $team,
            'licna_karta_stanje_bzo' => $licnaKarta?->stanje_bzo,
            'licna_karta_kvalitet' => $licnaKarta?->stanje_kontrola_kvaliteta,
            'licna_karta_dinamika' => $licnaKarta?->stanje_dinamika_planirano_izvrseno,
            'docx_cover' => $this->buildDocxCoverFields($project, $weekStart, $weekEnd, $ugovor, $team),
        ];
    }

    /**
     * Polja za prvu stranu DOCX (obrazac DI.OB.49).
     *
     * @param  list<array<string, mixed>>  $team
     * @return array<string, mixed>
     */
    private function buildDocxCoverFields(
        Project $project,
        Carbon $weekStart,
        Carbon $weekEnd,
        ?UgovorInvestitor $ugovor,
        array $team
    ): array {
        $reportNumber = 1;
        if (Schema::hasTable('project_weekly_reports')) {
            $reportNumber = ProjectWeeklyReport::query()
                ->where('project_id', $project->id)
                ->whereDate('week_start', '<=', $weekEnd->toDateString())
                ->count();
        }

        $teamNames = array_values(array_filter(array_map(
            fn (array $m) => trim((string) ($m['name'] ?? '')),
            $team
        )));

        $gradiliste = trim(implode(', ', array_filter([
            $ugovor?->poslovniPartner?->naziv ?? $project->investitor,
            $project->adresa,
            $project->grad,
        ])));

        $ugovorPocetak = $ugovor?->pocetak;
        $ugovorKraj = $ugovor?->kraj;
        $brojUgovora = '—';
        if ($project->zavodni_broj) {
            $brojUgovora = $project->zavodni_broj;
            if ($ugovorPocetak) {
                $brojUgovora .= ' od dana '.$ugovorPocetak->format('d.m.Y').'g.';
            }
        }

        $ugovorniRok = '—';
        if ($ugovorPocetak && $ugovorKraj) {
            $ugovorniRok = 'od '.$ugovorPocetak->format('d.m.Y').'. do '.$ugovorKraj->format('d.m.Y').'.';
            $ext = trim((string) config('weekly-report.ugovor_rok_extension_note', ''));
            if ($ext !== '') {
                $ugovorniRok .= $ext;
            }
        }

        $ugovorneObaveze = trim((string) ($ugovor?->obaveza_izvodjaca ?? ''));
        if ($ugovorneObaveze === '') {
            $ugovorneObaveze = trim((string) ($ugovor?->predmet_ugovora ?? ''));
        }

        return [
            'form_oznaka' => config('weekly-report.form_oznaka', 'DI.OB.49'),
            'form_verzija' => config('weekly-report.form_verzija', 'A01'),
            'form_datum' => Carbon::now()->format('d.m.Y'),
            'report_number' => $reportNumber,
            'gradiliste' => $gradiliste !== '' ? $gradiliste : ($project->name ?? '—'),
            'report_date' => $weekEnd->format('d.m.Y').'.',
            'week_number' => $weekEnd->isoWeek(),
            'mesto' => $project->grad ?? '—',
            'predmet_izvestaja' => config('weekly-report.predmet_izvestaja', 'Uvid u tok izvođenja radova'),
            'izvestaj_pripremio' => config('weekly-report.izvestaj_pripremio', 'SC Tim gradilišta'),
            'broj_ugovora' => $brojUgovora,
            'ugovorni_rok' => $ugovorniRok,
            'ugovorne_obaveze' => $ugovorneObaveze !== '' ? $ugovorneObaveze : '—',
            'team_members_line' => $teamNames !== [] ? implode(', ', $teamNames) : '—',
            'koordinator' => $this->findTeamMemberByPosition($team, ['Koordinator projekta']) ?? '—',
            'rukovodilac_radova' => $this->findTeamMemberByPosition($team, [
                'Rukovodilac radova na gradilištu AG',
                'Rukovodilac radova na gradilistu AG',
                'Rukovodilac radova na gradilištu',
                'Rukovodilac radova na gradilistu',
            ]) ?? '—',
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $team
     * @param  string|list<string>  $positions
     */
    private function findTeamMemberByPosition(array $team, string|array $positions): ?string
    {
        $needles = is_array($positions) ? $positions : [$positions];
        foreach ($team as $member) {
            $pos = trim((string) ($member['position'] ?? ''));
            foreach ($needles as $needle) {
                if ($pos !== '' && strcasecmp($pos, $needle) === 0) {
                    return trim((string) ($member['name'] ?? '')) ?: null;
                }
            }
        }

        return null;
    }

    private function loadSavedReport(Project $project, Carbon $weekStart): ?ProjectWeeklyReport
    {
        if (! Schema::hasTable('project_weekly_reports')) {
            return null;
        }

        return ProjectWeeklyReport::query()
            ->where('project_id', $project->id)
            ->whereDate('week_start', $weekStart->toDateString())
            ->first();
    }

    /**
     * @return array<string, string|null>
     */
    private function manualFieldsFromReport(?ProjectWeeklyReport $report): array
    {
        $legacy = [
            'rezime_nedelje' => $report?->rezime_nedelje,
            'vreme_uslovi' => $report?->vreme_uslovi,
            'odstupanja' => $report?->odstupanja,
            'bznr_kvalitet' => $report?->bznr_kvalitet,
            'plan_naredne_nedelje' => $report?->plan_naredne_nedelje,
        ];

        $sections = Schema::hasColumn('project_weekly_reports', 'sections') && is_array($report?->sections)
            ? $report->sections
            : [];

        foreach (config('weekly-report.section_fields', []) as $key => $meta) {
            if (! empty($sections[$key]) || empty($meta['legacy'])) {
                continue;
            }
            $legacyKey = $meta['legacy'];
            if (isset($legacy[$legacyKey]) && trim((string) $legacy[$legacyKey]) !== '') {
                $sections[$key] = $legacy[$legacyKey];
            }
        }

        return array_merge($legacy, ['sections' => $sections]);
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, string|null>
     */
    private function normalizeSectionsInput(array $input): array
    {
        $out = [];
        foreach (array_keys(config('weekly-report.section_fields', [])) as $key) {
            if (! array_key_exists($key, $input)) {
                continue;
            }
            $val = is_string($input[$key]) ? trim($input[$key]) : null;
            $out[$key] = $val !== '' ? $val : null;
        }

        return $out;
    }

    /**
     * Auto-popuni sekcije iz dinamike (samo ako korisnik nije već uneo tekst).
     *
     * @param  array<string, string|null>  $existing
     * @param  list<string>  $statusFilter
     * @param  list<string>  $labelFilter
     * @return array<string, string|null>
     */
    private function applySuggestedSections(
        array $existing,
        Project $project,
        int $verzija,
        Carbon $weekStart,
        Carbon $weekEnd,
        array $statusFilter,
        array $labelFilter
    ): array {
        $existing = $this->normalizeSectionsInput($existing);

        $suggested = [];

        if ($verzija > 0) {
            // Učitavamo stavke za tekuću nedelju (već filtrirano u build-u, ali ovde držimo izolovano)
            $weekRows = $this->fetchDinamikaForWeek(
                $project,
                $verzija,
                $weekStart,
                $weekEnd,
                'either',
                $statusFilter,
                $labelFilter
            )['rows'];

            // Plan za naredne dve nedelje (plan IR)
            $nextStart = $weekEnd->copy()->addDay()->startOfDay();
            $nextEnd = $weekEnd->copy()->addDays(14)->endOfDay();
            $nextRows = $this->fetchDinamikaForWeek(
                $project,
                $verzija,
                $nextStart,
                $nextEnd,
                'plan',
                $statusFilter,
                $labelFilter
            )['rows'];

            $suggested = array_merge($suggested, $this->suggestSectionsFromDinamika($weekRows, $nextRows));
        }

        // Dopunske ponude iz Komunikacije (mail evidencija), nezavisno od verzije dinamike.
        $suggested = array_merge($suggested, [
            'dodatne_ponude' => $this->suggestDodatnePonudeFromCommunication($project, $weekEnd),
            'status_nabavke' => $this->suggestStatusNabavkeFromMs($project, $weekEnd),
        ]);

        foreach ($suggested as $key => $text) {
            if (! array_key_exists($key, $existing) || trim((string) $existing[$key]) === '') {
                $existing[$key] = $text;
            }
        }

        return $existing;
    }

    /**
     * @param  list<array<string, mixed>>  $weekRows
     * @param  list<array<string, mixed>>  $nextRows
     * @return array<string, string>
     */
    private function suggestSectionsFromDinamika(array $weekRows, array $nextRows): array
    {
        return array_filter([
            'mikro_dinamika' => $this->suggestMikroDinamika($weekRows),
            'ag_radovi' => $this->suggestOpsByCategory($weekRows, 'ag'),
            'tt_vik_instalacije' => $this->suggestOpsByCategory($weekRows, 'tt_vik'),
            'ee_instalacije' => $this->suggestOpsByCategory($weekRows, 'ee'),
            'radovi_naredne_dve_nedelje' => $this->suggestNextTwoWeeksPlan($nextRows),
            'radovi_kriticni_put' => $this->suggestCriticalPath($weekRows),
        ], fn ($v) => is_string($v) && trim($v) !== '');
    }

    /**
     * Kratak rezime po vrstama/grupama radova.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function suggestMikroDinamika(array $rows): string
    {
        $items = [];
        foreach ($rows as $r) {
            $st = (string) ($r['status_aktivnosti'] ?? 'planirano');
            if (! in_array($st, ['u_toku', 'zavrseno'], true)) {
                continue;
            }
            $name = trim((string) ($r['vrsta'] ?? '')) ?: trim((string) ($r['grupa'] ?? ''));
            if ($name === '') {
                continue;
            }
            $items[$name] = true;
        }

        $list = array_keys($items);
        sort($list);
        $list = array_slice($list, 0, 10);

        if ($list === []) {
            return '';
        }

        return 'Tokom izveštajnog perioda izvođeni su: '.implode(', ', $list).'.';
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function suggestOpsByCategory(array $rows, string $category): string
    {
        $picked = $this->filterRowsByCategory($rows, $category);
        if ($picked === []) {
            return '';
        }

        $groups = [];
        foreach ($picked as $r) {
            $bucket = trim((string) ($r['lokacija'] ?? '')) ?: trim((string) ($r['pozicija'] ?? '')) ?: 'Ostalo';
            $text = trim((string) ($r['opis_radova'] ?? ''));
            if ($text === '') {
                continue;
            }
            $groups[$bucket][] = $text;
        }

        if ($groups === []) {
            return '';
        }

        ksort($groups);
        $out = [];
        foreach ($groups as $bucket => $lines) {
            $out[] = $bucket;
            $unique = [];
            foreach ($lines as $l) {
                $unique[$l] = true;
            }
            $lines = array_keys($unique);
            $lines = array_slice($lines, 0, 12);
            foreach ($lines as $l) {
                $out[] = '- '.$l;
            }
            $out[] = '';
        }

        return rtrim(implode("\n", $out));
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function filterRowsByCategory(array $rows, string $category): array
    {
        $needles = match ($category) {
            'ee' => ['ee', 'elekt', 'struj', 'rasvet', 'sks', 'ups', 'grom', 'kab'],
            'tt_vik' => ['vik', 'tt', 'hvac', 'vent', 'vav', 'spiro', 'fc', 'fancoil', 'voda', 'kanal', 'podstan'],
            'ag' => ['ag', 'arh', 'fasad', 'gk', 'mol', 'keram', 'pod', 'mikrocement', 'beton', 'ytong', 'zid', 'plafon'],
            default => [],
        };

        if ($needles === []) {
            return [];
        }

        $out = [];
        foreach ($rows as $r) {
            $hay = strtolower(trim(implode(' ', array_filter([
                (string) ($r['grupa'] ?? ''),
                (string) ($r['vrsta'] ?? ''),
                (string) ($r['pozicija'] ?? ''),
                (string) ($r['lokacija'] ?? ''),
                (string) ($r['opis_radova'] ?? ''),
                (string) ($r['napomene'] ?? ''),
            ]))));

            if ($hay === '') {
                continue;
            }

            foreach ($needles as $n) {
                if (str_contains($hay, $n)) {
                    $out[] = $r;
                    break;
                }
            }
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     */
    private function suggestNextTwoWeeksPlan(array $rows): string
    {
        if ($rows === []) {
            return '';
        }

        $out = [];
        foreach ($rows as $r) {
            $st = (string) ($r['status_aktivnosti'] ?? 'planirano');
            if ($st === 'odlozeno') {
                continue;
            }
            $text = trim((string) ($r['opis_radova'] ?? ''));
            if ($text === '') {
                continue;
            }
            $loc = trim((string) ($r['lokacija'] ?? '')) ?: trim((string) ($r['pozicija'] ?? ''));
            $prefix = $loc !== '' ? $loc.': ' : '';
            $out[$prefix.$text] = true;
        }

        $lines = array_keys($out);
        $lines = array_slice($lines, 0, 20);

        if ($lines === []) {
            return '';
        }

        return implode("\n", array_map(fn ($l) => '- '.$l, $lines));
    }

    /**
     * RADOVI NA KRITIČNOM PUTU = stavke sa labelom "kriticna".
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function suggestCriticalPath(array $rows): string
    {
        $out = [];
        foreach ($rows as $r) {
            if (($r['label'] ?? null) !== 'kriticna') {
                continue;
            }

            $text = trim((string) ($r['opis_radova'] ?? ''));
            if ($text === '') {
                continue;
            }

            $loc = trim((string) ($r['lokacija'] ?? '')) ?: trim((string) ($r['pozicija'] ?? ''));
            $prefix = $loc !== '' ? $loc.': ' : '';
            $out[$prefix.$text] = true;
        }

        $lines = array_keys($out);
        $lines = array_slice($lines, 0, 25);

        if ($lines === []) {
            return '';
        }

        return implode("\n", array_map(fn ($l) => '- '.$l, $lines));
    }

    private function suggestDodatnePonudeFromCommunication(Project $project, Carbon $asOf): string
    {
        if (! Schema::hasTable('project_comm_mail_dopunske_ponude')) {
            return '';
        }

        $msgs = ProjectCommMailDopunskePonude::query()
            ->where('project_id', $project->id)
            ->where('created_at', '<=', $asOf->copy()->endOfDay())
            ->latest('created_at')
            ->limit(200)
            ->get(['id', 'status', 'subject', 'meta', 'created_at']);

        if ($msgs->isEmpty()) {
            return '';
        }

        // Uzimamo poslednji status po dinamičkoj stavci (ako postoji veza).
        $latestByDinId = [];
        $allDinIds = [];
        foreach ($msgs as $m) {
            $meta = is_array($m->meta) ? $m->meta : [];
            $dinIds = $meta['dinamika_ids'] ?? [];
            if (! is_array($dinIds)) {
                $dinIds = [];
            }
            foreach ($dinIds as $id) {
                $id = (int) $id;
                if ($id <= 0) {
                    continue;
                }
                if (! isset($latestByDinId[$id])) {
                    $latestByDinId[$id] = [
                        'status' => (string) ($m->status ?? 'poslato'),
                        'created_at' => $m->created_at?->toDateString(),
                        'subject' => (string) ($m->subject ?? ''),
                    ];
                }
                $allDinIds[$id] = true;
            }
        }

        $dinIds = array_keys($allDinIds);
        if ($dinIds === []) {
            // Fallback: ako nema vezanih stavki, bar prikaži subject-e poslednjih poruka
            $lines = $msgs
                ->take(20)
                ->map(function ($m) {
                    $st = $this->commStatusLabel((string) ($m->status ?? 'poslato'));
                    $subj = trim((string) ($m->subject ?? ''));
                    $subj = $subj !== '' ? $subj : 'Dopunska ponuda';
                    return '- '.$subj.' — '.$st;
                })
                ->all();

            return implode("\n", $lines);
        }

        $stavke = DinamikaIzvodjenja::query()
            ->where('project_id', $project->id)
            ->whereIn('id', $dinIds)
            ->get(['id', 'sifra_ugovaranja', 'opis_radova']);

        $byId = [];
        foreach ($stavke as $s) {
            $byId[(int) $s->id] = [
                'sifra' => trim((string) ($s->sifra_ugovaranja ?? '')),
                'opis' => trim((string) ($s->opis_radova ?? '')),
            ];
        }

        $lines = [];
        foreach ($dinIds as $id) {
            $meta = $latestByDinId[$id] ?? null;
            if ($meta === null) {
                continue;
            }
            $stLabel = $this->commStatusLabel((string) ($meta['status'] ?? 'poslato'));
            $sifra = trim((string) ($byId[$id]['sifra'] ?? ''));
            $opis = trim((string) ($byId[$id]['opis'] ?? ''));

            $label = $sifra !== '' ? $sifra : ('Stavka #'.$id);
            $desc = $opis !== '' ? Str::limit($opis, 160) : ($meta['subject'] ?? '');
            $desc = trim((string) $desc);
            $line = $label;
            if ($desc !== '') {
                $line .= ' — '.$desc;
            }
            $line .= ' — '.$stLabel;
            $lines[] = $line;
        }

        sort($lines);
        $lines = array_slice($lines, 0, 50);

        return implode("\n", $lines);
    }

    private function commStatusLabel(string $status): string
    {
        return match ($status) {
            'potvrdjeno' => 'odobreno',
            'u_toku' => 'dostavljeno',
            'poslato' => 'poslato',
            default => $status,
        };
    }

    /**
     * STATUS NABAVKE MATERIJALA: izvuci podneske materijala (MS) iz Komunikacije i grupiši po procedurama.
     * Popunjava se kao tekstualni "registar" (po grupi: AG/TS/EE/TT/VIK).
     */
    private function suggestStatusNabavkeFromMs(Project $project, Carbon $asOf): string
    {
        if (! Schema::hasTable('project_comm_mail_ms')) {
            return '';
        }

        $msgs = ProjectCommMailMs::query()
            ->where('project_id', $project->id)
            ->where('created_at', '<=', $asOf->copy()->endOfDay())
            ->latest('created_at')
            ->with('attachments')
            ->limit(200)
            ->get(['id', 'subject', 'body', 'status', 'meta', 'created_at']);

        if ($msgs->isEmpty()) {
            return '';
        }

        $buckets = [
            'AG' => [],
            'TS' => [],
            'EE' => [],
            'TT' => [],
            'VIK' => [],
            'OSTALO' => [],
        ];

        foreach ($msgs as $m) {
            $meta = is_array($m->meta) ? $m->meta : [];
            $explicit = strtoupper(trim((string) ($meta['ms_group'] ?? '')));
            $group = in_array($explicit, ['AG', 'TS', 'EE', 'TT', 'VIK'], true)
                ? $explicit
                : $this->msProcedureGroup((string) ($m->subject ?? ''), (string) ($m->body ?? ''), $m->attachments?->pluck('original_name')->all() ?? []);

            $date = $m->created_at ? $m->created_at->format('d.m.Y') : '';
            $status = $this->commStatusLabel((string) ($m->status ?? 'poslato'));
            $subj = trim((string) ($m->subject ?? ''));
            $subj = $subj !== '' ? $subj : 'MS';
            $subj = Str::limit($subj, 180);

            $line = trim(implode(' — ', array_filter([
                $date !== '' ? $date : null,
                $subj,
                $status !== '' ? $status : null,
            ])));

            $buckets[$group][] = $line;
        }

        foreach ($buckets as $k => $lines) {
            $lines = array_values(array_unique(array_filter($lines)));
            $lines = array_slice($lines, 0, 30);
            $buckets[$k] = $lines;
        }

        // Format: po procedurama (kao u konfiguraciji Prilog 2), sa listom ispod.
        $out = [];
        $order = [
            'AG' => 'Prilog 2. -Registar podneska materijala-AG radovi',
            'TS' => 'Prilog 2. -Registar podneska materijala-TS instalacije',
            'EE' => 'Prilog 2. -Registar podneska materijala-EE instalacije',
            'TT' => 'Prilog 2. -Registar podneska materijala-TT instalacije',
            'VIK' => 'Prilog 2. -Registar podneska materijala-VIK instalacije',
        ];

        $hasAny = false;
        foreach ($order as $key => $heading) {
            $lines = $buckets[$key] ?? [];
            if ($lines === []) {
                continue;
            }
            $hasAny = true;
            $out[] = $heading;
            foreach ($lines as $l) {
                $out[] = '- '.$l;
            }
            $out[] = '';
        }

        if (! $hasAny) {
            // fallback: ako ništa nije klasifikovano, pokaži ostalo (poslednjih 20)
            $lines = array_slice($buckets['OSTALO'] ?? [], 0, 20);
            if ($lines === []) {
                return '';
            }
            $out[] = 'Prilog 2. -Registar podneska materijala';
            foreach ($lines as $l) {
                $out[] = '- '.$l;
            }
        }

        return rtrim(implode("\n", $out));
    }

    /**
     * @param  list<string>  $attachmentNames
     * @return 'AG'|'TS'|'EE'|'TT'|'VIK'|'OSTALO'
     */
    private function msProcedureGroup(string $subject, string $body, array $attachmentNames): string
    {
        $hay = strtolower(trim(implode(' ', array_filter([
            $subject,
            $body,
            implode(' ', $attachmentNames),
        ]))));

        if ($hay === '') {
            return 'OSTALO';
        }

        $has = fn (array $needles) => (bool) array_filter($needles, fn ($n) => $n !== '' && str_contains($hay, $n));

        // VIK (vodovod/kanalizacija) – najpre da ne upadne u TS/TT
        if ($has(['vik', 'vodov', 'kanal', 'fekal', 'kisn', 'geber', 'dyson', 'sanitar', 'sliv', 'odvod', 'cev'])) {
            return 'VIK';
        }

        // EE
        if ($has(['ee', 'elekt', 'rasvet', 'kabl', 'sks', 'ups', 'grom', 'razvod', 'ro ', 'gro', 'cctv', 'access', 'dojava', 'bms'])) {
            return 'EE';
        }

        // TS (HVAC/termotehnika)
        if ($has(['hvac', 'vent', 'vav', 'spiro', 'fc', 'fancoil', 'chiller', 'topl', 'hladn', 'podstan', 'klima', 'termoteh'])) {
            return 'TS';
        }

        // TT (telekom / niskonaponske / IT – fallback)
        if ($has(['tt', 'telekom', 'it ', 'data', 'internet', 'wifi', 'lan', 'patch', 'rack', 'server', 'interfon', 'ozvuc', 'protivproval'])) {
            return 'TT';
        }

        // AG
        if ($has(['ag', 'arh', 'fasad', 'gk', 'knauf', 'mol', 'keram', 'pod', 'mikrocement', 'zid', 'plafon', 'stolar', 'brav'])) {
            return 'AG';
        }

        return 'OSTALO';
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, list<array<string, mixed>>>
     */
    public function groupRowsByGrupa(array $rows): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $key = trim((string) ($row['grupa'] ?? '')) ?: 'Bez grupe radova';
            $groups[$key][] = $row;
        }
        ksort($groups);

        return $groups;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, list<array<string, mixed>>>
     */
    public function groupRowsByStatus(array $rows): array
    {
        $order = array_keys(self::STATUS_OPTIONS);
        $groups = [];
        foreach ($rows as $row) {
            $st = (string) ($row['status_aktivnosti'] ?? 'planirano');
            $label = self::STATUS_OPTIONS[$st] ?? $st;
            $groups[$label][] = $row;
        }
        $sorted = [];
        foreach ($order as $key) {
            $label = self::STATUS_OPTIONS[$key];
            if (! empty($groups[$label])) {
                $sorted[$label] = $groups[$label];
            }
        }
        foreach ($groups as $label => $items) {
            if (! isset($sorted[$label])) {
                $sorted[$label] = $items;
            }
        }

        return $sorted;
    }

    /**
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolveWeekRange(array $filters): array
    {
        if (! empty($filters['week_start']) && ! empty($filters['week_end'])) {
            return [
                Carbon::parse($filters['week_start'])->startOfDay(),
                Carbon::parse($filters['week_end'])->endOfDay(),
            ];
        }

        $ref = ! empty($filters['week']) ? Carbon::parse($filters['week']) : Carbon::now();

        return [
            $ref->copy()->startOfWeek(Carbon::MONDAY)->startOfDay(),
            $ref->copy()->endOfWeek(Carbon::SUNDAY)->endOfDay(),
        ];
    }

    public function resolvePreferredVersion(Project $project): int
    {
        $confirmed = DinamikaIzvodjenja::query()
            ->where('project_id', $project->id)
            ->where('status_verzije', 'confirmed')
            ->max('verzija_br');

        if ($confirmed) {
            return (int) $confirmed;
        }

        return (int) (DinamikaIzvodjenja::query()
            ->where('project_id', $project->id)
            ->max('verzija_br') ?? 0);
    }

    /**
     * @return list<int>
     */
    public function availableVersions(Project $project): array
    {
        return DinamikaIzvodjenja::query()
            ->where('project_id', $project->id)
            ->orderByDesc('verzija_br')
            ->pluck('verzija_br')
            ->unique()
            ->values()
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    /**
     * @param  list<string>  $statusFilter
     * @param  list<string>  $labelFilter
     * @return array{rows: list<array<string, mixed>>, total_before_date: int}
     */
    private function fetchDinamikaForWeek(
        Project $project,
        int $verzija,
        Carbon $weekStart,
        Carbon $weekEnd,
        string $dateMode,
        array $statusFilter,
        array $labelFilter
    ): array {
        if ($verzija <= 0) {
            return ['rows' => [], 'total_before_date' => 0];
        }

        $query = DinamikaIzvodjenja::query()
            ->where('project_id', $project->id)
            ->where('verzija_br', $verzija)
            ->where('opis_radova', 'not like', '(privremena stavka%')
            ->with([
                'grupaRadova',
                'vrstaRadova',
                'pozicijaRadova',
                'podpozicijaRadova',
                'planUgovaranja.poslovniPartner',
            ]);

        if ($statusFilter !== []) {
            $query->where(function ($q) use ($statusFilter) {
                $q->whereIn('status_aktivnosti', $statusFilter);
                if (in_array('planirano', $statusFilter, true)) {
                    $q->orWhereNull('status_aktivnosti')->orWhere('status_aktivnosti', '');
                }
            });
        }

        if ($labelFilter !== []) {
            $query->where(function ($q) use ($labelFilter) {
                foreach ($labelFilter as $label) {
                    if ($label === '_normal') {
                        $q->orWhere(function ($q2) {
                            $q2->whereNull('label')->orWhere('label', '');
                        });
                    } else {
                        $q->orWhere('label', $label);
                    }
                }
            });
        }

        $beforeDate = (clone $query)->count();

        $rows = $query->get()
            ->filter(fn (DinamikaIzvodjenja $s) => $this->stavkaOverlapsWeek($s, $weekStart, $weekEnd, $dateMode))
            ->sort(function (DinamikaIzvodjenja $a, DinamikaIzvodjenja $b) {
                $byLabel = $this->labelSortKey($a->label) <=> $this->labelSortKey($b->label);
                if ($byLabel !== 0) {
                    return $byLabel;
                }

                return ($a->pocetak_ir?->timestamp ?? PHP_INT_MAX) <=> ($b->pocetak_ir?->timestamp ?? PHP_INT_MAX);
            })
            ->values()
            ->map(fn (DinamikaIzvodjenja $s) => $this->mapStavkaRow($s, $weekStart, $weekEnd, $dateMode))
            ->all();

        return [
            'rows' => $rows,
            'total_before_date' => $beforeDate,
        ];
    }

    private function labelSortKey(?string $label): int
    {
        return match ($label) {
            'stop' => 0,
            'kriticna' => 1,
            default => 2,
        };
    }

    private function stavkaOverlapsWeek(
        DinamikaIzvodjenja $s,
        Carbon $weekStart,
        Carbon $weekEnd,
        string $dateMode
    ): bool {
        if ($dateMode === 'plan' || $dateMode === 'either') {
            if ($this->dateRangeOverlaps($s->pocetak_ir, $s->kraj_ir, $weekStart, $weekEnd)) {
                return true;
            }
        }
        if ($dateMode === 'real' || $dateMode === 'either') {
            if ($this->dateRangeOverlaps($s->realni_pocetak, $s->realni_kraj, $weekStart, $weekEnd)) {
                return true;
            }
        }

        return false;
    }

    private function dateRangeOverlaps(
        mixed $rangeStart,
        mixed $rangeEnd,
        Carbon $weekStart,
        Carbon $weekEnd
    ): bool {
        if (! $rangeStart && ! $rangeEnd) {
            return false;
        }

        $start = $rangeStart ? Carbon::parse($rangeStart)->startOfDay() : Carbon::parse($rangeEnd)->startOfDay();
        $end = $rangeEnd ? Carbon::parse($rangeEnd)->endOfDay() : Carbon::parse($rangeStart)->endOfDay();

        if ($end->lt($start)) {
            [$start, $end] = [$end, $start];
        }

        return $start->lte($weekEnd) && $end->gte($weekStart);
    }

    /**
     * @return array<string, mixed>
     */
    private function mapStavkaRow(
        DinamikaIzvodjenja $s,
        Carbon $weekStart,
        Carbon $weekEnd,
        string $dateMode
    ): array {
        $planOverlap = $this->dateRangeOverlaps($s->pocetak_ir, $s->kraj_ir, $weekStart, $weekEnd);
        $realOverlap = $this->dateRangeOverlaps($s->realni_pocetak, $s->realni_kraj, $weekStart, $weekEnd);

        return [
            'id' => $s->id,
            'sifra' => $s->sifra,
            'sifra_ugovaranja' => $s->sifra_ugovaranja,
            'opis_radova' => $s->opis_radova,
            'status_aktivnosti' => $s->status_aktivnosti ?: 'planirano',
            'label' => $s->label,
            'label_display' => self::LABEL_OPTIONS[$s->label ?? ''] ?? '—',
            'grupa' => $s->grupaRadova ? trim($s->grupaRadova->sifra.' '.$s->grupaRadova->naziv) : null,
            'grupa_key' => $s->grupaRadova ? trim($s->grupaRadova->sifra.' '.$s->grupaRadova->naziv) : 'Bez grupe radova',
            'vrsta' => $s->vrstaRadova ? trim($s->vrstaRadova->sifra.' '.$s->vrstaRadova->naziv) : null,
            'pozicija' => $s->pozicijaRadova ? trim($s->pozicijaRadova->sifra.' '.$s->pozicijaRadova->naziv) : null,
            'kooperant' => $s->planUgovaranja?->kooperant
                ?? $s->planUgovaranja?->poslovniPartner?->naziv,
            'pocetak_ir' => $s->pocetak_ir?->format('d.m.Y'),
            'kraj_ir' => $s->kraj_ir?->format('d.m.Y'),
            'realni_pocetak' => $s->realni_pocetak?->format('d.m.Y'),
            'realni_kraj' => $s->realni_kraj?->format('d.m.Y'),
            'planirana_vrednost' => $s->planirana_vrednost_radova !== null
                ? (float) $s->planirana_vrednost_radova
                : null,
            'napomene' => $s->napomene,
            'lokacija' => $s->lokacija_na_objektu_opis,
            'in_week_by' => array_values(array_filter([
                $planOverlap ? 'plan' : null,
                $realOverlap ? 'real' : null,
            ])),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function summarizeDinamika(array $rows): array
    {
        $byStatus = [];
        $byLabel = [];

        foreach ($rows as $row) {
            $st = (string) ($row['status_aktivnosti'] ?? 'planirano');
            $byStatus[$st] = ($byStatus[$st] ?? 0) + 1;

            $lb = (string) ($row['label'] ?? '');
            $key = $lb !== '' ? $lb : '_normal';
            $byLabel[$key] = ($byLabel[$key] ?? 0) + 1;
        }

        return [
            'total' => count($rows),
            'by_status' => $byStatus,
            'by_label' => $byLabel,
            'critical_count' => ($byLabel['kriticna'] ?? 0) + ($byLabel['stop'] ?? 0),
        ];
    }

    /**
     * @param  mixed  $input
     * @return list<string>
     */
    private function sanitizeStatusFilter($input): array
    {
        $items = is_array($input) ? $input : [];
        $allowed = array_keys(self::STATUS_OPTIONS);

        return array_values(array_intersect($items, $allowed));
    }

    /**
     * @param  mixed  $input
     * @return list<string>
     */
    private function sanitizeLabelFilter($input): array
    {
        $items = is_array($input) ? $input : [];
        $allowed = array_keys(self::LABEL_OPTIONS);

        return array_values(array_intersect($items, $allowed));
    }
}
