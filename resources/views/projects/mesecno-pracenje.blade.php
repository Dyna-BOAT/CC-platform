@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h3 class="mb-0">📅 Mesečno praćenje projekta — {{ $project->name }}</h3>
            <div class="text-muted small">
                Stranica za mesečni pregled (popunjavanje po šablonu).
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('projects.overview', $project) }}" class="btn btn-outline-secondary btn-sm">
                ← Nazad na projekat
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    <div class="row g-3">
        <div class="col-12 col-lg-4">
            <div class="card">
                <div class="card-header bg-light">
                    <strong>Izaberi mesec</strong>
                </div>
                <div class="card-body">
                    <form method="GET" action="{{ route('projects.mesecno-pracenje', $project) }}" class="row g-2">
                        <div class="col-6">
                            <label class="form-label small mb-1">Godina</label>
                            <input type="number" name="year" class="form-control form-control-sm" value="{{ (int)($year ?? date('Y')) }}" min="2000" max="2100">
                        </div>
                        <div class="col-6">
                            <label class="form-label small mb-1">Mesec</label>
                            <select name="month" class="form-select form-select-sm">
                                @php $mNames = [1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'Maj',6=>'Jun',7=>'Jul',8=>'Avg',9=>'Sep',10=>'Okt',11=>'Nov',12=>'Dec']; @endphp
                                @foreach($mNames as $mi => $ml)
                                    <option value="{{ $mi }}" @selected((int)($month ?? 1) === (int)$mi)>{{ $ml }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <button class="btn btn-outline-primary btn-sm w-100">Otvori</button>
                        </div>
                    </form>

                    <hr>
                    <div class="small text-muted mb-2">Postojeći unosi</div>
                    <div class="d-flex flex-column gap-1">
                        @forelse(($entries ?? []) as $e)
                            <a class="btn btn-outline-secondary btn-sm text-start"
                               href="{{ route('projects.mesecno-pracenje', [$project, 'year' => (int)$e->year, 'month' => (int)$e->month]) }}">
                                {{ str_pad((string)$e->month, 2, '0', STR_PAD_LEFT) }}/{{ $e->year }}
                                <span class="text-muted">— {{ $e->updated_at?->format('d.m.Y') }}</span>
                            </a>
                        @empty
                            <div class="text-muted small">Nema unosa.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-8">
            <script>
                window.__ganttAutofill = @json($ganttAutofill ?? []);
            </script>
            <form method="POST" action="{{ route('projects.mesecno-pracenje.save', $project) }}">
                @csrf
                @method('PUT')
                <input type="hidden" name="year" value="{{ (int)($year ?? date('Y')) }}">
                <input type="hidden" name="month" value="{{ (int)($month ?? date('n')) }}">

                <div class="card">
                    <div class="card-header bg-light">
                        <strong>2. Mesečno praćenje — {{ str_pad((string)($month ?? ''), 2, '0', STR_PAD_LEFT) }}/{{ $year ?? '' }}</strong>
                    </div>
                    <div class="card-body p-0">
                        <table class="table table-bordered mb-0 align-middle">
                            <tbody>
                                <tr class="table-warning">
                                    <td colspan="2" class="fw-bold">2. MESEČNO PRAĆENJE</td>
                                </tr>
                                <tr>
                                    <td style="width:35%" class="fw-semibold text-muted">Tim na projektu – UNETI STRUKTURU PROJEKTA</td>
                                    <td>
                                        <textarea name="tim_struktura" class="form-control form-control-sm" rows="3">{{ old('tim_struktura', $entry->tim_struktura ?? '') }}</textarea>
                                        <div class="mt-2">
                                            @php
                                                $ts = $teamSummary ?? [];
                                                $stats = $ts['stats'] ?? [];
                                            @endphp
                                            <div class="d-flex flex-wrap gap-2 mb-2">
                                                <span class="badge bg-secondary">U matrici: {{ (int)($stats['total_matrix'] ?? 0) }}</span>
                                                <span class="badge bg-success">Na projektu: {{ (int)($stats['active_count'] ?? 0) }}</span>
                                                <span class="badge bg-primary">Došlo u mesecu: {{ (int)($stats['arrived_count'] ?? 0) }}</span>
                                                <span class="badge bg-warning text-dark">Otišlo u mesecu: {{ (int)($stats['left_count'] ?? 0) }}</span>
                                            </div>
                                            <div class="small text-muted mb-2">
                                                Pregled za {{ str_pad((string)($month ?? ''), 2, '0', STR_PAD_LEFT) }}/{{ $year ?? '' }}
                                                (iz <a href="{{ route('projects.communication-plan', $project) }}">matrice komunikacije</a>):
                                            </div>

                                            <div class="mb-3">
                                                <div class="border rounded p-2 bg-white">
                                                    <div class="fw-semibold small mb-2">Trenutno na projektu po poziciji</div>
                                                    @forelse(($ts['active_by_position'] ?? []) as $group)
                                                        <div class="mb-2">
                                                            <div class="fw-semibold small">
                                                                {{ $group['position'] }}
                                                                <span class="text-muted">({{ $group['count'] }})</span>
                                                            </div>
                                                            <div class="small text-muted">
                                                                @foreach($group['members'] as $m)
                                                                    <span class="d-inline-block me-2 mb-1">
                                                                        <span class="text-dark">{{ $m['name'] }}</span>
                                                                        @if(!empty($m['company_name']))
                                                                            <span class="text-muted">— {{ $m['company_name'] }}</span>
                                                                        @endif
                                                                    </span>@if(!$loop->last),@endif
                                                                @endforeach
                                                            </div>
                                                        </div>
                                                    @empty
                                                        <div class="text-muted small">Nema aktivnih članova tima u matrici.</div>
                                                    @endforelse
                                                </div>
                                            </div>

                                            <div class="row g-2">
                                                <div class="col-12 col-md-6">
                                                    <div class="border rounded p-2 bg-light">
                                                        <div class="fw-semibold small mb-1">
                                                            Došli na projekat u mesecu ({{ (int)($stats['arrived_count'] ?? 0) }})
                                                        </div>
                                                        @forelse(($ts['arrived_by_position'] ?? []) as $group)
                                                            <div class="small mb-2">
                                                                <span class="fw-semibold">{{ $group['position'] }}</span>
                                                                <span class="text-muted">({{ $group['count'] }})</span>:
                                                                @foreach($group['members'] as $m)
                                                                    {{ $m['name'] }}
                                                                    @if(!empty($m['date']))
                                                                        <span class="text-muted">({{ $m['date'] }})</span>
                                                                    @endif
                                                                    @if(!$loop->last), @endif
                                                                @endforeach
                                                            </div>
                                                        @empty
                                                            <div class="text-muted small">Nema novih unosa u matrici u ovom mesecu.</div>
                                                        @endforelse
                                                    </div>
                                                </div>
                                                <div class="col-12 col-md-6">
                                                    <div class="border rounded p-2 bg-light">
                                                        <div class="fw-semibold small mb-1">
                                                            Otišli sa projekta u mesecu ({{ (int)($stats['left_count'] ?? 0) }})
                                                        </div>
                                                        @forelse(($ts['left_by_position'] ?? []) as $group)
                                                            <div class="small mb-2">
                                                                <span class="fw-semibold">{{ $group['position'] }}</span>
                                                                <span class="text-muted">({{ $group['count'] }})</span>:
                                                                @foreach($group['members'] as $m)
                                                                    {{ $m['name'] }}
                                                                    @if(!empty($m['date']))
                                                                        <span class="text-muted">({{ $m['date'] }})</span>
                                                                    @endif
                                                                    @if(!$loop->last), @endif
                                                                @endforeach
                                                            </div>
                                                        @empty
                                                            <div class="text-muted small">Nema označenih odlazaka u ovom mesecu.</div>
                                                        @endforelse
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="small text-muted mt-1">
                                                „Došli“ = novi unos u matrici u mesecu. „Otišli“ = čekirano <em>Nije više na projektu</em> u tom mesecu.
                                                Više lica na istoj poziciji prikazana su zbirno.
                                            </div>
                                        </div>
                                    </td>
                                </tr>

                                <tr class="table-info">
                                    <td colspan="2" class="fw-bold">2.A Korektivne mere projekta (mesečni unos)</td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-muted">Preuzmi iz Gantt dijagrama</td>
                                    <td>
                                        <div class="d-flex flex-wrap align-items-center gap-2">
                                            <button type="button" class="btn btn-outline-primary btn-sm" id="btnFillFromGantt">Popuni iz Gantt-a</button>
                                            <span class="small text-muted">
                                                Predlog: PU={{ number_format((float)($ganttAutofill['pu_value_plan'] ?? 0), 0, ',', '.') }},
                                                plan={{ number_format((float)($ganttAutofill['plan_percent'] ?? 0), 1, ',', '.') }}%,
                                                real={{ number_format((float)($ganttAutofill['real_percent'] ?? 0), 1, ',', '.') }}%,
                                                Napl={{ number_format((float)($ganttAutofill['naplaceno'] ?? 0), 0, ',', '.') }},
                                                Ispl={{ number_format((float)($ganttAutofill['isplaceno'] ?? 0), 0, ',', '.') }},
                                                Avans={{ number_format((float)($ganttAutofill['avans'] ?? 0), 0, ',', '.') }}
                                            </span>
                                        </div>
                                        <div class="small text-muted mt-1">
                                            Popunjava polja <strong>Kašnjenje</strong>, <strong>Kritične pozicije</strong>, <strong>Plan realizacija i troškova</strong> i <strong>Cash-flow</strong> za izabrani mesec. Ručni unos možeš posle da dopuniš.
                                        </div>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-muted">Datum početka radova (zapisnik o primopredaji gradilišta)</td>
                                    <td>
                                        <input type="date" name="datum_pocetka_radova" class="form-control form-control-sm"
                                               value="{{ old('datum_pocetka_radova', optional($entry?->datum_pocetka_radova)->format('Y-m-d')) }}">
                                    </td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-muted">MEĐUROKOVI definisani ugovorom i ugovorima podizvođača</td>
                                    <td>
                                        <textarea name="medjurokovi" class="form-control form-control-sm" rows="3">{{ old('medjurokovi', $entry->medjurokovi ?? '') }}</textarea>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-muted">Kašnjenje u realizaciji (broj dana)</td>
                                    <td>
                                        <input type="number" name="kasnjenje_dana" class="form-control form-control-sm" value="{{ old('kasnjenje_dana', $entry->kasnjenje_dana ?? '') }}">
                                    </td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-muted">Kritične pozicije u realizaciji dinamike radova (opis)</td>
                                    <td>
                                        <textarea name="kriticne_pozicije" class="form-control form-control-sm" rows="2">{{ old('kriticne_pozicije', $entry->kriticne_pozicije ?? '') }}</textarea>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-muted">Plan realizacija i troškova (status/%/mesec)</td>
                                    <td>
                                        <textarea name="plan_realizacija_i_troskova" class="form-control form-control-sm" rows="2">{{ old('plan_realizacija_i_troskova', $entry->plan_realizacija_i_troskova ?? '') }}</textarea>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-muted">Cash-flow — planirana realizacija</td>
                                    <td>
                                        <textarea name="cash_flow_planirana" class="form-control form-control-sm" rows="2">{{ old('cash_flow_planirana', $entry->cash_flow_planirana ?? '') }}</textarea>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-muted">Cash-flow — ostvarena realizacija</td>
                                    <td>
                                        <textarea name="cash_flow_ostvarena" class="form-control form-control-sm" rows="2">{{ old('cash_flow_ostvarena', $entry->cash_flow_ostvarena ?? '') }}</textarea>
                                    </td>
                                </tr>

                                <tr class="table-info">
                                    <td colspan="2" class="fw-bold">2.B Elementi koji mogu uticati na poboljšanje dinamike radova</td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-muted">Korekcija tehnologije</td>
                                    <td><textarea name="b_dinamika_korekcija_tehnologije" class="form-control form-control-sm" rows="2">{{ old('b_dinamika_korekcija_tehnologije', $entry->b_dinamika_korekcija_tehnologije ?? '') }}</textarea></td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-muted">Izmena materijalizacije</td>
                                    <td><textarea name="b_dinamika_izmena_materijalizacije" class="form-control form-control-sm" rows="2">{{ old('b_dinamika_izmena_materijalizacije', $entry->b_dinamika_izmena_materijalizacije ?? '') }}</textarea></td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-muted">Broj izvršilaca — pozicija</td>
                                    <td>
                                        <div class="row g-2">
                                            <div class="col-8">
                                                <input type="text" name="b_dinamika_broj_izvrsilaca_pozicija" class="form-control form-control-sm"
                                                       value="{{ old('b_dinamika_broj_izvrsilaca_pozicija', $entry->b_dinamika_broj_izvrsilaca_pozicija ?? '') }}">
                                            </div>
                                            <div class="col-4">
                                                <input type="number" name="b_dinamika_broj_izvrsilaca" class="form-control form-control-sm"
                                                       value="{{ old('b_dinamika_broj_izvrsilaca', $entry->b_dinamika_broj_izvrsilaca ?? '') }}" placeholder="broj">
                                            </div>
                                        </div>
                                    </td>
                                </tr>

                                <tr class="table-info">
                                    <td colspan="2" class="fw-bold">2.C Elementi koji mogu uticati na poboljšanje poslovnog rezultata</td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-muted">Korekcija tehnologije</td>
                                    <td><textarea name="c_poslovni_korekcija_tehnologije" class="form-control form-control-sm" rows="2">{{ old('c_poslovni_korekcija_tehnologije', $entry->c_poslovni_korekcija_tehnologije ?? '') }}</textarea></td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-muted">Izmena materijalizacije</td>
                                    <td><textarea name="c_poslovni_izmena_materijalizacije" class="form-control form-control-sm" rows="2">{{ old('c_poslovni_izmena_materijalizacije', $entry->c_poslovni_izmena_materijalizacije ?? '') }}</textarea></td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-muted">Prevremeno ugovaranje pozicija / validacija pozicija</td>
                                    <td><textarea name="c_poslovni_prevremeno_ugovaranje" class="form-control form-control-sm" rows="2">{{ old('c_poslovni_prevremeno_ugovaranje', $entry->c_poslovni_prevremeno_ugovaranje ?? '') }}</textarea></td>
                                </tr>

                                <tr class="table-info">
                                    <td colspan="2" class="fw-bold">2.D Stanje radova u periodu</td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-muted">Period od / do</td>
                                    <td>
                                        <div class="row g-2">
                                            <div class="col-6">
                                                <input type="date" name="period_od" class="form-control form-control-sm"
                                                       value="{{ old('period_od', optional($entry?->period_od)->format('Y-m-d')) }}">
                                            </div>
                                            <div class="col-6">
                                                <input type="date" name="period_do" class="form-control form-control-sm"
                                                       value="{{ old('period_do', optional($entry?->period_do)->format('Y-m-d')) }}">
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-muted">BZO — praćenje (izveštaji, kada izdati)</td>
                                    <td><textarea name="d_bzo_pracenje" class="form-control form-control-sm" rows="2">{{ old('d_bzo_pracenje', $entry->d_bzo_pracenje ?? '') }}</textarea></td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-muted">Kontrola kvaliteta (vrsta radova / broj izveštaja / smernice)</td>
                                    <td><textarea name="d_kvalitet_vrsta_broj_smernice" class="form-control form-control-sm" rows="2">{{ old('d_kvalitet_vrsta_broj_smernice', $entry->d_kvalitet_vrsta_broj_smernice ?? '') }}</textarea></td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-muted">Dinamika — status + kritične pozicije</td>
                                    <td><textarea name="d_dinamika_status_kriticne" class="form-control form-control-sm" rows="2">{{ old('d_dinamika_status_kriticne', $entry->d_dinamika_status_kriticne ?? '') }}</textarea></td>
                                </tr>

                                <tr class="table-info">
                                    <td colspan="2" class="fw-bold">2.E Projektna dokumentacija – u fazi izvođenja (RFI/RFC)</td>
                                </tr>
                                <tr>
                                    <td class="fw-semibold text-muted">Napomena</td>
                                    <td>
                                        <div class="text-muted small mb-2">
                                            Ovaj deo će se automatski popunjavati iz posebne liste RFI/RFC (radićemo posle ovog).
                                        </div>
                                        <textarea name="e_note" class="form-control form-control-sm" rows="2">{{ old('e_note', $entry->e_note ?? '') }}</textarea>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <div class="card-footer bg-white d-flex justify-content-end">
                        <button class="btn btn-primary btn-sm">Sačuvaj</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const btn = document.getElementById('btnFillFromGantt');
    if (!btn) return;
    btn.addEventListener('click', function () {
        const a = window.__ganttAutofill || {};

        const kasnjenje = document.querySelector('input[name="kasnjenje_dana"]');
        const kriticne = document.querySelector('textarea[name="kriticne_pozicije"]');
        const planRT = document.querySelector('textarea[name="plan_realizacija_i_troskova"]');
        const cfPlan = document.querySelector('textarea[name="cash_flow_planirana"]');
        const cfReal = document.querySelector('textarea[name="cash_flow_ostvarena"]');

        if (kasnjenje && (kasnjenje.value === '' || kasnjenje.value === null)) {
            // Kašnjenje: za 1. iteraciju nema pouzdanog dana iz gantta; ostavljamo prazno.
        }

        if (kriticne) {
            const lines = (a.kriticne_pozicije || []).map(String);
            if (kriticne.value.trim() === '' && lines.length) {
                kriticne.value = lines.join('\n');
            }
        }

        if (planRT && planRT.value.trim() === '') {
            const pu = Number(a.pu_value_plan || 0);
            const pp = Number(a.plan_percent || 0);
            const rp = Number(a.real_percent || 0);
            planRT.value = `Status radova: plan ${pp.toFixed(1)}% / real ${rp.toFixed(1)}% (PU ~ ${Math.round(pu)})`;
        }

        if (cfPlan && cfPlan.value.trim() === '') {
            const pu = Number(a.pu_value_plan || 0);
            const av = Number(a.avans || 0);
            cfPlan.value = `PU (plan) ~ ${Math.round(pu)}; Plan avansa ~ ${Math.round(av)}`;
        }
        if (cfReal && cfReal.value.trim() === '') {
            const napl = Number(a.naplaceno || 0);
            const ispl = Number(a.isplaceno || 0);
            cfReal.value = `Naplaćeno ~ ${Math.round(napl)}; Isplaćeno ~ ${Math.round(ispl)}`;
        }
    });
});
</script>
@endpush

