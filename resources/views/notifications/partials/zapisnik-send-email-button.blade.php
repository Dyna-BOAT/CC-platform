@php
    $mailTitle = $zapisnik->title ?: ('Zapisnik #'.$zapisnik->id);
    $alreadySent = $zapisnik->emailWasSent();
    $readyToSend = $zapisnik->isReadyForSend();
    $isLarge = str_contains((string) ($btnClass ?? ''), 'btn-lg');
    $readyClass = $mailButtonClass ?? 'btn-outline-dark';
    $btnClass = 'btn '.($isLarge ? 'btn-lg' : 'btn-sm').' '.($alreadySent ? 'btn-secondary' : $readyClass);
    if (! $readyToSend) {
        $btnLabel = $isLarge ? 'Prvo označi spreman' : 'Nije spreman';
        $btnTitle = 'Prvo označite dokument spremnim — tada se šalju obaveštenja učesnicima.';
    } elseif ($alreadySent) {
        $btnLabel = $isLarge ? 'Obaveštenje poslato — pošalji ponovo' : 'Pošalji ponovo';
        $btnTitle = 'Poslato '.$zapisnik->email_sent_at->format('d.m.Y H:i').' — možete poslati ponovo ili dodati adrese';
    } else {
        $btnLabel = $btnLabel ?? 'Pošalji mejl';
        $btnTitle = 'Pošalji email obaveštenje učesnicima';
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
