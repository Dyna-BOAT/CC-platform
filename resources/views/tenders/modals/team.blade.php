<div class="modal fade" id="addOnPlanCommunicationModal{{ $tender->id }}" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Dodaj članove tima za <b>{{ $tender->name }}</b></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="{{ route('tenderski-tim.store', $tender->id) }}">
                @csrf
                @method('PUT')
                <div class="modal-body">
                    <div class="mb-3 position-relative">
                        <label>Član tima</label>
                        <input type="text" class="form-control userSearch" autocomplete="off" placeholder="Pretraži korisnike..." data-existing='@json($tender->teamMembers)'>
                        <div class="list-group position-absolute w-100" style="z-index:9999"></div>
                        <div class="mt-2 d-flex flex-wrap gap-2">
                            @foreach($tender->teamMembers as $member)
                                <span class="btn bg-warning btn-outline-dark d-flex align-items-center gap-1" style="padding:0.5em 0.75em; font-size:0.9em;">
                                    <span>{{ $member->name }} | {{ $member->email }}</span>
                                    <button type="button" class="btn-close btn-close-white btn-sm ms-1" style="font-size:0.6em;"></button>
                                </span>
                            @endforeach
                        </div>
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
