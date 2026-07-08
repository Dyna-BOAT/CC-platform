@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-4">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <div>
            <h3 class="mb-0">Cash Flow — {{ $project->name }}</h3>
            <div class="text-muted small">
                13-nedeljni pregled: Dospelo, Nedelja i projekcija do +12.
            </div>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('projects.overview', $project) }}" class="btn btn-outline-secondary btn-sm">
                ← Nazad na projekat
            </a>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addCashFlowItemModal">
                Dodaj stavku
            </button>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger">
            <ul class="mb-0">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-12 col-lg-4">
            <div class="card">
                <div class="card-header bg-light">
                    <strong>Anchor nedelja</strong>
                </div>
                <div class="card-body">
                    <form method="POST" action="{{ route('projects.cash-flow.refresh-period', $project) }}" class="row g-2">
                        @csrf
                        <div class="col-12">
                            <label class="form-label small mb-1">Period date</label>
                            <input type="date" name="period_date" class="form-control form-control-sm" value="{{ $periodDate->format('Y-m-d') }}">
                            <div class="form-text">
                                Sistem koristi ponedeljak izabrane nedelje kao anchor za raspodelu kolona.
                            </div>
                        </div>
                        <div class="col-12">
                            <button class="btn btn-outline-primary btn-sm w-100">Otvori period</button>
                        </div>
                    </form>

                    <hr>
                    <div class="small text-muted mb-2">Postojeći pregledi</div>
                    <div class="d-flex flex-column gap-1">
                        @forelse($entries as $entry)
                            <a href="{{ route('projects.cash-flow', [$project, 'period_date' => optional($entry->period_date)->format('Y-m-d')]) }}"
                               class="btn btn-outline-secondary btn-sm text-start @if((int) $entry->id === (int) $cashFlow->id) active @endif">
                                {{ optional($entry->period_date)->format('d.m.Y') ?? '—' }}
                                <span class="text-muted">— {{ $entry->updated_at?->format('d.m.Y H:i') }}</span>
                            </a>
                        @empty
                            <div class="text-muted small">Nema sačuvanih pregleda.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-8">
            <div class="card">
                <div class="card-header bg-light d-flex justify-content-between align-items-center flex-wrap gap-2">
                    <strong>Agregatni pregled</strong>
                    <span class="small text-muted">Anchor: {{ $periodDate->format('d.m.Y') }}</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-bordered table-sm align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="min-width: 260px;">Opis</th>
                                    @foreach($pivot['column_labels'] as $label)
                                        <th class="text-end" style="min-width: 110px;">{{ $label }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($pivot['rows'] as $row)
                                    <tr>
                                        <td class="fw-semibold {{ $row['type'] === \App\Models\CashFlowItem::TYPE_INCOME ? 'text-success' : 'text-danger' }}">
                                            {{ $row['label'] }}
                                        </td>
                                        @foreach($row['amounts'] as $amount)
                                            <td class="text-end {{ $row['type'] === \App\Models\CashFlowItem::TYPE_INCOME ? 'text-success' : 'text-danger' }}">
                                                {{ number_format((float) $amount, 2, ',', '.') }}
                                            </td>
                                        @endforeach
                                    </tr>
                                @endforeach
                                <tr class="table-warning">
                                    <td class="fw-bold">Neto cash flow</td>
                                    @foreach($pivot['saldo'] as $amount)
                                        <td class="text-end fw-bold {{ $amount < 0 ? 'text-danger' : 'text-success' }}">
                                            {{ number_format((float) $amount, 2, ',', '.') }}
                                        </td>
                                    @endforeach
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="card mt-3">
        <div class="card-header bg-light">
            <strong>Stavke</strong>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Tip</th>
                            <th>Konto</th>
                            <th>Opis</th>
                            <th class="text-end">Iznos</th>
                            <th>Datum dospeća</th>
                            <th>Nedelja</th>
                            <th>Status</th>
                            <th class="text-end">Akcije</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($items as $item)
                            <tr class="{{ $item->status === \App\Models\CashFlowItem::STATUS_PAID ? 'table-secondary' : '' }}">
                                <td>
                                    <span class="badge {{ $item->type === \App\Models\CashFlowItem::TYPE_INCOME ? 'bg-success' : 'bg-danger' }}">
                                        {{ $item->type === \App\Models\CashFlowItem::TYPE_INCOME ? 'Priliv' : 'Odliv' }}
                                    </span>
                                </td>
                                <td>{{ $item->konto }}</td>
                                <td>{{ $item->description }}</td>
                                <td class="text-end">{{ number_format((float) $item->amount, 2, ',', '.') }}</td>
                                <td>{{ optional($item->due_date)->format('d.m.Y') ?? '—' }}</td>
                                <td>
                                    @if($item->planned_week === null)
                                        —
                                    @elseif($item->planned_week < 0)
                                        Dospelo
                                    @elseif($item->planned_week === 0)
                                        Nedelja
                                    @else
                                        +{{ $item->planned_week }}
                                    @endif
                                </td>
                                <td>{{ $item->status }}</td>
                                <td class="text-end">
                                    <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#editCashFlowItemModal{{ $item->id }}">
                                        Izmeni
                                    </button>
                                    <form method="POST" action="{{ route('projects.cash-flow.items.destroy', [$project, $item]) }}" class="d-inline" onsubmit="return confirm('Obrisati stavku?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-danger btn-sm">Obriši</button>
                                    </form>
                                </td>
                            </tr>

                            @include('projects.partials.cash-flow-item-modal', [
                                'modalId' => 'editCashFlowItemModal' . $item->id,
                                'action' => route('projects.cash-flow.items.update', [$project, $item]),
                                'method' => 'PUT',
                                'cashFlow' => $cashFlow,
                                'item' => $item,
                                'typeOptions' => $typeOptions,
                                'statusOptions' => $statusOptions,
                            ])
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-4">Nema stavki za izabrani period.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

@include('projects.partials.cash-flow-item-modal', [
    'modalId' => 'addCashFlowItemModal',
    'action' => route('projects.cash-flow.items.store', $project),
    'method' => 'POST',
    'cashFlow' => $cashFlow,
    'item' => null,
    'typeOptions' => $typeOptions,
    'statusOptions' => $statusOptions,
])
@endsection
