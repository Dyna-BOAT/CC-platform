@php
    $mailTitle = $zapisnik->title ?: ('Zapisnik #'.$zapisnik->id);
    $mailDate = $zapisnik->meeting_date?->format('d.m.Y') ?: $zapisnik->created_at?->format('d.m.Y');
    $mailProject = $zapisnik->project?->name;
    $viewUrl = route('meeting.zapisnik.show', $zapisnik);
    $mailBody = "Poštovani,\n\nDostupan je zapisnik sastanka: {$mailTitle}"
        .($mailDate ? "\nDatum: {$mailDate}" : '')
        .($mailProject ? "\nProjekat: {$mailProject}" : '')
        ."\n\nPregled u aplikaciji:\n{$viewUrl}\n";
    $alreadySent = $zapisnik->emailWasSent();
    $isLarge = str_contains((string) ($btnClass ?? ''), 'btn-lg');
    $btnClass = 'btn '.($isLarge ? 'btn-lg' : 'btn-sm').' '.($alreadySent ? 'btn-secondary' : 'btn-outline-dark');
    if ($alreadySent) {
        $btnLabel = $isLarge ? 'Mail poslat — pošalji ponovo' : 'Mail poslat';
        $btnTitle = 'Poslato '.$zapisnik->email_sent_at->format('d.m.Y H:i').' — možete poslati ponovo';
    } else {
        $btnLabel = $btnLabel ?? ($isLarge ? 'Pošalji mail učesnicima' : 'Pošalji mail');
        $btnTitle = 'Pošalji email obaveštenje učesnicima';
    }
@endphp
<button type="button"
        class="{{ $btnClass }} js-open-email-notification"
        data-bs-toggle="modal"
        data-bs-target="#emailNotificationModal"
        data-type="zapisnik_sastanka"
        data-zapisnik-id="{{ $zapisnik->id }}"
        data-subject="Zapisnik sastanka — {{ $mailTitle }}"
        data-body="{{ json_encode($mailBody, JSON_UNESCAPED_UNICODE) }}"
        data-recipients="{{ json_encode($zapisnik->participantRecipients()) }}"
        title="{{ $btnTitle }}">
    {{ $btnLabel }}
</button>
