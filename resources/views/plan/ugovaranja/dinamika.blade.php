@extends('layouts.app')
@section('content')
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
                            <th>Planirana vrednost</th>
                            <th>Status aktivnosti</th>
                            <th>U odobrenoj ponudi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($dinamike as $din)
                            <tr>
                                <td class="small">v{{ $din->verzija_br ?? '-' }}</td>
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
                                    {{ $din->planirana_vrednost_radova ? number_format($din->planirana_vrednost_radova, 2, ',', '.') : '-' }}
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
                            </tr>
                        @empty
                            <tr>
                                <td colspan="15" class="text-center text-muted small">
                                    Nema stavki dinamike povezanih sa ovim planom.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection

