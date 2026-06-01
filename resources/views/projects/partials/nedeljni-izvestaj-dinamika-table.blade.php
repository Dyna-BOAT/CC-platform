<div class="table-responsive border rounded mb-3">
    <table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light">
            <tr>
                <th>Prioritet</th>
                <th>Status</th>
                <th>Šifra / opis</th>
                <th>Grupa / vrsta</th>
                <th>Plan IR</th>
                <th>Realni</th>
                <th>Kooperant</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    <td>
                        @if(($row['label'] ?? '') === 'stop')
                            <span class="badge bg-danger">STOP</span>
                        @elseif(($row['label'] ?? '') === 'kriticna')
                            <span class="badge bg-warning text-dark">Kritična</span>
                        @else
                            <span class="text-muted">—</span>
                        @endif
                    </td>
                    <td>
                        @php $st = $row['status_aktivnosti'] ?? 'planirano'; @endphp
                        <span class="badge bg-{{ $st === 'zavrseno' ? 'success' : ($st === 'u_toku' ? 'primary' : ($st === 'odlozeno' ? 'secondary' : 'light text-dark border')) }}">
                            {{ $statusOptions[$st] ?? $st }}
                        </span>
                    </td>
                    <td>
                        <div class="fw-medium">{{ $row['sifra_ugovaranja'] ?? $row['sifra'] ?? '—' }}</div>
                        <div class="small text-muted">{{ \Illuminate\Support\Str::limit((string) ($row['opis_radova'] ?? ''), 100) }}</div>
                    </td>
                    <td class="small">{{ $row['grupa'] ?? '—' }}</td>
                    <td class="small text-nowrap">{{ $row['pocetak_ir'] ?? '—' }} – {{ $row['kraj_ir'] ?? '—' }}</td>
                    <td class="small text-nowrap">{{ $row['realni_pocetak'] ?? '—' }} – {{ $row['realni_kraj'] ?? '—' }}</td>
                    <td class="small">{{ $row['kooperant'] ?? '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="text-center text-muted py-3">Nema stavki.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
