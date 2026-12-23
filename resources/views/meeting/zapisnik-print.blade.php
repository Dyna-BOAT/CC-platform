<!DOCTYPE html>
<html lang="sr">
<head>
    <meta charset="utf-8">
    <title>{{ $zapisnik->title ?: 'Zapisnik' }}</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 800px; margin: 24px auto; line-height: 1.45; color: #111; }
        h1 { text-align: center; font-size: 1.4rem; }
        h2 { font-size: 1.1rem; border-bottom: 1px solid #333; padding-bottom: 4px; margin-top: 1.5rem; }
        .meta dt { font-weight: bold; }
        .meta dd { margin: 0 0 0.4rem 0; }
        pre { white-space: pre-wrap; font-family: Arial, sans-serif; }
        img.prilog { max-width: 100%; height: auto; margin: 8px 0 16px; }
        .actions { margin-bottom: 16px; }
        @media print { .actions { display: none; } }
    </style>
</head>
<body>
    <div class="actions">
        <button onclick="window.print()">Štampaj / Sačuvaj kao PDF</button>
        <a href="{{ route('meeting.zapisnik.show', $zapisnik) }}">← Nazad</a>
    </div>

    <p style="text-align:center;">
        <img src="{{ $companyBrandLogo ?? asset('images/SC_logo_crna_slova.png') }}" alt="{{ $companyBrandName ?? 'Logo' }}" style="max-width:220px;max-height:80px;object-fit:contain;">
    </p>
    <p style="text-align:center;font-weight:bold;">{{ $companyBrandName ?? 'Structura Concept' }}</p>
    <h1>{{ $zapisnik->title ?: 'Zapisnik sa sastanka' }}</h1>

    <dl class="meta">
        <dt>Tip sastanka</dt><dd>{{ $zapisnik->meetingTypeLabel() }}</dd>
        <dt>Projekat</dt><dd>{{ $zapisnik->project?->name ?? '—' }}</dd>
        <dt>Datum</dt><dd>{{ $zapisnik->meeting_date?->format('d.m.Y') ?? '—' }}</dd>
        <dt>Mesto</dt><dd>{{ $zapisnik->location ?: '—' }}</dd>
        <dt>Učesnici</dt><dd>{{ $zapisnik->participants ?: '—' }}</dd>
    </dl>

    <h2>1. Dnevni red / agenda</h2>
    <pre>{{ $zapisnik->agenda ?: '—' }}</pre>

    <h2>2. Transkript sastanka</h2>
    <pre>{{ $zapisnik->transcript ?: '—' }}</pre>

    <h2>3. Zaključci</h2>
    <pre>{{ $zapisnik->conclusions ?: '—' }}</pre>

    <h2>4. Aktivnosti / zadaci</h2>
    <pre>{{ $zapisnik->action_items ?: '—' }}</pre>

    @php $atts = is_array($zapisnik->attachments) ? $zapisnik->attachments : []; @endphp
    @if($atts !== [])
        <h2>5. Prilozi</h2>
        @foreach($atts as $i => $att)
            <p><strong>{{ $i+1 }}. {{ $att['name'] ?? 'Prilog' }}</strong></p>
            @if(!empty($att['disk_path']) && \Illuminate\Support\Facades\Storage::disk('local')->exists($att['disk_path']))
                @php
                    $mime = $att['mime'] ?? 'image/jpeg';
                    $b64 = base64_encode(\Illuminate\Support\Facades\Storage::disk('local')->get($att['disk_path']));
                @endphp
                <img class="prilog" src="data:{{ $mime }};base64,{{ $b64 }}" alt="prilog">
            @endif
        @endforeach
    @endif

    <p style="color:#666;font-size:12px;">Generisano: {{ now()->format('d.m.Y H:i') }} | eSastanakZapisnik</p>
</body>
</html>
