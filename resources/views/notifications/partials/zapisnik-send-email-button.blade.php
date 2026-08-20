@php
    $mailTitle = $zapisnik->title ?: ('Zapisnik #'.$zapisnik->id);
    $mailDate = $zapisnik->meeting_date?->format('d.m.Y') ?: $zapisnik->created_at?->format('d.m.Y');
    $mailProject = $zapisnik->project?->name;
    $viewUrl = route('meeting.zapisnik.show', $zapisnik);
    $mailBody = "Poštovani,\n\nDostupan je zapisnik sastanka: {$mailTitle}"
        .($mailDate ? "\nDatum: {$mailDate}" : '')
        .($mailProject ? "\nProjekat: {$mailProject}" : '')
        ."\n\nPregled u aplikaciji:\n{$viewUrl}\n";
    $btnClass = $btnClass ?? 'btn btn-sm btn-outline-dark';
    $btnLabel = $btnLabel ?? 'Pošalji mail';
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
        title="Pošalji email obaveštenje učesnicima">
    {{ $btnLabel }}
</button>
