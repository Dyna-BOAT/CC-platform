<?php

namespace App\Http\Controllers;

use App\Models\MeetingZapisnik;
use App\Services\Meeting\ZapisnikNotificationSender;
use App\Support\EmailNotificationTypes;
use Illuminate\Http\Request;

class EmailNotificationController extends Controller
{
    public function send(Request $request, ZapisnikNotificationSender $sender)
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

        $user = $request->user();
        abort_unless((bool) $user, 403);

        $zapisnik = MeetingZapisnik::query()->with('project:id,name')->findOrFail((int) $data['zapisnik_id']);
        $canSend = (int) $zapisnik->user_id === (int) $user->id
            || $user->hasAnyRole(['admin', 'superadmin']);
        abort_unless($canSend, 403, 'Samo autor ili admin može da pošalje zapisnik učesnicima.');
        if (! $zapisnik->isReadyForSend()) {
            return back()->with('error', 'Prvo označite zapisnik kao spreman za slanje (pročitajte dokument, sačuvajte Word na Drive ili otpremite fajl).');
        }

        $result = $sender->send(
            $zapisnik,
            $user,
            $data['recipients'],
            $data['subject'],
            $data['body'],
            requireGmail: true,
        );

        if ($result['email'] < 1) {
            return back()->with('error', $result['message']);
        }

        return back()->with('success', $result['message']);
    }
}
