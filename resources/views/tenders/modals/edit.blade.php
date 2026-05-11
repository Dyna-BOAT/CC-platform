<div class="modal fade" id="editTenderModal{{ $tender->id }}" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-light">
                <h5 class="modal-title">Izmeni tender – <b>{{ $tender->name }}</b></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" action="{{ route('tenders.update', $tender->id) }}">
                @csrf
                @method('PUT')
                <div class="modal-body">
                    <div class="row g-3">
                        @php
                        $fields = [
                        ['label'=>'Naziv tendera','name'=>'name','value'=>$tender->name,'type'=>'text'],
                        ['label'=>'Investitor','name'=>'investitor','value'=>$tender->investitor,'type'=>'text'],
                        ['label'=>'Projektant','name'=>'projektant','value'=>$tender->projektant,'type'=>'text'],
                        ['label'=>'Vrsta projekta','name'=>'vrsta_projekta','value'=>$tender->vrsta_projekta,'type'=>'text'],
                        ['label'=>'Tip objekta','name'=>'tip_objekta','value'=>$tender->tip_objekta,'type'=>'text'],
                        ['label'=>'Država','name'=>'drzava','value'=>$tender->drzava,'type'=>'text'],
                        ['label'=>'Grad','name'=>'grad','value'=>$tender->grad,'type'=>'text'],
                        ['label'=>'Adresa','name'=>'adresa','value'=>$tender->adresa,'type'=>'text'],
                        ['label'=>'Rok predaje','name'=>'rok_za_predaju','value'=>$tender->rok_za_predaju ? \Carbon\Carbon::parse($tender->rok_za_predaju)->format('Y-m-d') : null,'type'=>'date'],
                        ];
                        @endphp

                        @foreach($fields as $field)
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">{{ $field['label'] }}</label>
                            <input type="{{ $field['type'] }}" name="{{ $field['name'] }}" class="form-control" value="{{ $field['value'] }}">
                        </div>
                        @endforeach

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Način tenderisanja</label>
                            <select name="nacin_tenderisanja" class="form-select">
                                @foreach(['Build','Build Design'] as $option)
                                <option value="{{ $option }}" {{ $tender->nacin_tenderisanja == $option ? 'selected' : '' }}>{{ $option }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Prioritet tendera</label>
                            <select name="prioritet_tendera" class="form-select">
                                @foreach(['Nizak', 'Srednji', 'Visok'] as $prioritet)
                                <option value="{{ $prioritet }}" {{ $tender->prioritet_tendera == $prioritet ? 'selected' : '' }}>{{ $prioritet }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Način obračuna</label>
                            <select name="nacin_obracuna" class="form-select">
                                @foreach(['jedinica mere','kljuć u ruke','open book'] as $option)
                                <option value="{{ $option }}" {{ $tender->nacin_obracuna == $option ? 'selected' : '' }}>{{ ucfirst($option) }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Status</label>
                            <select name="status" class="form-select">
                                @foreach(['Aktivan','Odustali','Dobijen','Odbijen','Otkazan','Zamrznut'] as $status)
                                <option value="{{ $status }}" {{ $tender->status == $status ? 'selected' : '' }}>{{ $status }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Sektor</label>
                            <select name="sektor" class="form-select">
                                <option value="">— Bez sektora —</option>
                                @foreach(\App\Models\Tender::SEKTORI as $sektor)
                                <option value="{{ $sektor }}" {{ $tender->sektor == $sektor ? 'selected' : '' }}>{{ $sektor }}</option>
                                @endforeach
                            </select>
                            <div class="form-text">Određuje koje rukovodioce sektora vide ovaj tender.</div>
                        </div>

                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                    @if(auth()->user()->hasAnyRole([
                        'admin','superadmin',
                        'Direktor','Izvrsni direktor','Tehnicki direktor','Operativni',
                        'Rukovodilac službe tehnicke pripreme','Rukovodilac sluzbe tehnicke pripreme',
                        'Referent tehnicke pripreme',
                        'Rukovodilac službe nabavke','Rukovodilac sluzbe nabavke',
                        'Rukovodilac projektnog biroa','Rukovodilac sektora projektovanja','Rukovodilac pravne službe',
                        'Koordinator projekta'
                    ]))
                        <button type="submit" class="btn btn-warning btn-outline-dark">Sačuvaj izmene</button>
                    @endif
                </div>
            </form>
        </div>
    </div>
</div>