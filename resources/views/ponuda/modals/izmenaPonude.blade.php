@foreach($ponude as $ponuda)
<div class="modal fade" id="editPonudaModal{{ $ponuda->id }}" tabindex="-1" aria-labelledby="editPonudaModalLabel{{ $ponuda->id }}" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form action="{{ route('ponude.update', $ponuda->id) }}" method="POST" class="modal-content">
            @csrf
            @method('PUT')

            <div class="modal-header">
                <h5 class="modal-title" id="editPonudaModalLabel{{ $ponuda->id }}">Izmeni ponudu</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <input type="hidden" name="user_id" value="{{ auth()->id() }}">
                    <div class="col-md-6">
                        <label for="poslovni_partner_id_{{ $ponuda->id }}" class="form-label">Poslovni partner</label>
                        <select name="poslovni_partner_id" id="poslovni_partner_id_{{ $ponuda->id }}" class="form-select" required>
                            @foreach($poslovniPartneri as $partner)
                            <option value="{{ $partner->id }}" @if($ponuda->poslovni_partner_id == $partner->id) selected @endif>{{ $partner->naziv }}</option>
                            @endforeach
                        </select>
                        <div class="form-check mt-2">
                            <input class="form-check-input" type="checkbox" name="sync_dokumenti_partner" value="1" id="syncDokumentiPartner{{ $ponuda->id }}">
                            <label class="form-check-label small" for="syncDokumentiPartner{{ $ponuda->id }}">
                                Ispravi partnera i na svim dokumentima ove ponude
                            </label>
                        </div>
                    </div>

                    <div class="col-md-6">
                        <label for="grupa_radova_{{ $ponuda->id }}" class="form-label">Grupa radova</label>
                        <input type="text" name="grupa_radova" id="grupa_radova_{{ $ponuda->id }}" class="form-control" value="{{ $ponuda->grupa_radova }}">
                    </div>

                    <div class="col-md-6">
                        <label for="datum_slanja_ponude_{{ $ponuda->id }}" class="form-label">Datum slanja upita</label>
                        @php
                            $ds = $ponuda->getAttributes()['datum_slanja_ponude'] ?? null;
                            $dsVal = is_string($ds) && $ds !== '' ? substr($ds, 0, 10) : '';
                        @endphp
                        <input type="date" name="datum_slanja_ponude" id="datum_slanja_ponude_{{ $ponuda->id }}" class="form-control" value="{{ $dsVal }}">
                    </div>

                    <div class="col-md-6">
                        <label for="datum_ponude_{{ $ponuda->id }}" class="form-label">Datum ponude (pristizanje)</label>
                        <input type="date" name="datum_ponude" id="datum_ponude_{{ $ponuda->id }}" class="form-control"
                               value="{{ optional($ponuda->datum_ponude)->format('Y-m-d') }}">
                        <small class="text-muted">Nije obavezno.</small>
                    </div>

                    <div class="col-md-6">
                        <label for="vrednost_radova_{{ $ponuda->id }}" class="form-label">Vrednost radova</label>
                        <input type="text" inputmode="decimal" name="vrednost_radova" id="vrednost_radova_{{ $ponuda->id }}" class="form-control"
                               value="{{ $ponuda->vrednost_radova !== null ? number_format((float) $ponuda->vrednost_radova, 2, ',', '.') : '' }}"
                               placeholder="npr. 1.500.000,00">
                    </div>

                    <div class="col-md-6">
                        <label for="valuta_placanja_{{ $ponuda->id }}" class="form-label">Valuta</label>
                        <select name="valuta_placanja" id="valuta_placanja_{{ $ponuda->id }}" class="form-select">
                            <option value="EUR" @selected(($ponuda->valuta_placanja ?? 'EUR') === 'EUR')>EUR</option>
                            <option value="RSD" @selected(($ponuda->valuta_placanja ?? '') === 'RSD')>RSD</option>
                            <option value="USD" @selected(($ponuda->valuta_placanja ?? '') === 'USD')>USD</option>
                        </select>
                    </div>

                    <div class="col-6">
                        <label for="razlog_odbijanja_{{ $ponuda->id }}" class="form-label">Razlog odbijanja</label>
                        <textarea name="razlog_odbijanja" id="razlog_odbijanja_{{ $ponuda->id }}" class="form-control" rows="2">{{ $ponuda->razlog_odbijanja }}</textarea>
                    </div>
                    <div class="col-6">
                        <label for="dinamika_placanja_{{ $ponuda->id }}" class="form-label">Dinamika plaćanja / komentar</label>
                        <textarea name="dinamika_placanja" id="dinamika_placanja_{{ $ponuda->id }}" class="form-control" rows="2">{{ $ponuda->dinamika_placanja ?? '' }}</textarea>
                    </div>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Zatvori</button>
                <button type="submit" class="btn btn-outline-dark btn-sm">Sačuvaj promene</button>
            </div>
        </form>
    </div>
</div>
@endforeach
