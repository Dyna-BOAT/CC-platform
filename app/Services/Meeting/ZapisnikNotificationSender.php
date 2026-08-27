<?php

namespace App\Services\Meeting;

use App\Models\MeetingZapisnik;
use App\Models\User;
use App\Notifications\ZapisnikSastankaNotification;
use App\Services\MailService;
use Throwable;

class ZapisnikNotificationSender
{
    public function __construct(
        private readonly MailService $mail,
    ) {}

    /**
     * Mejl učesnicima + obaveštenje u zvono za korisnike sa tim adresama.
     *
     * @param  list<string>|null  $emails
     * @return array{
     *     email: int,
     *     in_app: int,
     *     skipped_reason: ?string,
     *     message: string
     * }
     */
    public function send(
        MeetingZapisnik $zapisnik,
        User $sender,
        ?array $emails = null,
        ?string $subject = null,
        ?string $body = null,
        bool $requireGmail = false,
    ): array {
        $emails = $this->normalizeEmails(
            $emails ?? array_column($zapisnik->participantRecipients(), 'email')
        );

        if ($emails === []) {
            return [
                'email' => 0,
                'in_app' => 0,
                'skipped_reason' => 'nema_primalaca',
                'message' => 'Nema email adresa u učesnicima — obaveštenja nisu poslata. Dopunite učesnike i pošaljite ponovo.',
            ];
        }

        $canEmail = filled($sender->google_refresh_token);
        if ($requireGmail && ! $canEmail) {
            return [
                'email' => 0,
                'in_app' => 0,
                'skipped_reason' => 'nema_gmail',
                'message' => 'Povežite Gmail nalog u profilu da biste slali email obaveštenja.',
            ];
        }

        $zapisnik->loadMissing(['project:id,name']);
        $documentPageUrl = route('meeting.zapisnik.document', $zapisnik);
        $subject = $subject ?: $zapisnik->notificationSubject();
        $body = $body ?: $zapisnik->notificationBody();

        $emailCount = 0;
        $mailError = null;

        if ($canEmail) {
            try {
                $this->mail->sendUpit(
                    $sender,
                    $emails[0],
                    $subject,
                    $body,
                    [],
                    array_values(array_slice($emails, 1)),
                    false
                );
                $emailCount = count($emails);
                $zapisnik->forceFill(['email_sent_at' => now()])->save();
            } catch (Throwable $e) {
                $mailError = MailService::friendlySendError($e);
                if ($requireGmail) {
                    return [
                        'email' => 0,
                        'in_app' => 0,
                        'skipped_reason' => 'mail_error',
                        'message' => $mailError,
                    ];
                }
            }
        }

        $inApp = $this->notifyAppUsers($zapisnik, $sender, $emails, $documentPageUrl);

        if ($emailCount > 0) {
            return [
                'email' => $emailCount,
                'in_app' => $inApp,
                'skipped_reason' => null,
                'message' => 'Obaveštenje je poslato na '.$emailCount.' '
                    .($emailCount === 1 ? 'adresu' : 'adresa')
                    .($inApp > 0 ? ' (u aplikaciji: '.$inApp.').' : '.'),
            ];
        }

        if ($mailError) {
            return [
                'email' => 0,
                'in_app' => $inApp,
                'skipped_reason' => 'mail_error',
                'message' => $mailError.($inApp > 0 ? ' Obaveštenje u aplikaciji je poslato.' : ''),
            ];
        }

        return [
            'email' => 0,
            'in_app' => $inApp,
            'skipped_reason' => 'nema_gmail',
            'message' => $inApp > 0
                ? 'Obaveštenje u aplikaciji je poslato. Mejl nije poslat — povežite Gmail nalog u profilu.'
                : 'Mejl nije poslat — povežite Gmail nalog u profilu. Učesnici nisu korisnici aplikacije, pa ni zvono nije poslato.',
        ];
    }

    /**
     * @param  list<string>  $emails
     */
    private function notifyAppUsers(
        MeetingZapisnik $zapisnik,
        User $sender,
        array $emails,
        string $viewUrl,
    ): int {
        $users = User::query()
            ->where(function ($q) use ($emails) {
                foreach ($emails as $email) {
                    $q->orWhereRaw('LOWER(email) = ?', [$email]);
                }
            })
            ->get();

        foreach ($users as $user) {
            $user->notify(new ZapisnikSastankaNotification($zapisnik, $sender->name, $viewUrl));
        }

        return $users->count();
    }

    /**
     * @param  list<string>  $emails
     * @return list<string>
     */
    private function normalizeEmails(array $emails): array
    {
        return collect($emails)
            ->map(fn ($e) => strtolower(trim((string) $e)))
            ->filter(fn ($e) => $e !== '' && filter_var($e, FILTER_VALIDATE_EMAIL))
            ->unique()
            ->values()
            ->all();
    }
}
