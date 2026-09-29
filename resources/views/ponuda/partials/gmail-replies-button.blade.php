@php
    $replyTenderName = $ponuda->tender?->name ?? ($tender->name ?? 'Tender');
    $canSeeGmailReplies = auth()->check()
        && filled($ponuda->user_id)
        && (
            (int) auth()->id() === (int) $ponuda->user_id
            || auth()->user()->hasAnyRole(['admin', 'superadmin'])
        )
        && in_array($ponuda->email_status, [
            \App\Models\ListaPonuda::EMAIL_STATUS_POSLATO,
            \App\Models\ListaPonuda::EMAIL_STATUS_DELIMICNO,
        ], true)
        && filled($ponuda->email_subject);
    $isManualReply = ($ponuda->email_status ?? null) === \App\Models\ListaPonuda::EMAIL_STATUS_BEZ_MAILA;
    $showForward = filled($ponuda->tender_id) && ($canSeeGmailReplies || $isManualReply);
@endphp
<div class="d-flex flex-column align-items-start gap-1">
@if($canSeeGmailReplies)
    <button type="button"
            class="btn btn-outline-primary btn-sm js-gmail-replies"
            data-url="{{ route('ponude.gmail-replies', $ponuda) }}"
            data-ponuda-id="{{ $ponuda->id }}"
            data-attachment-url="{{ route('ponude.gmail-reply-attachment', $ponuda) }}"
            data-import-url="{{ route('ponude.gmail-reply-attachments.import', $ponuda) }}"
            data-storage-destination="{{ $ponuda->project && (string) $ponuda->project->status !== 'neaktivan'
                ? 'Drive projekta: 1.0 Administracija / 1.10 Ponude / 1.10.2 Ulazne ponude / Podizvođači'
                : 'Drive tendera: Tenderi / '.$replyTenderName.' / Ulazne ponude' }}"
            data-partner="{{ e($ponuda->poslovniPartner->naziv ?? $ponuda->poslovni_partner_name ?? $ponuda->naziv_ponudjaca ?? 'Partner') }}"
            data-bs-toggle="modal"
            data-bs-target="#gmailRepliesModal">
        Prikaži odgovore
    </button>
@elseif($isManualReply)
    <button type="button"
            class="btn btn-outline-secondary btn-sm js-manual-reply"
            data-url="{{ route('ponude.odgovor-tekst', $ponuda) }}"
            data-store-id="manualReplyStore{{ $ponuda->id }}"
            data-partner="{{ e($ponuda->poslovniPartner->naziv ?? $ponuda->poslovni_partner_name ?? $ponuda->naziv_ponudjaca ?? 'Partner') }}"
            data-bs-toggle="modal"
            data-bs-target="#manualReplyModal">
        {{ filled($ponuda->odgovor_tekst) ? 'Odgovor' : 'Unesi odgovor' }}
    </button>
    <template id="manualReplyStore{{ $ponuda->id }}">{{ $ponuda->odgovor_tekst }}</template>
@else
    <span class="text-muted">—</span>
@endif
@if($showForward)
    <form method="POST" action="{{ route('ponude.prosledi-odgovor', $ponuda) }}"
          onsubmit="return confirm('Proslediti odgovor referentu tehničke pripreme?');">
        @csrf
        <button type="submit" class="btn btn-outline-dark btn-sm">Prosledi na obradu</button>
    </form>
@endif
@include('ponuda.partials.prosledjen-zahtev', ['ponuda' => $ponuda])
</div>
