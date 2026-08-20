<?php

namespace App\Http\Controllers;

use App\Models\MeetingZapisnik;
use App\Models\User;
use App\Notifications\ZapisnikSastankaNotification;
use App\Services\MailService;
use App\Support\EmailNotificationTypes;
use Illuminate\Http\Request;

class EmailNotificationController extends Controller
{
    public function send(Request $request, MailService $mail)
    {
        $types = implode(',', array_keys(EmailNotificationTypes::labels()));
        $data = $request->validate([
            'type' => 'required|in:'.$types,
            'zapisnik_id' => 'required_if:type,'.EmailNotificationTypes::ZAPISNIK_SASTANKA.'|nullable|integer|exists:meeting_zapisnici,id',
            'recipients' => 'required|array|min:1',
            'recipients.*' => 'required|email',
            'subject' => 'required|string|max:255',
            'body' => 'required|string|max:20000',
        ]);

        $sender = $request->user();
        if (! $sender || empty($sender->google_refresh_token)) {
            return back()->with('error', 'Povežite Gmail nalog u profilu da biste slali email obaveštenja.');
        }

        $emails = collect($data['recipients'])
            ->map(fn ($e) => strtolower(trim((string) $e)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($emails === []) {
            return back()->with('error', 'Unesite bar jednu email adresu.');
        }

        $zapisnik = null;
        $viewUrl = url('/');
        if ($data['type'] === EmailNotificationTypes::ZAPISNIK_SASTANKA) {
            $zapisnik = MeetingZapisnik::query()->with('project:id,name')->findOrFail((int) $data['zapisnik_id']);
            $canSend = (int) $zapisnik->user_id === (int) $sender->id
                || $sender->hasAnyRole(['admin', 'superadmin']);
            abort_unless($canSend, 403, 'Samo autor ili admin može da pošalje zapisnik učesnicima.');
            $viewUrl = route('meeting.zapisnik.show', $zapisnik);
        }

        $to = $emails[0];
        $cc = array_values(array_slice($emails, 1));

        try {
            $mail->sendUpit($sender, $to, $data['subject'], $data['body'], [], $cc, false);
        } catch (\Throwable $e) {
            return back()->with('error', MailService::friendlySendError($e));
        }

        if ($zapisnik) {
            $zapisnik->forceFill(['email_sent_at' => now()])->save();

            User::query()
                ->where(function ($q) use ($emails) {
                    foreach ($emails as $email) {
                        $q->orWhereRaw('LOWER(email) = ?', [$email]);
                    }
                })
                ->get()
                ->each(function (User $user) use ($zapisnik, $sender, $viewUrl) {
                    $user->notify(new ZapisnikSastankaNotification($zapisnik, $sender->name, $viewUrl));
                });
        }

        $n = count($emails);

        return back()->with('success', 'Email obaveštenje je poslato na '.$n.' '.($n === 1 ? 'adresu' : 'adresa').'.');
    }
}
