@extends('layouts.app')
@section('content')
@php $canSeeMoney = auth()->user()?->canSeeFinanceSensitiveValues() ?? false; @endphp
<div class="container-fluid mt-3">
    <h4>Stavke dinamike za plan #{{ $plan->id }}</h4>
    <p class="text-muted mb-1">
        Projekat: <strong>{{ $project->name }}</strong>
        @if($plan->grupaRadova)
            — Grupa: {{ $plan->grupaRadova->sifra }} {{ $plan->grupaRadova->naziv }}
        @endif
        @if($plan->vrstaRadova)
            — Vrsta: {{ $plan->vrstaRadova->sifra }} {{ $plan->vrstaRadova->naziv }}
        @endif
        @if($plan->pozicijaRadova)
            — Pozicija: {{ $plan->pozicijaRadova->sifra }} {{ $plan->pozicijaRadova->naziv }}
        @endif
    </p>

    <a href="{{ route('plan-ugovaranja-projekta', $project) }}" class="btn btn-sm btn-outline-secondary mb-3">
        ← Nazad na plan ugovaranja
    </a>

    @if(session('success'))
        <div class="alert alert-success py-2">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger py-2">{{ session('error') }}</div>
    @endif

    <div class="card">
        <div class="card-body p-2">
            <div class="table-responsive">
                <table class="table table-sm table-bordered align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Verzija</th>
                            <th>Šifra</th>
                            <th>Opis radova</th>
                            <th>Kategorija</th>
                            <th>Podpozicija</th>
                            <th>Napomena</th>
                            <th>Početak IR</th>
                            <th>Kraj IR</th>
                            <th>Realni početak</th>
                            <th>Realni kraj</th>
                            <th>Jedinica</th>
                            <th>Količina</th>
                            <th>@if($canSeeMoney) Planirana vrednost @else Vrednost @endif</th>
                            <th>Status aktivnosti</th>
                            <th>U odobrenoj ponudi</th>
                            @if(!empty($canUnlinkDinamika))
                                <th style="min-width: 7rem;">Akcije</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($dinamike as $din)
                            <tr>
                                <td class="small">
                                    <div class="mb-1">@include('dinamika.panel.partials.dopunska-ponuda-badge', ['stavka' => $din, 'compact' => true])</div>
                                    v{{ $din->verzija_br ?? '-' }}
                                </td>
                                <td class="small">{{ $din->sifra ?? $din->sifra_ugovaranja ?? '-' }}</td>
                                <td class="small">{{ \Illuminate\Support\Str::limit($din->opis_radova, 80) }}</td>
                                <td class="small">
                                    @php
                                        $k = implode(' / ', array_filter([
                                            $din->grupaRadova ? ($din->grupaRadova->sifra . ' ' . $din->grupaRadova->naziv) : null,
                                            $din->vrstaRadova ? ($din->vrstaRadova->sifra . ' ' . $din->vrstaRadova->naziv) : null,
                                            $din->pozicijaRadova ? ($din->pozicijaRadova->sifra . ' ' . $din->pozicijaRadova->naziv) : null,
                                        ]));
                                    @endphp
                                    {{ $k ?: '-' }}
                                </td>
                                <td class="small">
                                    @if($din->podpozicijaRadova)
                                        {{ $din->podpozicijaRadova->sifra }} {{ $din->podpozicijaRadova->naziv }}
                                    @else
                                        -
                                    @endif
                                </td>
                                <td class="small">{{ $din->napomene ? \Illuminate\Support\Str::limit($din->napomene, 80) : '-' }}</td>
                                <td class="small">{{ $din->pocetak_ir ? $din->pocetak_ir->format('d.m.Y') : '-' }}</td>
                                <td class="small">{{ $din->kraj_ir ? $din->kraj_ir->format('d.m.Y') : '-' }}</td>
                                <td class="small">{{ $din->realni_pocetak ? $din->realni_pocetak->format('d.m.Y') : '-' }}</td>
                                <td class="small">{{ $din->realni_kraj ? $din->realni_kraj->format('d.m.Y') : '-' }}</td>
                                <td class="small">{{ $din->jedinica_mere ?? '-' }}</td>
                                <td class="small">{{ $din->kolicina ?? '-' }}</td>
                                <td class="small">
                                    @if($canSeeMoney)
                                        {{ $din->planirana_vrednost_radova ? number_format($din->planirana_vrednost_radova, 2, ',', '.') : '-' }}
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="small">
                                    @php
                                        $status = $din->status_aktivnosti ?? 'planirano';
                                        $label = $status;
                                        if ($status === 'planirano') $label = 'Planirano';
                                        elseif ($status === 'u_toku') $label = 'U toku';
                                        elseif ($status === 'zavrseno') $label = 'Završeno';
                                        elseif ($status === 'odlozeno') $label = 'Odloženo';
                                        $badgeClass = 'bg-secondary';
                                        if ($status === 'zavrseno') $badgeClass = 'bg-success';
                                        elseif ($status === 'u_toku') $badgeClass = 'bg-warning text-dark';
                                        elseif ($status === 'odlozeno') $badgeClass = 'bg-danger';
                                    @endphp
                                    <span class="badge {{ $badgeClass }}">{{ $label }}</span>
                                </td>
                                <td class="small">
                                    @if($plan->odobrena_lista_ponuda_id && (int) $din->odobrena_lista_ponuda_id === (int) $plan->odobrena_lista_ponuda_id)
                                        <span class="badge bg-success">da</span>
                                    @else
                                        <span class="badge bg-light text-muted border">ne</span>
                                    @endif
                                </td>
                                @if(!empty($canUnlinkDinamika))
                                    <td class="text-nowrap">
                                        <form method="POST"
                                              action="{{ route('plan-ugovaranja.unlink-dinamika', [$plan, $din]) }}"
                                              onsubmit="return confirm('Skinuti stavku dinamike #{{ $din->id }} sa ovog plana? Stavka dinamike ostaje u sistemu, samo se skida veza sa planom.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">
                                                Skini sa plana
                                            </button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ !empty($canUnlinkDinamika) ? 16 : 15 }}" class="text-center text-muted small">
                                    Nema stavki dinamike povezanih sa ovim planom.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if($dinamike->isNotEmpty() && $canSeeMoney)
                        @php
                            $val = $plan->valuta ?? 'RSD';
                        @endphp
                        <tfoot class="table-secondary">
                            <tr>
                                <td colspan="12" class="text-end small fw-bold">
                                    Zbir planirane vrednosti — stavke <strong>uključene u odobrenu ponudu</strong>
                                    <span class="text-muted fw-normal">({{ (int) $dinamikaBrojUOdnosiUOdobrenojPonudi }} st.)</span>
                                </td>
                                <td class="small fw-bold text-nowrap">
                                    {{ number_format($dinamikaZbirUOdnosiUOdobrenojPonudi, 2, ',', '.') }} {{ $val }}
                                </td>
                                <td colspan="2" class="small text-muted">—</td>
                                @if(!empty($canUnlinkDinamika))
                                    <td></td>
                                @endif
                            </tr>
                            <tr>
                                <td colspan="12" class="text-end small fw-bold">
                                    Zbir planirane vrednosti — stavke sa <strong>potpisivanjem ugovora</strong> (podizvođač)
                                    <span class="text-muted fw-normal">({{ (int) $dinamikaBrojSaUgovoromPodizvodjaca }} st.)</span>
                                </td>
                                <td class="small fw-bold text-nowrap">
                                    {{ number_format($dinamikaZbirSaUgovoromPodizvodjaca, 2, ',', '.') }} {{ $val }}
                                </td>
                                <td colspan="2" class="small text-muted">—</td>
                                @if(!empty($canUnlinkDinamika))
                                    <td></td>
                                @endif
                            </tr>
                            @if($ugovorPodizvodjacVrednost !== null && (float) $ugovorPodizvodjacVrednost > 0)
                                <tr>
                                    <td colspan="12" class="text-end small">
                                        <strong>Ugovor sa podizvođačem</strong> (vrednost na stavci plana / dokument)
                                    </td>
                                    <td class="small fw-bold text-nowrap">
                                        {{ number_format((float) $ugovorPodizvodjacVrednost, 2, ',', '.') }} {{ $val }}
                                    </td>
                                    <td colspan="2" class="small text-muted">—</td>
                                    @if(!empty($canUnlinkDinamika))
                                        <td></td>
                                    @endif
                                </tr>
                            @endif
                        </tfoot>
                    @endif
                </table>
            </div>
            @if($dinamike->isNotEmpty())
                <p class="small text-muted mb-0 mt-2 px-1">
                    <strong>U odobrenoj ponudi:</strong> stavke čiji je <code>odobrena_lista_ponuda_id</code> isti kao na planu.
                    <strong>Sa ugovorom (dinamika):</strong> stavke sa unetim datumom <strong>Potpisivanje ugovora</strong>.
                    Treći red (ako postoji) je vrednost sa poslednjeg <strong>UgovorPodizvodjac</strong> zapisa na ovoj stavci plana.
                </p>
            @endif
        </div>
    </div>
</div>
@endsection

