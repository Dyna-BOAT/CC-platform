@php
    $ready = $zapisnik->isReadyForSend();
    $sent = $zapisnik->emailWasSent();
    $large = ($size ?? 'sm') === 'lg';
    $btn = $large ? 'btn-lg' : 'btn';
@endphp
<div class="manual-word-send">
    @if($large)
        <div class="fw-semibold mb-1">{{ $zapisnik->manual_docx_original_name ?: 'Zapisnik_sastanka.docx' }}</div>
        <div class="small text-muted mb-3">
            Dodat {{ $zapisnik->manual_docx_uploaded_at?->format('d.m.Y H:i') ?: $zapisnik->created_at?->format('d.m.Y H:i') }}
        </div>
    @endif
    <div class="d-flex flex-wrap gap-2 align-items-stretch">
        <div class="border rounded-3 p-3 bg-white {{ $ready ? 'border-success' : '' }}" style="min-width: 220px; flex: 1 1 220px;">
            <div class="small text-uppercase text-muted mb-1">Korak 1</div>
            <div class="fw-semibold mb-2">Označi gotov</div>
            @if($ready)
                <div class="text-success">Gotov{{ $zapisnik->ready_for_send_at ? ' · '.$zapisnik->ready_for_send_at->format('d.m.Y H:i') : '' }}</div>
            @elseif($canEdit ?? false)
                <form method="POST" action="{{ route('meeting.zapisnik.ready', $zapisnik) }}" class="mb-0"
                      onsubmit="return confirm('Označiti ovaj Word zapisnik kao gotov?');">
                    @csrf
                    <input type="hidden" name="confirmed" value="1">
                    <button type="submit" class="btn btn-dark {{ $btn }}">Označi gotov</button>
                </form>
            @else
                <div class="small text-muted">Čeka autora zapisnika.</div>
            @endif
        </div>
        <div class="border rounded-3 p-3 bg-white {{ $ready && ! $sent ? 'border-primary' : '' }}" style="min-width: 220px; flex: 1 1 220px;">
            <div class="small text-uppercase text-muted mb-1">Korak 2</div>
            <div class="fw-semibold mb-2">Pošalji mejl</div>
            @if($ready && ($canEdit ?? false))
                @include('notifications.partials.zapisnik-send-email-button', [
                    'zapisnik' => $zapisnik,
                    'btnClass' => 'btn '.$btn,
                    'mailButtonClass' => 'btn-primary',
                ])
                @if($sent)
                    <div class="small text-muted mt-2">Poslato {{ $zapisnik->email_sent_at->format('d.m.Y H:i') }}</div>
                @else
                    <div class="small text-muted mt-2">Otvori prozor, proveri primaoce i pošalji.</div>
                @endif
            @else
                <div class="small text-muted">Prvo označi zapisnik kao gotov.</div>
            @endif
        </div>
        <div class="d-flex align-items-center">
            <a href="{{ route('meeting.zapisnik.manual-word.download', $zapisnik) }}"
               class="btn btn-outline-success {{ $btn }}">Preuzmi Word</a>
        </div>
    </div>
</div>
