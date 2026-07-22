@php
    /** @var \App\Models\ListaPonuda $ponuda */
    $recipients = $ponuda->emailDeliveryRecipients();
    $canShowDetails = $ponuda->hasEmailDeliveryDetails();
@endphp

<div class="email-delivery-cell" style="min-width:180px;">
    @if(filled($ponuda->email_status))
        <span class="badge {{ $ponuda->emailStatusBadgeClass() }}">{{ $ponuda->emailStatusLabel() }}</span>
    @else
        <span class="badge bg-light text-dark border">Nepoznato</span>
    @endif

    @if($ponuda->email_sent_at)
        <div class="small text-muted mt-1">Poslato: {{ $ponuda->email_sent_at->format('d.m.Y H:i') }}</div>
    @endif

    @if((int) ($ponuda->emails_sent_count ?? 0) > 0)
        <div class="small text-muted">Partnera sa mailom: {{ (int) $ponuda->emails_sent_count }}</div>
    @endif

    @if($ponuda->displayEmailError())
        <div class="small text-danger mt-1 fw-semibold">Greška:</div>
        <div class="small text-danger" style="white-space: pre-wrap;">{{ $ponuda->displayEmailError() }}</div>
    @endif

    @if($recipients !== [])
        <ul class="list-unstyled small mb-0 mt-1">
            @foreach($recipients as $row)
                <li class="mb-1">
                    <span class="fw-semibold">{{ $row['partner_naziv'] }}</span>
                    @php
                        $statusClass = match ($row['send_status']) {
                            'sent' => 'text-bg-success',
                            'failed' => 'text-bg-danger',
                            default => 'text-bg-secondary',
                        };
                    @endphp
                    <span class="badge {{ $statusClass }} ms-1">{{ $row['send_status_label'] }}</span>
                    @if($row['actual_to'] ?? $row['planned_to'])
                        <div class="text-muted">TO: {{ $row['actual_to'] ?? $row['planned_to'] }}</div>
                    @endif
                    @if(! empty($row['actual_cc']) || ! empty($row['planned_cc']))
                        @php
                            $cc = ! empty($row['actual_cc']) ? $row['actual_cc'] : $row['planned_cc'];
                        @endphp
                        <div class="text-muted">CC: {{ implode(', ', $cc) }}</div>
                    @endif
                    @if(filled($row['send_error']))
                        <div class="text-danger">{{ $row['send_error'] }}</div>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if($canShowDetails)
        <div class="mt-1 d-flex flex-wrap gap-1">
            <button type="button"
                    class="btn btn-outline-primary btn-sm js-email-delivery-btn"
                    data-bs-toggle="modal"
                    data-bs-target="#emailDeliveryModal"
                    data-payload-id="emailDeliveryPayload{{ $ponuda->id }}"
                    data-body-id="{{ filled($ponuda->email_body) ? 'emailBodyStore'.$ponuda->id : '' }}">
                Detalji emaila
            </button>
            @if(filled($ponuda->email_body) || filled($ponuda->email_subject))
                <button type="button"
                        class="btn btn-outline-secondary btn-sm js-email-text-btn"
                        data-bs-toggle="modal"
                        data-bs-target="#emailTextModal"
                        data-partner="{{ $ponuda->poslovniPartner?->naziv ?? $ponuda->naziv_ponudjaca ?? '—' }}"
                        data-subject="{{ $ponuda->email_subject ?? '—' }}"
                        data-body-id="emailBodyStore{{ $ponuda->id }}">
                    Tekst
                </button>
            @endif
        </div>
        <script type="application/json" id="emailDeliveryPayload{{ $ponuda->id }}">@json($ponuda->emailDeliveryPayload())</script>
        @if(filled($ponuda->email_body))
            <template id="emailBodyStore{{ $ponuda->id }}">{!! $ponuda->email_body !!}</template>
        @endif
    @elseif((string) ($ponuda->email_status ?? '') === \App\Models\ListaPonuda::EMAIL_STATUS_BEZ_MAILA)
        <div class="small text-muted mt-1">Ručni unos / uvoz — email nije slan kroz aplikaciju.</div>
    @endif
</div>
