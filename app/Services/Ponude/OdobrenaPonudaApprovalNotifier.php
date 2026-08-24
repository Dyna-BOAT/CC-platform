<?php

namespace App\Services\Ponude;

use App\Models\ListaPonuda;
use App\Models\PonudaDokument;
use App\Models\Project;
use App\Models\User;
use App\Notifications\OdobrenaPonudaZaPravnikaNotification;
use App\Notifications\OdobrenaPonudaZaPredmerNotification;
use App\Support\NotificationSubscriptions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

class OdobrenaPonudaApprovalNotifier
{
    /**
     * @return array{referent: int, pravnik: int}
     */
    public function notify(PonudaDokument $document, ?ListaPonuda $lista): array
    {
        $sent = ['referent' => 0, 'pravnik' => 0];

        try {
            $context = $this->context($document, $lista);
            $actorId = (int) (Auth::id() ?? 0);

            $sent['referent'] = $this->sendToRoles(
                [
                    'Referent tehnicke pripreme',
                    'Referent tehničke pripreme',
                ],
                OdobrenaPonudaZaPredmerNotification::class,
                new OdobrenaPonudaZaPredmerNotification(
                    projectName: $context['project_name'],
                    partnerName: $context['partner_name'],
                    filename: $context['filename'],
                    grupaLabel: $context['grupa_label'],
                    url: $context['referent_url'],
                    projectId: $context['project_id'],
                    documentId: (int) $document->id,
                ),
                $actorId,
                $document
            );

            $sent['pravnik'] = $this->sendToRoles(
                [
                    'Pravnik',
                    'Rukovodilac pravne službe',
                    'Rukovodilac pravne sluzbe',
                ],
                OdobrenaPonudaZaPravnikaNotification::class,
                new OdobrenaPonudaZaPravnikaNotification(
                    projectName: $context['project_name'],
                    partnerName: $context['partner_name'],
                    filename: $context['filename'],
                    grupaLabel: $context['grupa_label'],
                    url: $context['pravnik_url'],
                    projectId: $context['project_id'],
                    documentId: (int) $document->id,
                ),
                $actorId,
                $document
            );
        } catch (\Throwable $e) {
            Log::warning('Slanje obaveštenja o odobrenoj ponudi nije uspelo.', [
                'ponuda_dokument_id' => $document->id,
                'error' => $e->getMessage(),
            ]);
        }

        return $sent;
    }

    /**
     * @param  list<array{referent: int, pravnik: int}>  $results
     */
    public function infoMessage(array $results): ?string
    {
        $referent = 0;
        $pravnik = 0;
        foreach ($results as $row) {
            $referent += (int) ($row['referent'] ?? 0);
            $pravnik += (int) ($row['pravnik'] ?? 0);
        }

        $parts = [];
        if ($referent > 0) {
            $parts[] = 'referentu tehničke pripreme (predmer → kategorije)';
        }
        if ($pravnik > 0) {
            $parts[] = 'pravniku';
        }
        if ($parts === []) {
            return null;
        }

        $list = count($parts) === 1
            ? $parts[0]
            : implode(' i ', $parts);

        $verb = count($parts) === 1 ? 'poslato je obaveštenje' : 'poslata su obaveštenja';

        return 'Sledeći korak: '.$verb.' '.$list.'.';
    }

    /**
     * @param  list<string>  $roles
     */
    private function sendToRoles(
        array $roles,
        string $notificationClass,
        object $notification,
        int $actorId,
        PonudaDokument $document
    ): int {
        $recipients = User::role($roles)->get()
            ->reject(fn (User $user) => $actorId > 0 && (int) $user->id === $actorId)
            ->values();
        $recipients = NotificationSubscriptions::filterUsers($recipients, $notificationClass);

        if ($recipients->isEmpty()) {
            return 0;
        }

        try {
            Notification::send($recipients, $notification);
        } catch (\Throwable $e) {
            Log::warning('Slanje obaveštenja o odobrenoj ponudi nije uspelo.', [
                'ponuda_dokument_id' => $document->id,
                'notification' => $notificationClass,
                'error' => $e->getMessage(),
            ]);

            return 0;
        }

        return $recipients->count();
    }

    /**
     * @return array{
     *     project_id: ?int,
     *     project_name: string,
     *     partner_name: ?string,
     *     filename: string,
     *     grupa_label: ?string,
     *     referent_url: string,
     *     pravnik_url: string
     * }
     */
    private function context(PonudaDokument $document, ?ListaPonuda $lista): array
    {
        $lista?->loadMissing(['project', 'poslovniPartner', 'grupaRadova', 'tender.project']);

        $project = $lista?->project
            ?: $lista?->tender?->project
            ?: ($lista?->tender_id ? Project::query()->where('tender_id', $lista->tender_id)->first() : null)
            ?: ($document->tender_id ? Project::query()->where('tender_id', $document->tender_id)->first() : null);

        $projectName = trim((string) ($project?->name ?: $lista?->tender?->name ?: ''));
        if ($projectName === '') {
            $projectName = 'Nepoznat projekat';
        }

        $partner = trim((string) (
            $lista?->poslovni_partner_name
            ?: $lista?->naziv_ponudjaca
            ?: $lista?->poslovniPartner?->naziv
            ?: $document->poslovni_partner_name
            ?: ''
        ));

        $grupa = $lista?->grupaRadova;
        $grupaLabel = $grupa
            ? trim(trim((string) ($grupa->sifra ?? '')).' '.trim((string) ($grupa->naziv ?? '')))
            : null;

        $filename = trim((string) ($document->filename ?: 'Dokument ponude'));
        $tenderId = (int) ($lista?->tender_id ?: $document->tender_id ?: 0);

        return [
            'project_id' => $project?->id ? (int) $project->id : null,
            'project_name' => $projectName,
            'partner_name' => $partner !== '' ? $partner : null,
            'filename' => $filename,
            'grupa_label' => $grupaLabel !== null && $grupaLabel !== '' ? $grupaLabel : null,
            'referent_url' => $this->referentUrl($project, $lista, $tenderId),
            'pravnik_url' => $this->pravnikUrl($project, $tenderId),
        ];
    }

    private function referentUrl(?Project $project, ?ListaPonuda $lista, int $tenderId): string
    {
        try {
            if ($project && $lista?->id) {
                return route('plan.odobrena-ponuda.predmer-kategorije', [$project, $lista]);
            }
            if ($project) {
                return route('plan.odobrena-ponuda.index', $project);
            }
            if ($tenderId > 0) {
                return route('analiza.ponuda', $tenderId);
            }
        } catch (\Throwable $e) {
            Log::warning('URL za obaveštenje o predmeru nije mogao da se napravi.', [
                'error' => $e->getMessage(),
            ]);
        }

        return url('/');
    }

    private function pravnikUrl(?Project $project, int $tenderId): string
    {
        try {
            if ($project) {
                return route('plan-ugovaranja-projekta', ['project' => $project->id]);
            }
            if ($tenderId > 0) {
                return route('analiza.ponuda', $tenderId);
            }
        } catch (\Throwable $e) {
            Log::warning('URL za obaveštenje pravniku nije mogao da se napravi.', [
                'error' => $e->getMessage(),
            ]);
        }

        return url('/');
    }
}
