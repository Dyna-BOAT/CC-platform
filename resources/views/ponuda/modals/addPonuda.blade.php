
<div class="modal fade" id="createPonudaModal" tabindex="-1" aria-labelledby="createPonudaModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form action="{{ route('lista-ponuda.store') }}" method="POST" class="modal-content">
            @csrf
            <input type="hidden" name="tender_id" value="{{ $tender->id }}">
            <input type="hidden" name="user_id" value="{{ auth()->id() }}">

            <div class="modal-header">
                <h5 class="modal-title" id="createPonudaModalLabel">Novi Upit</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>

            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="poslovni_partner_id_new" class="form-label">Poslovni partner</label>
                        <select name="poslovni_partner_id" id="poslovni_partner_id_new" class="form-select" required>
                            <option value="">-- Odaberi partnera --</option>
                            @foreach($poslovniPartneri as $partner)
                            <option value="{{ $partner->id }}">{{ $partner->naziv }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label for="grupa_radova_id_new" class="form-label">Grupa radova</label>
                        <select name="grupe_radova_id[]" id="grupa_radova_id_new" class="form-select" multiple>
                            @foreach(\App\Models\Kategorije\GrupaRadova::orderBy('sifra')->get() as $grupa)
                                <option value="{{ $grupa->id }}">{{ $grupa->sifra }} - {{ $grupa->naziv }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">Možeš izabrati više grupa radova.</div>
                    </div>

                    <div class="col-md-6">
                        <label for="vrste_radova_id_new" class="form-label">Vrsta radova</label>
                        <select name="vrste_radova_id[]" id="vrste_radova_id_new" class="form-select" multiple>
                            @foreach(\App\Models\Kategorije\VrstaRadova::orderBy('sifra')->get() as $vrsta)
                                <option value="{{ $vrsta->id }}">{{ $vrsta->sifra }} - {{ $vrsta->naziv }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">Možeš izabrati više vrsta radova.</div>
                    </div>

                    <div class="col-md-6">
                        <label for="pozicije_radova_id_new" class="form-label">Pozicija radova</label>
                        <select name="pozicije_radova_id[]" id="pozicije_radova_id_new" class="form-select" multiple>
                            @foreach(\App\Models\Kategorije\PozicijaRadova::orderBy('sifra')->get() as $pozicija)
                                <option value="{{ $pozicija->id }}">{{ $pozicija->sifra }} - {{ $pozicija->naziv }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">Možeš izabrati više pozicija radova.</div>
                    </div>

                    <div class="col-12">
                        <label class="form-label">Tip ponude</label>
                        <div class="d-flex gap-4 flex-wrap">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="materijal" id="materijal_new" value="1">
                                <label class="form-check-label" for="materijal_new">Materijal</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="radimaterijal" id="radimaterijal_new" value="1">
                                <label class="form-check-label" for="radimaterijal_new">Rad i materijal</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="rad" id="rad_new" value="1">
                                <label class="form-check-label" for="rad_new">Rad / usluge</label>
                            </div>
                        </div>
                    </div>

                    <!-- <div class="col-md-6">
                        <label for="valuta_placanja_new" class="form-label">Valuta plaćanja</label>
                        <select name="valuta_placanja" id="valuta_placanja_new" class="form-select">
                            <option value="RSD" selected>RSD</option>
                            <option value="EUR">EUR</option>
                            <option value="USD">USD</option>
                        </select>
                    </div> -->
                    <!-- 
                    <div class="col-md-6">
                        <label for="datum_slanja_ponude_new" class="form-label">Datum slanja ponude</label>
                        <input type="date" name="datum_slanja_ponude" id="datum_slanja_ponude_new" class="form-control">
                    </div> -->

                    <!-- <div class="col-md-6">
                        <label for="vrednost_radova_new" class="form-label">Vrednost radova</label>
                        <input type="number" name="vrednost_radova" id="vrednost_radova_new" class="form-control" step="0.01">
                    </div> -->
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Zatvori</button>
                <button type="submit" class="btn btn-outline-dark btn-sm">Sačuvaj ponudu</button>
            </div>
        </form>
    </div>
</div>