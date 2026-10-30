<?php

namespace App\Services\DirectorVoice;

use App\Models\ListaPonuda;
use App\Models\User;
use App\Services\PlanNabavka\SyncPlanNabavkaFromListaPonuda;
use App\Services\Ponude\OdobrenaPonudaApprovalNotifier;
use App\Services\Ponude\PonudaObradaActivityLogger;
use App\Support\PonudaOdobravanjeAccess;
use Illuminate\Support\Facades\Schema;

class DirectorVoicePonudaDecisionService
{
    public function __construct(
        private readonly PonudaObradaActivityLogger $activity,
        private readonly OdobrenaPonudaApprovalNotifier $notifier,
        private readonly SyncPlanNabavkaFromListaPonuda $planNabavkaSync,
    ) {}

    /**
     * @return array{ok: bool, message: string}
     */
    public function apply(User $user, ListaPonuda $ponuda, string $action, ?string $comment): array
    {
        return match ($action) {
            'approve' => $this->approve($user, $ponuda, $comment),
            'reject' => $this->reject($user, $ponuda, $comment),
            'withdraw' => $this->withdraw($user, $ponuda, $comment),
            default => ['ok' => false, 'message' => 'Nepoznata odluka.'],
        };
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function approve(User $user, ListaPonuda $ponuda, ?string $comment): array
    {
        $ponuda->loadMissing('documents');
        $docs = $ponuda->documents;
        $approvedAny = false;

        foreach ($docs as $doc) {
            if (! PonudaOdobravanjeAccess::canApproveDokument($user, $doc)) {
                continue;
            }
            $wasApproved = (bool) $doc->approved;
            $payload = ['approved' => true];
            if (Schema::hasColumn('ponuda_dokuments', 'odobrio_user_id')) {
                $payload['odobrio_user_id'] = $user->id;
            }
            if (Schema::hasColumn('ponuda_dokuments', 'odobrio_ime')) {
                $payload['odobrio_ime'] = null;
            }
            if (Schema::hasColumn('ponuda_dokuments', 'odobreno_at') && ! $wasApproved) {
                $payload['odobreno_at'] = now();
            }
            $doc->update($payload);
            $approvedAny = true;
            if (! $wasApproved) {
                $this->activity->log($ponuda, 'odobrena', $comment, $doc, [
                    'filename' => $doc->filename,
                    'odobrio_user_id' => $user->id,
                    'odobrio' => $user->name,
                    'izvor' => 'asistent-direktora',
                ]);
                $this->notifier->notify($doc, $ponuda);
            }
        }

        $listaUpdate = [];
        if (Schema::hasColumn('lista_ponudas', 'finalna')) {
            $listaUpdate['finalna'] = 'yes';
        }
        if (Schema::hasColumn('lista_ponudas', 'odobrio_user_id')) {
            $listaUpdate['odobrio_user_id'] = $user->id;
        }
        if (Schema::hasColumn('lista_ponudas', 'odobrio_ime')) {
            $listaUpdate['odobrio_ime'] = null;
        }
        if (Schema::hasColumn('lista_ponudas', 'ponuda_odbijena')) {
            $listaUpdate['ponuda_odbijena'] = 'ne';
            $listaUpdate['razlog_odbijanja'] = null;
        }
        if ($listaUpdate !== []) {
            $ponuda->update($listaUpdate);
        }

        if (! $approvedAny && $docs->isNotEmpty()) {
            return ['ok' => false, 'message' => 'Nemate pravo da odobrite dokumente ove ponude.'];
        }

        $this->planNabavkaSync->syncFromLista($ponuda->fresh(['materijali', 'documents']));

        return [
            'ok' => true,
            'message' => 'Ponuda je označena kao odobrena.'
                .($comment ? ' Komentar: '.$comment : ''),
        ];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function reject(User $user, ListaPonuda $ponuda, ?string $comment): array
    {
        if (! PonudaOdobravanjeAccess::canChangeObradaStatus($user)) {
            return ['ok' => false, 'message' => 'Nemate pravo da odbijete ponudu.'];
        }

        $reason = trim((string) $comment);
        if ($reason === '') {
            return ['ok' => false, 'message' => 'Za odbijanje je potreban komentar. Recite razlog.'];
        }

        $ponuda->loadMissing('documents');
        foreach ($ponuda->documents as $doc) {
            if (! PonudaOdobravanjeAccess::canApproveDokument($user, $doc)) {
                continue;
            }
            $payload = ['approved' => false];
            if (Schema::hasColumn('ponuda_dokuments', 'odobrio_user_id')) {
                $payload['odobrio_user_id'] = null;
            }
            if (Schema::hasColumn('ponuda_dokuments', 'odobrio_ime')) {
                $payload['odobrio_ime'] = null;
            }
            if (Schema::hasColumn('ponuda_dokuments', 'odobreno_at')) {
                $payload['odobreno_at'] = null;
            }
            $doc->update($payload);
        }

        $payload = [
            'ponuda_odbijena' => 'da',
            'razlog_odbijanja' => $reason,
        ];
        if (Schema::hasColumn('lista_ponudas', 'finalna')) {
            $payload['finalna'] = 'ne';
        }
        if (Schema::hasColumn('lista_ponudas', 'odobrio_user_id')) {
            $payload['odobrio_user_id'] = null;
        }
        if (Schema::hasColumn('lista_ponudas', 'odobrio_ime')) {
            $payload['odobrio_ime'] = null;
        }
        $ponuda->update($payload);

        $this->activity->log($ponuda, 'odbijena', $reason, $ponuda->documents->first(), [
            'izvor' => 'asistent-direktora',
        ]);

        $this->planNabavkaSync->syncFromLista($ponuda->fresh(['materijali', 'documents']));

        return ['ok' => true, 'message' => 'Ponuda je odbijena. Razlog: '.$reason];
    }

    /**
     * @return array{ok: bool, message: string}
     */
    public function withdraw(User $user, ListaPonuda $ponuda, ?string $comment): array
    {
        if (! PonudaOdobravanjeAccess::canChangeObradaStatus($user)) {
            return ['ok' => false, 'message' => 'Nemate pravo da označite odustajanje.'];
        }

        $note = trim((string) $comment);
        if ($note === '') {
            return ['ok' => false, 'message' => 'Za odustajanje je potreban komentar. Recite komentar.'];
        }

        $payload = [
            'odustali' => true,
            'odustali_komentar' => mb_substr($note, 0, 255),
        ];
        if (Schema::hasColumn('lista_ponudas', 'odustali_user_id')) {
            $payload['odustali_user_id'] = $user->id;
        }
        if (Schema::hasColumn('lista_ponudas', 'odustali_at')) {
            $payload['odustali_at'] = now();
        }
        $ponuda->update($payload);

        $this->activity->log($ponuda, 'odustali', $note, null, [
            'izvor' => 'asistent-direktora',
        ]);

        return ['ok' => true, 'message' => 'Ponuda je označena kao odustali. Komentar: '.$note];
    }
}
