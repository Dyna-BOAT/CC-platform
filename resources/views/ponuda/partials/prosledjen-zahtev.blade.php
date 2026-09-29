@php
    $obradjen = filled($ponuda->prosledjeno_obradi_at ?? null);
    $status = $ponuda->saglasnost_status ?? null;
    $canAdjust = $obradjen && \App\Support\UpitObradaAccess::canAdjust($ponuda);
    $canInvestor = $status === 'ceka_investitora' && \App\Support\UpitObradaAccess::canRecordInvestor($ponuda);
@endphp
@if($obradjen)
    <details class="small">
        <summary class="btn btn-outline-secondary btn-sm">Prosleđen zahtev</summary>
        <div class="border rounded p-2 mt-1 bg-light" style="min-width: 16rem;">
            @if($status === 'saglasnost')
                <span class="badge bg-success">Saglasnost investitora</span>
            @elseif($status === 'komentar')
                <span class="badge bg-warning text-dark">Komentar investitora</span>
            @elseif($status === 'ceka_investitora')
                <span class="badge text-bg-info">Čeka saglasnost investitora</span>
            @else
                <span class="badge text-bg-secondary">Na obradi</span>
            @endif

            @if(filled($ponuda->prilagodjena_ponuda))
                <div class="mt-2"><span class="fw-semibold">Prilagođena ponuda:</span> {{ $ponuda->prilagodjena_ponuda }}</div>
            @endif
            @if(filled($ponuda->investitor_komentar))
                <div class="mt-1"><span class="fw-semibold">{{ $status === 'saglasnost' ? 'Uz saglasnost:' : 'Komentar:' }}</span> {{ $ponuda->investitor_komentar }}</div>
            @endif
            @if($ponuda->nabavka_zatrazena_at)
                <div class="mt-1 text-success">Nabavka je obaveštena {{ $ponuda->nabavka_zatrazena_at->format('d.m.Y H:i') }}.</div>
            @endif

            @if($canAdjust && $status !== 'saglasnost')
                <form method="POST" action="{{ route('ponude.saglasnost-investitora', $ponuda) }}" class="mt-2">
                    @csrf
                    <label class="form-label mb-1">Prilagođena ponuda</label>
                    <textarea name="prilagodjena_ponuda" class="form-control form-control-sm" rows="3" maxlength="10000" required>{{ $ponuda->prilagodjena_ponuda }}</textarea>
                    <button type="submit" class="btn btn-outline-dark btn-sm mt-1">Prosledi na saglasnost investitoru</button>
                </form>
            @endif

            @if($canInvestor)
                <form method="POST" action="{{ route('ponude.saglasnost-investitora.odgovor', $ponuda) }}" class="mt-2">
                    @csrf
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="odluka" value="saglasnost" id="saglasnost-{{ $ponuda->id }}" required>
                        <label class="form-check-label" for="saglasnost-{{ $ponuda->id }}">Saglasnost</label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="radio" name="odluka" value="komentar" id="komentar-{{ $ponuda->id }}">
                        <label class="form-check-label" for="komentar-{{ $ponuda->id }}">Komentar</label>
                    </div>
                    <textarea name="investitor_komentar" class="form-control form-control-sm mt-1" rows="3" maxlength="10000" placeholder="Komentar investitora"></textarea>
                    <button type="submit" class="btn btn-outline-dark btn-sm mt-1">Sačuvaj odgovor investitora</button>
                </form>
            @endif

            @if($canAdjust && $status === 'saglasnost')
                <form method="POST" action="{{ route('ponude.ponuda-iz-nabavke', $ponuda) }}" class="mt-2"
                      onsubmit="return confirm('Obavestiti nabavku da potraži konkretnu ponudu?');">
                    @csrf
                    <button type="submit" class="btn btn-outline-dark btn-sm">Potraži ponudu iz nabavke</button>
                </form>
                @if($ponuda->project_id)
                    <a class="btn btn-link btn-sm px-0" href="{{ route('plan-nabavka.project.show', $ponuda->project_id) }}">Plan nabavke</a>
                @endif
            @endif
        </div>
    </details>
@endif
