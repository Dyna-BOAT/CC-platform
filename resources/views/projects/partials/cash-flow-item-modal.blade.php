@php
    $itemType = old('type', $item?->type ?? \App\Models\CashFlowItem::TYPE_EXPENSE);
    $itemKonto = old('konto', $item?->konto ?? '');
@endphp

<div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST" action="{{ $action }}">
                @csrf
                @if($method !== 'POST')
                    @method($method)
                @endif
                <input type="hidden" name="cash_flow_id" value="{{ $cashFlow->id }}">

                <div class="modal-header">
                    <h5 class="modal-title">{{ $item ? 'Izmeni cash flow stavku' : 'Dodaj cash flow stavku' }}</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Tip</label>
                            <select name="type" class="form-select js-cashflow-type" data-target="{{ $modalId }}">
                                @foreach($typeOptions as $type)
                                    <option value="{{ $type }}" @selected($itemType === $type)>
                                        {{ $type === \App\Models\CashFlowItem::TYPE_INCOME ? 'Priliv' : 'Odliv' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Konto</label>
                            <select name="konto" class="form-select js-cashflow-konto" data-target="{{ $modalId }}">
                                @foreach(\App\Models\CashFlowItem::INCOME_KONTA as $konto)
                                    <option value="{{ $konto }}" data-type="{{ \App\Models\CashFlowItem::TYPE_INCOME }}" @selected($itemKonto === $konto)>{{ $konto }}</option>
                                @endforeach
                                @foreach(\App\Models\CashFlowItem::EXPENSE_KONTA as $konto)
                                    <option value="{{ $konto }}" data-type="{{ \App\Models\CashFlowItem::TYPE_EXPENSE }}" @selected($itemKonto === $konto)>{{ $konto }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Opis</label>
                            <textarea name="description" class="form-control" rows="3" required>{{ old('description', $item?->description ?? '') }}</textarea>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Iznos</label>
                            <input type="number" step="0.01" min="0.01" name="amount" class="form-control" value="{{ old('amount', $item?->amount ?? '') }}" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                @foreach($statusOptions as $status)
                                    <option value="{{ $status }}" @selected(old('status', $item?->status ?? \App\Models\CashFlowItem::STATUS_PLANNED) === $status)>{{ $status }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Datum dospeća</label>
                            <input type="date" name="due_date" class="form-control" value="{{ old('due_date', optional($item?->due_date)->format('Y-m-d')) }}">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Planned week override</label>
                            <select name="planned_week" class="form-select">
                                <option value="">Bez override</option>
                                <option value="-1" @selected((string) old('planned_week', $item?->planned_week) === '-1')>Dospelo</option>
                                <option value="0" @selected((string) old('planned_week', $item?->planned_week) === '0')>Nedelja</option>
                                @for($i = 1; $i <= 12; $i++)
                                    <option value="{{ $i }}" @selected((string) old('planned_week', $item?->planned_week) === (string) $i)>+{{ $i }}</option>
                                @endfor
                            </select>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                    <button type="submit" class="btn btn-primary">Sačuvaj</button>
                </div>
            </form>
        </div>
    </div>
</div>

@once
    @push('scripts')
        <script>
            (function () {
                function syncKonta(scope) {
                    const typeSelect = scope.querySelector('.js-cashflow-type');
                    const kontoSelect = scope.querySelector('.js-cashflow-konto');
                    if (!typeSelect || !kontoSelect) return;

                    const currentType = typeSelect.value;
                    let firstVisible = null;
                    Array.from(kontoSelect.options).forEach(function (opt) {
                        const show = opt.dataset.type === currentType;
                        opt.hidden = !show;
                        if (show && !firstVisible) firstVisible = opt.value;
                    });
                    if (kontoSelect.selectedOptions.length === 0 || kontoSelect.selectedOptions[0].hidden) {
                        kontoSelect.value = firstVisible || '';
                    }
                }

                document.addEventListener('change', function (event) {
                    if (!event.target.classList.contains('js-cashflow-type')) return;
                    const modalId = event.target.dataset.target;
                    const scope = document.getElementById(modalId);
                    if (scope) syncKonta(scope);
                });

                document.addEventListener('shown.bs.modal', function (event) {
                    const scope = event.target;
                    if (scope && scope.id && scope.querySelector('.js-cashflow-type')) {
                        syncKonta(scope);
                    }
                });
            })();
        </script>
    @endpush
@endonce
