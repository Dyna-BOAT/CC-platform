@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<div class="container-fluid py-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="mb-0">Predmer draft → predlog dinamike</h4>
            <div class="text-muted small">
                Projekat: <strong>{{ $project->name }}</strong>
                | Draft #{{ $draft->id }}
                | Status: <span class="badge bg-secondary">{{ $draft->status }}</span>
                @if($draft->dinamika_verzija_br)
                    | Dinamika v{{ $draft->dinamika_verzija_br }}
                @endif
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('dinamika.predmer-prepare', $project) }}" class="btn btn-outline-secondary btn-sm">← Izbor sheet-ova</a>
            <a href="{{ route('dinamika.manage', $project) }}" class="btn btn-outline-dark btn-sm">Dinamika</a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    @php
        $stavke = $matchedRows;
        $total = count($stavke);
        $byTip = ['rad' => 0, 'materijal' => 0, 'radimaterijal' => 0];
        $aiStats = $meta['ai_stats'] ?? null;
        foreach ($stavke as $r) {
            $t = $r['tip_angazovanja'] ?? 'radimaterijal';
            if (isset($byTip[$t])) $byTip[$t]++;
        }
        $vrsteByGrupa = ($vrsteRadova ?? collect())->groupBy('grupa_radova_id');
        $pozicijeByVrsta = ($pozicijeRadova ?? collect())->groupBy('vrsta_radova_id');
    @endphp

    @if(!empty($meta['ai_agent']) && $meta['ai_agent'] !== 'none')
        <div class="alert alert-secondary py-2 small">
            AI agent: <strong>{{ $meta['ai_agent'] }}</strong>
            @if(!empty($meta['ai_model']))
                ({{ $meta['ai_model'] }})
            @endif
            @if($aiStats)
                — uspešno {{ $aiStats['ok'] ?? 0 }}, greška {{ $aiStats['failed'] ?? 0 }}
                @if(!empty($aiStats['skipped_over_limit']))
                    , preskočeno (limit) {{ $aiStats['skipped_over_limit'] }}
                @endif
            @endif
            <span class="d-block mt-1 text-muted">
                Napomena: prvi deo pre zareza = faza podugovaranja. AI predlog kategorije je informativan dok ne odobrite novu u šifarniku.
            </span>
        </div>
    @endif

    <div class="alert alert-info py-2 small">
        Stavki za dinamiku: <strong>{{ $total }}</strong>
        (samo tip <code>stavka</code>). JM i količina se prenose u dinamiku; možeš ih izmeniti pre predloga.
        Tipovi: Rad {{ $byTip['rad'] }} · Materijal {{ $byTip['materijal'] }} · RiM {{ $byTip['radimaterijal'] }}.
        @if(!empty($meta['loaded_sheets']))
            <span class="d-block mt-1">Sheet-ovi:
                @foreach($meta['loaded_sheets'] as $name => $cnt)
                    <span class="badge bg-light text-dark me-1">{{ $name }} ({{ $cnt }})</span>
                @endforeach
            </span>
        @endif
    </div>

    <form method="POST" action="{{ route('dinamika.predmer-prepare.propose', [$project, $draft]) }}" id="predmer-propose-form">
        @csrf

        <div class="d-flex flex-wrap gap-2 mb-3 align-items-center">
            <button type="button" class="btn btn-sm btn-outline-secondary" id="sel-all">Označi sve</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="sel-none">Poništi</button>
            <button type="button" class="btn btn-sm btn-outline-secondary" id="sel-create">Samo „kreiraj”</button>
            <span class="vr mx-1"></span>
            <span class="small text-muted">Bulk tip za označene:</span>
            <button type="button" class="btn btn-sm btn-outline-primary js-bulk-tip" data-tip="rad">Rad</button>
            <button type="button" class="btn btn-sm btn-outline-warning js-bulk-tip" data-tip="materijal">Materijal</button>
            <button type="button" class="btn btn-sm btn-outline-success js-bulk-tip" data-tip="radimaterijal">RiM</button>
            <button type="submit" class="btn btn-primary btn-sm ms-auto"
                    onclick="return confirm('Kreirati novu draft verziju dinamike od označenih stavki?');">
                Generiši predlog dinamike
            </button>
        </div>

        @if($draft->status === 'proposed' && $draft->dinamika_verzija_br)
            <div class="alert alert-warning py-2 small">
                Ovaj draft je već predložen kao dinamika <strong>v{{ $draft->dinamika_verzija_br }}</strong>.
                <a href="{{ route('dinamika.manage', ['project' => $project->id, 'verzija' => $draft->dinamika_verzija_br]) }}">Otvori verziju</a>
                — ponovno slanje kreira <em>novu</em> verziju.
            </div>
        @endif

        <div class="table-responsive border rounded" style="max-height: 70vh; overflow:auto;">
            <table class="table table-sm table-striped align-middle mb-0" style="font-size: 12px;">
                <thead class="table-light sticky-top">
                    <tr>
                        <th style="width:36px;"></th>
                        <th>#</th>
                        <th>Grupa</th>
                        <th>Šifra</th>
                        <th>Opis</th>
                        <th>JM</th>
                        <th style="min-width:100px;">Količina</th>
                        <th style="min-width:130px;">Tip (Rad/Mat/RiM)</th>
                        <th style="min-width:120px;">Akcija</th>
                        <th style="min-width:160px;">Napomena (faza, …)</th>
                        <th style="min-width:130px;">Vrsta</th>
                        <th style="min-width:130px;">Pozicija</th>
                        <th>AI</th>
                        <th>Match dinamika</th>
                        <th>Score</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($stavke as $row)
                    @php
                        $idx = (int) ($row['_idx'] ?? 0);
                        $tip = $row['tip_angazovanja'] ?? 'radimaterijal';
                        $action = $row['match_action'] ?? 'create';
                        $score = (int) ($row['match_score'] ?? 0);
                        $grupaId = (int) ($row['grupa_radova_id'] ?? 0);
                        $vrstaId = (int) ($row['vrsta_radova_id'] ?? 0);
                        $pozId = (int) ($row['pozicija_radova_id'] ?? 0);
                        $napomenaVal = trim((string) ($row['napomene'] ?? ''));
                        $aiStatus = $row['ai_status'] ?? '';
                        $aiPredlog = $row['ai_predlog_nova_kategorija'] ?? '';
                    @endphp
                    <tr>
                        <td>
                            <input type="checkbox" class="form-check-input js-row-sel" name="selected[]" value="{{ $idx }}"
                                   data-action="{{ $action }}" checked>
                        </td>
                        <td class="text-muted">{{ $row['sort_index'] ?? ($idx + 1) }}</td>
                        <td>
                            <div>{{ \Illuminate\Support\Str::limit($row['grupa_radova'] ?? '—', 28) }}</div>
                            <div class="text-muted">id {{ $row['grupa_radova_id'] ?? '—' }}</div>
                        </td>
                        <td>{{ $row['sifra'] ?? $row['redni_broj_pozicije'] ?? '' }}</td>
                        <td title="{{ $row['opis_aktivnosti'] ?? '' }}">{{ \Illuminate\Support\Str::limit($row['opis_aktivnosti'] ?? '', 70) }}</td>
                        <td>
                            <input type="text"
                                   name="rows[{{ $idx }}][jedinica_mere]"
                                   class="form-control form-control-sm"
                                   value="{{ $row['jedinica_mere'] ?? '' }}"
                                   maxlength="50"
                                   placeholder="JM"
                                   style="min-width:70px;">
                        </td>
                        <td>
                            @php
                                $kolVal = $row['kolicina_final'] ?? $row['kolicina'] ?? '';
                                if (is_float($kolVal) || is_int($kolVal)) {
                                    $kolVal = rtrim(rtrim(number_format((float) $kolVal, 3, ',', ''), '0'), ',');
                                }
                            @endphp
                            <input type="text"
                                   name="rows[{{ $idx }}][kolicina]"
                                   class="form-control form-control-sm"
                                   value="{{ $kolVal }}"
                                   placeholder="0"
                                   style="min-width:90px;">
                        </td>
                        <td>
                            <select name="rows[{{ $idx }}][tip_angazovanja]" class="form-select form-select-sm js-tip">
                                <option value="rad" @selected($tip === 'rad')>Rad</option>
                                <option value="materijal" @selected($tip === 'materijal')>Materijal</option>
                                <option value="radimaterijal" @selected($tip === 'radimaterijal')>RiM</option>
                            </select>
                        </td>
                        <td>
                            <select name="rows[{{ $idx }}][match_action]" class="form-select form-select-sm js-action">
                                <option value="create" @selected($action === 'create')>Kreiraj novo</option>
                                <option value="link" @selected($action === 'link') @disabled(empty($row['match_dinamika_id']))>Poveži postojeće</option>
                                <option value="skip" @selected($action === 'skip')>Preskoči</option>
                            </select>
                            @if(!empty($row['match_dinamika_id']))
                                <input type="hidden" name="rows[{{ $idx }}][match_dinamika_id]" value="{{ $row['match_dinamika_id'] }}">
                            @endif
                        </td>
                        <td>
                            <textarea name="rows[{{ $idx }}][napomene]"
                                      class="form-control form-control-sm"
                                      rows="2"
                                      placeholder="Faza 1, lokacija…"
                                      style="min-width:150px;font-size:11px;">{{ $napomenaVal }}</textarea>
                            @if($aiPredlog !== '')
                                <div class="small text-info mt-1" title="Predlog nove kategorije">{{ \Illuminate\Support\Str::limit($aiPredlog, 40) }}</div>
                            @endif
                        </td>
                        <td>
                            <select name="rows[{{ $idx }}][vrsta_radova_id]"
                                    class="form-select form-select-sm js-vrsta"
                                    data-grupa="{{ $grupaId }}"
                                    style="min-width:120px;">
                                <option value="">—</option>
                                @foreach(($vrsteByGrupa->get($grupaId) ?? []) as $v)
                                    <option value="{{ $v->id }}" @selected($vrstaId === (int) $v->id)>
                                        {{ \Illuminate\Support\Str::limit($v->naziv, 28) }}
                                    </option>
                                @endforeach
                            </select>
                        </td>
                        <td>
                            <select name="rows[{{ $idx }}][pozicija_radova_id]"
                                    class="form-select form-select-sm js-pozicija"
                                    data-vrsta="{{ $vrstaId }}"
                                    style="min-width:120px;">
                                <option value="">—</option>
                                @foreach(($pozicijeByVrsta->get($vrstaId) ?? []) as $p)
                                    <option value="{{ $p->id }}" @selected($pozId === (int) $p->id)>
                                        {{ \Illuminate\Support\Str::limit($p->naziv, 28) }}
                                    </option>
                                @endforeach
                            </select>
                        </td>
                        <td class="small">
                            @if($aiStatus === 'ok')
                                <span class="badge bg-success" title="confidence {{ $row['ai_confidence'] ?? '?' }}">OK</span>
                            @elseif($aiStatus === 'failed')
                                <span class="badge bg-danger" title="{{ $row['ai_note'] ?? '' }}">fail</span>
                            @elseif($aiStatus !== '')
                                <span class="badge bg-light text-dark">{{ $aiStatus }}</span>
                            @else
                                <span class="text-muted">—</span>
                            @endif
                        </td>
                        <td class="small">
                            @if(!empty($row['match_label']))
                                {{ $row['match_label'] }}
                            @else
                                <span class="text-muted">nema</span>
                            @endif
                        </td>
                        <td>
                            <span class="badge {{ $score >= 75 ? 'bg-success' : ($score >= 40 ? 'bg-warning text-dark' : 'bg-light text-dark') }}">
                                {{ $score }}
                            </span>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="15" class="text-muted p-3">Nema stavki tipa „stavka” u draftu.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </form>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const sels = () => [...document.querySelectorAll('.js-row-sel')];
    document.getElementById('sel-all')?.addEventListener('click', () => sels().forEach(c => c.checked = true));
    document.getElementById('sel-none')?.addEventListener('click', () => sels().forEach(c => c.checked = false));
    document.getElementById('sel-create')?.addEventListener('click', () => {
        sels().forEach(c => { c.checked = c.dataset.action === 'create'; });
    });
    document.querySelectorAll('.js-bulk-tip').forEach(btn => {
        btn.addEventListener('click', () => {
            const tip = btn.dataset.tip;
            sels().filter(c => c.checked).forEach(c => {
                const row = c.closest('tr');
                const tipEl = row?.querySelector('.js-tip');
                if (tipEl) tipEl.value = tip;
            });
        });
    });
});
</script>
@endsection
