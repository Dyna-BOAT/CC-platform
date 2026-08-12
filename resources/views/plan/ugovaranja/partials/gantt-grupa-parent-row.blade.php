{{-- Parent red harmonike: grupa radova sa više PU / kooperanata --}}
@php
    $grupaId = $group['grupa_id'] ?? null;
    $grupaNaziv = $group['naziv'] ?? 'N/A';
    $groupKey = $group['key'] ?? ('g'.$grupaId);
    $itemCount = (int) ($group['count'] ?? 0);
    $koopCount = (int) ($group['kooperanti_count'] ?? 0);
    $sumByValuta = $group['sum_by_valuta'] ?? [];
    $minPoc = $group['min_pocetak'] ?? null;
    $maxKraj = $group['max_kraj'] ?? null;
    $expanded = !empty($group['expanded']);

    $groupLeft = 0;
    $groupWidth = 0;
    $trajanjeGrupe = 0;
    if ($minPoc && $maxKraj && $totalDays > 0) {
        $trajanjeGrupe = $minPoc->diffInDays($maxKraj);
        $groupLeft = ($minDate->diffInDays($minPoc, false) / $totalDays) * 100;
        $groupWidth = max(0.5, ($trajanjeGrupe / $totalDays) * 100);
    }
@endphp
<tr class="gantt-grupa-parent table-secondary" data-gantt-grupa="{{ $groupKey }}">
    <td style="position: sticky; left: 0; background: #e9ecef; z-index: 5; color: #333;">
        <button type="button"
                class="btn btn-sm btn-outline-secondary py-0 px-1 me-1 js-gantt-grupa-toggle"
                data-gantt-grupa="{{ $groupKey }}"
                aria-expanded="{{ $expanded ? 'true' : 'false' }}"
                title="Prikaži/sakrij kooperante">
            {{ $expanded ? '▼' : '▶' }}
        </button>
        <strong
            class="js-grupa-open"
            style="color: #333; cursor:pointer; text-decoration: underline;"
            data-bs-toggle="modal"
            data-bs-target="#grupaStavkeModal"
            data-grupa-id="{{ $grupaId }}"
            data-grupa-naziv="{{ e($grupaNaziv) }}"
        >{{ $grupaNaziv }}</strong>
        <span class="badge bg-dark ms-1" style="font-size: 10px;">{{ $itemCount }} stavk{{ $itemCount === 1 ? 'a' : ($itemCount < 5 ? 'e' : 'i') }}</span>
        @if($koopCount > 0)
            <span class="badge bg-primary ms-1" style="font-size: 10px;">{{ $koopCount }} kooperant{{ $koopCount === 1 ? '' : 'a' }}</span>
        @endif
    </td>
    <td style="position: sticky; left: 250px; background: #e9ecef; z-index: 4; color: #333;">
        <small class="text-muted">{{ $koopCount > 0 ? ($koopCount.' kooperant'.($koopCount === 1 ? '' : 'a')) : '—' }}</small>
        @if(!empty($group['kooperanti_names']))
            <div class="small" style="color: #555; max-width: 140px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;"
                 title="{{ implode(', ', $group['kooperanti_names']) }}">
                {{ implode(', ', $group['kooperanti_names']) }}
            </div>
        @endif
    </td>
    <td>
        <span class="badge bg-secondary" style="font-size: 10px;">grupa</span>
    </td>
    <td>
        @if($canSeeMoney)
            @if($sumByValuta === [])
                <span class="text-muted">—</span>
            @else
                @foreach($sumByValuta as $valuta => $suma)
                    <div>
                        <strong style="color: #333;">{{ number_format((float) $suma, 2, ',', '.') }}</strong>
                        <span class="text-muted">{{ $valuta }}</span>
                    </div>
                @endforeach
                @if(count($sumByValuta) > 1)
                    <div class="small text-muted">mešane valute</div>
                @endif
            @endif
        @else
            <span class="text-muted">—</span>
        @endif
    </td>
    <td>
        @if($minPoc)
            <div title="Planirani početak (grupa)">{{ $minPoc->format('d.m.Y') }}</div>
            <div class="text-muted" style="font-size: 10px;" title="Realni početak">—</div>
        @else
            <span class="text-muted">—</span>
        @endif
    </td>
    <td>
        @if($maxKraj)
            <div title="Planirani kraj (grupa)">{{ $maxKraj->format('d.m.Y') }}</div>
            <div class="text-muted" style="font-size: 10px;" title="Realni kraj">—</div>
        @else
            <span class="text-muted">—</span>
        @endif
    </td>
    <td>
        @if($trajanjeGrupe > 0)
            <small style="color: #555;">{{ $trajanjeGrupe }}d</small>
        @else
            <span class="text-muted">—</span>
        @endif
    </td>
    <td><span class="text-muted">—</span></td>
    <td>
        <div style="position: relative; height: 40px; background: #f8f9fa; border-radius: 3px;">
            @if($minPoc && $maxKraj)
                <div style="position: absolute; left: {{ $groupLeft }}%; width: {{ $groupWidth }}%; height: 22px; background: linear-gradient(90deg, #6c757d, #adb5bd); border-radius: 4px; top: 9px; opacity: 0.85; border: 1px solid #495057;"
                     title="Grupa: {{ $minPoc->format('d.m.Y') }} – {{ $maxKraj->format('d.m.Y') }} ({{ $trajanjeGrupe }} dana, {{ $itemCount }} stavki)"
                     data-bs-toggle="tooltip">
                    <small style="position: absolute; left: 6px; top: 3px; color: #fff; font-weight: bold; font-size: 10px; white-space: nowrap;">
                        Grupa · {{ $itemCount }}
                    </small>
                </div>
            @endif
        </div>
    </td>
</tr>
