@php
    use App\Support\SrAmountFormat;

    $statusBadge = fn (string $status) => match ($status) {
        'evidentirano' => '<span class="badge bg-success">Evidentirano</span>',
        'nije_evidentirano' => '<span class="badge bg-warning text-dark">Nije evidentirano</span>',
        default => '<span class="badge bg-secondary">' . e($status) . '</span>',
    };
@endphp

<div class="table-responsive">
    <table class="table table-sm table-bordered align-middle mb-0">
        <thead class="table-light">
            <tr>
                <th style="width:40px">#</th>
                <th>Tip</th>
                <th>Broj</th>
                <th>Naziv</th>
                <th>Datum</th>
                <th class="text-end">Iznos</th>
                <th>Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($stavke as $st)
            <tr class="{{ $st['status'] === 'nije_evidentirano' ? 'table-warning' : '' }}">
                <td>{{ $st['rb'] }}</td>
                <td><span class="badge bg-light text-dark border">{{ $st['tip_label'] }}</span></td>
                <td>{{ $st['bar'] ?: '—' }}</td>
                <td>{{ $st['naziv'] ?: '—' }}</td>
                <td>{{ $st['datum'] ?: '—' }}</td>
                <td class="text-end text-nowrap">
                    @if(($st['vrednost'] ?? null) !== null && (($st['vrednost'] ?? 0) > 0 || ($st['status'] ?? '') === 'nije_evidentirano'))
                        {{ $st['vrednost_fmt'] ?? SrAmountFormat::format($st['vrednost'] ?? 0) }}
                        {{ $st['valuta'] ?? '' }}
                        @if(($st['status'] ?? '') === 'nije_evidentirano')
                            <small class="text-muted">(očekivano)</small>
                        @endif
                        @if(!empty($st['procenat']))
                            <small class="text-muted">· {{ $st['procenat'] }}%</small>
                        @endif
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </td>
                <td>{!! $statusBadge($st['status']) !!}</td>
            </tr>
            @empty
            <tr>
                <td colspan="7" class="text-center text-muted">Nema stavki za prikaz.</td>
            </tr>
            @endforelse
        </tbody>
    </table>
</div>
