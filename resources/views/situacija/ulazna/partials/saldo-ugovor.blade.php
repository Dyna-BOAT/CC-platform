@php
    $saldo = $saldo ?? null;
@endphp
@if(!empty($saldo) && (float) ($saldo['vrednost_ugovora'] ?? 0) > 0)
    <div class="border rounded p-2 mb-3 {{ !empty($saldo['unutar_limita_90']) ? 'bg-light' : 'bg-warning bg-opacity-10 border-warning' }}">
        <div class="fw-semibold small mb-2">Saldo ugovora — preostalo za naplatu</div>
        <div class="row g-2 small">
            <div class="col-md-4">
                <div class="text-muted">Ugovoreno</div>
                <div><strong>{{ $saldo['vrednost_ugovora_fmt'] }} {{ $saldo['valuta'] }}</strong></div>
            </div>
            <div class="col-md-4">
                <div class="text-muted">Evidentirano (avans + privremene)</div>
                <div>
                    <strong>{{ $saldo['iskorisceno_fmt'] }} {{ $saldo['valuta'] }}</strong>
                    <span class="text-muted">({{ number_format((float) ($saldo['iskorisceno_procenat'] ?? 0), 2, ',', '.') }}%)</span>
                </div>
                <div class="text-muted">
                    avans {{ $saldo['avans_evidentirano_fmt'] }} · privremene {{ $saldo['privremene_evidentirano_fmt'] }}
                </div>
            </div>
            <div class="col-md-4">
                <div class="text-muted">Preostalo za konačnu situaciju</div>
                <div class="fs-6"><strong class="text-primary">{{ $saldo['preostalo_za_konacnu_fmt'] }} {{ $saldo['valuta'] }}</strong></div>
            </div>
            <div class="col-12">
                @if(!empty($saldo['unutar_limita_90']))
                    <span class="badge bg-success">Unutar limita {{ number_format((float) ($saldo['limit_privremene_procenat'] ?? 90), 0, ',', '.') }}%</span>
                    <span class="text-muted ms-1">Još do limita za privremene: <strong>{{ $saldo['preostalo_do_limita_90_fmt'] }} {{ $saldo['valuta'] }}</strong></span>
                @else
                    <span class="badge bg-danger">Prekoračen limit {{ number_format((float) ($saldo['limit_privremene_procenat'] ?? 90), 0, ',', '.') }}%</span>
                    <span class="text-muted ms-1">Maks. avans + privremene: {{ $saldo['limit_privremene_iznos_fmt'] }} {{ $saldo['valuta'] }}</span>
                @endif
            </div>
        </div>
        <div class="form-text mt-1 mb-0">{{ $saldo['opis_pravilo'] ?? '' }}</div>
    </div>
@endif
