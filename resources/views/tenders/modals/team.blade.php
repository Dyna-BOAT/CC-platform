@php
    $teamMembersForJs = $tender->teamMembers
        ->filter(fn ($m) => (int) ($m->user_id ?? 0) > 0)
        ->map(fn ($m) => [
            'id' => (int) $m->user_id,
            'name' => (string) ($m->name ?? ''),
            'email' => (string) ($m->email ?? ''),
        ])
        ->values();
@endphp
<div class="modal fade" id="addOnPlanCommunicationModal{{ $tender->id }}" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Tim za pripremu dokumentacije — <b>{{ $tender->name }}</b></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="{{ route('tenderski-tim.store', $tender->id) }}" class="js-tender-team-form">
                @csrf
                @method('PUT')
                <div class="modal-body">
                    <div class="mb-3 position-relative js-tender-team-picker">
                        <label class="form-label">Član tima</label>
                        <input type="text"
                               class="form-control userSearch"
                               autocomplete="off"
                               placeholder="Pretraži korisnike..."
                               data-existing='@json($teamMembersForJs)'>
                        <div class="list-group position-absolute w-100 js-user-search-results" style="z-index:9999"></div>
                        <div class="mt-2 d-flex flex-wrap gap-2 js-selected-users"></div>
                        <div class="small text-muted mt-2">Klikni X da ukloniš člana, zatim <strong>Sačuvaj izmene</strong>.</div>
                    </div>
                    <input type="hidden" name="tender_id" value="{{ $tender->id }}">
                    <input type="hidden" name="tender_name" value="{{ $tender->name }}">
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                    <button type="submit" class="btn btn-warning btn-outline-dark">Sačuvaj izmene</button>
                </div>
            </form>
        </div>
    </div>
</div>
