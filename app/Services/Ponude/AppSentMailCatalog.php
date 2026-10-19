<?php

namespace App\Services\Ponude;

use App\Models\ListaPonuda;
use App\Models\Project;
use App\Models\ProjectCommMailDopisi;
use App\Models\ProjectCommMailDopunskePonude;
use App\Models\ProjectCommMailMs;
use App\Models\ProjectCommMailMts;
use App\Models\ProjectCommMailObavestenja;
use App\Models\ProjectCommMailRfc;
use App\Models\ProjectCommMailRfi;
use App\Models\ProjectCommMailTd;
use App\Models\ProjectCommMailTrm;
use App\Models\Tender;
use Illuminate\Support\Facades\Schema;

/**
 * Predmeti mejlova poslatih iz aplikacije, da se odgovor veže na upit ili komunikaciju.
 */
class AppSentMailCatalog
{
    /** @var array<string, array{kind:string,subject:string,about:string,sent_at:int}>|null */
    private ?array $index = null;

    /**
     * @return array{kind:string,subject:string,about:string}|null
     */
    public function match(string $originalSubject): ?array
    {
        $key = self::normalize($originalSubject);
        if (! self::canMatch($key)) {
            return null;
        }

        $hit = $this->index()[$key] ?? null;
        if ($hit === null) {
            return null;
        }

        return [
            'kind' => $hit['kind'],
            'subject' => $hit['subject'],
            'about' => $hit['about'],
        ];
    }

    public static function normalize(string $subject): string
    {
        $subject = trim($subject);
        while (preg_match('/^(re|odg|odgovor|aw|sv|fw|fwd)\s*:\s*/iu', $subject)) {
            $subject = trim((string) preg_replace('/^(re|odg|odgovor|aw|sv|fw|fwd)\s*:\s*/iu', '', $subject, 1));
        }
        $subject = mb_strtolower($subject);
        $subject = preg_replace('/\s+/u', ' ', $subject) ?? $subject;

        return trim($subject);
    }

    public static function canMatch(string $subject): bool
    {
        $key = self::normalize($subject);

        return $key !== '' && $key !== '(bez predmeta)' && mb_strlen($key) >= 6;
    }

    /**
     * Predmeti poslati iz komunikacije i liste upita, za pretragu inboxa.
     *
     * @return list<string>
     */
    public function subjects(): array
    {
        $subjects = [];
        foreach ($this->index() as $row) {
            $subject = trim((string) ($row['subject'] ?? ''));
            if (! self::canMatch($subject)) {
                continue;
            }
            $subjects[$subject] = true;
        }

        return array_keys($subjects);
    }

