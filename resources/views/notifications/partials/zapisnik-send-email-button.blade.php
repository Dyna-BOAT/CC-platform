@php
    $mailTitle = $zapisnik->title ?: ('Zapisnik #'.$zapisnik->id);
    $alreadySent = $zapisnik->emailWasSent();
    $readyToSend = $zapisnik->isReadyForSend();
    $isLarge = str_contains((string) ($btnClass ?? ''), 'btn-lg');
    $btnClass = 'btn '.($isLarge ? 'btn-lg' : 'btn-sm').' '.($alreadySent ? 'btn-secondary' : 'btn-outline-dark');
    if (! $readyToSend) {
        $btnLabel = $isLarge ? 'Prvo označi spreman' : 'Nije spreman';
        $btnTitle = 'Prvo označite dokument spremnim — tada se šalju obaveštenja učesnicima.';
    } elseif ($alreadySent) {
        $btnLabel = $isLarge ? 'Obaveštenje poslato — pošalji ponovo' : 'Pošalji ponovo';
        $btnTitle = 'Poslato '.$zapisnik->email_sent_at->format('d.m.Y H:i').' — možete poslati ponovo ili dodati adrese';
    } else {
        $btnLabel = $btnLabel ?? ($isLarge ? 'Pošalji obaveštenje ponovo' : 'Pošalji ponovo');
        $btnTitle = 'Pošalji email obaveštenje učesnicima (ako nije otišlo pri označavanju)';
    }
@endphp
@if(! $readyToSend)
<button type="button"
        class="{{ $btnClass }} disabled"
        disabled
        title="{{ $btnTitle }}">
    {{ $btnLabel }}
</button>
@else
<button type="button"
        class="{{ $btnClass }} js-open-email-notification"
        data-bs-toggle="modal"
        data-bs-target="#emailNotificationModal"
        data-type="zapisnik_sastanka"
        data-zapisnik-id="{{ $zapisnik->id }}"
        data-subject="{{ $zapisnik->notificationSubject() }}"
        data-body="{{ json_encode($zapisnik->notificationBody(), JSON_UNESCAPED_UNICODE) }}"
        data-recipients="{{ json_encode($zapisnik->participantRecipients()) }}"
        title="{{ $btnTitle }}">
    {{ $btnLabel }}
</button>
@endif
