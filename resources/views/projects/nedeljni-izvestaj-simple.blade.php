<!DOCTYPE html>
<html lang="sr">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Nedeljni izveštaj — {{ $project->name }}</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h1 class="h4 mb-0">Nedeljni izveštaj</h1>
        <a href="{{ route('projects.overview', $project) }}" class="btn btn-outline-secondary btn-sm">← Projekat</a>
    </div>

    @if(!empty($loadError))
        <div class="alert alert-danger">
            <strong>Greška:</strong> {{ $loadError }}
        </div>
    @endif

    <div class="card mb-3">
        <div class="card-body">
            <p class="mb-1"><strong>Projekat:</strong> {{ $project->name }}</p>
            <p class="mb-1"><strong>Nedelja:</strong> {{ $payload['week_label'] ?? '—' }}</p>
            <p class="mb-0 text-muted small">Pojednostavljen prikaz (rezervni HTML). Osvežite stranicu ili kontaktirajte podršku ako se greška ponavlja.</p>
        </div>
    </div>

    <form method="GET" action="{{ route('projects.nedeljni-izvestaj', $project) }}" class="card mb-3">
        <div class="card-body row g-2 align-items-end">
            <div class="col-auto">
                <label class="form-label small mb-0">Nedelja</label>
                <input type="date" name="week" class="form-control form-control-sm" value="{{ $weekStart }}">
            </div>
            <div class="col-auto">
                <button type="submit" class="btn btn-warning btn-sm">Primeni</button>
            </div>
        </div>
    </form>

    @php $rows = $payload['dinamika']['rows'] ?? []; @endphp
    @if(count($rows) > 0)
        <div class="table-responsive card">
            <table class="table table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th>Šifra / opis</th>
                        <th>Status</th>
                        <th>Plan IR</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($rows as $row)
                        <tr>
                            <td>{{ $row['sifra_ugovaranja'] ?? $row['sifra'] ?? '—' }} — {{ $row['opis_radova'] ?? '' }}</td>
                            <td>{{ $statusOptions[$row['status_aktivnosti'] ?? 'planirano'] ?? '—' }}</td>
                            <td>{{ ($row['pocetak_ir'] ?? '—').' – '.($row['kraj_ir'] ?? '—') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @else
        <p class="text-muted">Nema stavki dinamike za izabrani period.</p>
    @endif
</div>
</body>
</html>