    /**
     * @return array<string, array{kind:string,subject:string,about:string,sent_at:int}>
     */
    private function index(): array
    {
        if ($this->index !== null) {
            return $this->index;
        }

        $since = now()->subDays(180);
        $rows = [];

        if (Schema::hasTable('lista_ponudas')) {
            try {
                ListaPonuda::query()
                    ->whereNotNull('email_sent_at')
                    ->where('email_sent_at', '>=', $since)
                    ->whereNotNull('email_subject')
                    ->where('email_subject', '!=', '')
                    ->get(['id', 'email_subject', 'email_sent_at', 'project_id', 'tender_id', 'poslovni_partner_name', 'naziv_ponudjaca'])
                    ->each(function (ListaPonuda $upit) use (&$rows) {
                        $rows[] = [
                            'kind' => 'upit',
                            'subject' => trim((string) $upit->email_subject),
                            'sent_at' => $upit->email_sent_at?->getTimestamp() ?? 0,
                            'project_id' => (int) ($upit->project_id ?? 0),
                            'tender_id' => (int) ($upit->tender_id ?? 0),
                            'partner' => trim((string) ($upit->poslovni_partner_name ?: $upit->naziv_ponudjaca)),
                            'list' => '',
                        ];
                    });
            } catch (\Throwable) {
                // Kolona ili tabela nije spremna za ovaj pregled.
            }
        }

        foreach ($this->communicationModels() as $list => $class) {
            $table = (new $class)->getTable();
            if (! Schema::hasTable($table)) {
                continue;
            }
            try {
                $class::query()
                    ->where('created_at', '>=', $since)
                    ->whereNotNull('subject')
                    ->where('subject', '!=', '')
                    ->get(['id', 'project_id', 'subject', 'created_at'])
                    ->each(function ($mail) use (&$rows, $list) {
                        $rows[] = [
                            'kind' => 'komunikacija',
                            'subject' => trim((string) $mail->subject),
                            'sent_at' => $mail->created_at?->getTimestamp() ?? 0,
                            'project_id' => (int) ($mail->project_id ?? 0),
                            'tender_id' => 0,
                            'partner' => '',
                            'list' => $list,
                        ];
                    });
            } catch (\Throwable) {
                continue;
            }
        }

        $projectIds = [];
        $tenderIds = [];
        foreach ($rows as $row) {
            if ($row['project_id'] > 0) {
                $projectIds[$row['project_id']] = true;
            }
            if ($row['tender_id'] > 0) {
                $tenderIds[$row['tender_id']] = true;
            }
        }
        $projects = $projectIds === [] || ! Schema::hasTable('projects')
            ? collect()
            : Project::query()->whereIn('id', array_keys($projectIds))->pluck('name', 'id');
        $tenders = $tenderIds === [] || ! Schema::hasTable('tenders')
            ? collect()
            : Tender::query()->whereIn('id', array_keys($tenderIds))->pluck('name', 'id');

        $index = [];
        foreach ($rows as $row) {
            $key = self::normalize($row['subject']);
            if ($key === '') {
                continue;
            }
            $project = $row['project_id'] > 0 ? trim((string) ($projects[$row['project_id']] ?? '')) : '';
            $tender = $row['tender_id'] > 0 ? trim((string) ($tenders[$row['tender_id']] ?? '')) : '';
            $about = $row['kind'] === 'upit'
                ? self::upitAbout($row['subject'], $row['partner'], $project !== '' ? $project : $tender)
                : self::komunikacijaAbout($row['list'], $row['subject'], $project);
            $candidate = [
                'kind' => $row['kind'],
                'subject' => $row['subject'],
                'about' => $about,
                'sent_at' => $row['sent_at'],
            ];
            if (! isset($index[$key]) || $candidate['sent_at'] >= $index[$key]['sent_at']) {
                $index[$key] = $candidate;
            }
        }

        return $this->index = $index;
    }

    /**
     * @return array<string, class-string>
     */
    private function communicationModels(): array
    {
        return [
            'RFI' => ProjectCommMailRfi::class,
            'RFC' => ProjectCommMailRfc::class,
            'MS' => ProjectCommMailMs::class,
            'MTS' => ProjectCommMailMts::class,
            'TRM' => ProjectCommMailTrm::class,
            'Obaveštenje' => ProjectCommMailObavestenja::class,
            'Dopis' => ProjectCommMailDopisi::class,
            'TD' => ProjectCommMailTd::class,
            'Dopunska ponuda' => ProjectCommMailDopunskePonude::class,
        ];
    }

    public static function upitAbout(string $subject, string $partner, string $place): string
    {
        $about = 'upit „'.$subject.'”';
        if ($partner !== '') {
            $about .= ' za '.$partner;
        }
        if ($place !== '') {
            $about .= ', '.$place;
        }

        return $about;
    }

    public static function komunikacijaAbout(string $list, string $subject, string $project): string
    {
        $about = ($list !== '' ? $list.' ' : '').'„'.$subject.'” u komunikaciji';
        if ($project !== '') {
            $about .= ' projekta '.$project;
        }

        return trim($about);
    }
}
