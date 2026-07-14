
<div class="modal fade" id="createPonudaModal" tabindex="-1" aria-labelledby="createPonudaModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <form action="{{ route('lista-ponuda.store') }}" method="POST" enctype="multipart/form-data" class="modal-content">
            @csrf
            <input type="hidden" name="tender_id" value="{{ $tender->id }}">
            @if(!empty($project))
            <input type="hidden" name="project_id" value="{{ $project->id }}">
            @endif
            <input type="hidden" name="user_id" value="{{ auth()->id() }}">

            <div class="modal-header">
                <h5 class="modal-title" id="createPonudaModalLabel">Dodaj ponudu na listu</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Zatvori"></button>
            </div>

            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Grupa radova <span class="text-danger">*</span></label>
                    <select name="grupa_radova_id" class="form-select" required>
                        <option value="">-- Izaberi grupu radova --</option>
                        @foreach($grupeRadova as $g)
                        <option value="{{ $g->id }}">{{ $g->sifra }} - {{ $g->naziv }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                        <label for="poslovni_partner_id_new" class="form-label">Kooperant</label>
                        <input type="hidden" name="poslovni_partner_id" id="poslovni_partner_id_new" value="" required>
                        <input type="text" name="naziv_ponudjaca" id="poslovniPartnerSearchNew" class="form-control" autocomplete="off" placeholder="Pretraži kooperanta">
                        <div id="selectedPartnerNew" class="mt-2"></div>
                </div>
                <div class="mb-3">
                        <label for="vrednost_radova_new" class="form-label">Vrednost radova</label>
                        <input type="text" inputmode="decimal" name="vrednost_radova" id="vrednost_radova_new" class="form-control" placeholder="npr. 1.500.000,00">
                </div>
                <div class="mb-3">
                        <label for="valuta_placanja_new" class="form-label">Valuta</label>
                        <select name="valuta_placanja" id="valuta_placanja_new" class="form-select">
                            <option value="EUR">EUR</option>
                            <option value="RSD">RSD</option>
                        </select>
                </div>
                <div class="mb-3">
                        <label for="datum_ponude_new" class="form-label">Datum ponude (pristizanje)</label>
                        <input type="date" name="datum_ponude" id="datum_ponude_new" class="form-control">
                        <small class="text-muted">Nije obavezno.</small>
                </div>
                <div class="mb-3">
                        <label for="dinamika_placanja_new" class="form-label">Dinamika plaćanja / komentar</label>
                        <textarea name="dinamika_placanja" id="dinamika_placanja_new" class="form-control" rows="2" placeholder="npr. avans 20%, 30 dana…"></textarea>
                </div>
                <div class="mb-3">
                        <label for="tip_angazovanja_new" class="form-label">Tip angažovanja</label>
                        <select name="tip_angazovanja" id="tip_angazovanja_new" class="form-select">
                            <option value="rad">Rad</option>
                            <option value="materijal">Materijal</option>
                            <option value="radimaterijal">Rad i Materijal</option>
                        </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Dokument ponude</label>
                    <input type="file" name="dokument_ponude" class="form-control" accept=".pdf,.doc,.docx,.xls,.xlsx">
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Zatvori</button>
                <button type="submit" class="btn btn-success btn-sm">Dodaj</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Autocomplete kooperanta
    const modal = document.getElementById('createPonudaModal');
    if (!modal) return;

    const partnerInput = document.getElementById('poslovniPartnerSearchNew');
    const partnerHiddenId = document.getElementById('poslovni_partner_id_new');
    const selectedPartnerContainer = document.getElementById('selectedPartnerNew');
    let tPartner = null;

    function tag(label, onRemove) {
        const el = document.createElement('span');
        el.className = 'badge bg-secondary d-inline-flex align-items-center gap-2';
        el.style.padding = '0.6em 0.75em';
        el.innerHTML = `<span>${label}</span>`;
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn-close btn-close-white btn-sm';
        btn.addEventListener('click', onRemove);
        el.appendChild(btn);
        return el;
    }

    partnerInput.addEventListener('input', function() {
        const q = this.value.trim();
        clearTimeout(tPartner);
        partnerHiddenId.value = '';
        selectedPartnerContainer.innerHTML = '';
        removeDropdown();
        if (q.length < 2) return;

        tPartner = setTimeout(() => {
            fetch('{{ route("partners.search") }}?q=' + encodeURIComponent(q))
                .then(r => r.json())
                .then(data => {
                    removeDropdown();
                    const dd = document.createElement('div');
                    dd.className = 'autocomplete-dropdown';
                    dd.style.cssText = 'position:absolute;z-index:9999;background:#fff;border:1px solid #ccc;max-height:200px;overflow:auto;width:100%;';
                    if (!data || !data.length) {
                        const empty = document.createElement('div');
                        empty.style.cssText = 'padding:6px 10px;';
                        empty.textContent = 'Nema rezultata';
                        dd.appendChild(empty);
                        partnerInput.parentElement.style.position = 'relative';
                        partnerInput.parentElement.appendChild(dd);
                        return;
                    }
                    data.forEach(p => {
                        const opt = document.createElement('div');
                        opt.className = 'autocomplete-item';
                        opt.style.cssText = 'padding:6px 10px;cursor:pointer;';
                        opt.textContent = p.naziv;
                        opt.addEventListener('click', () => {
                            partnerInput.value = p.naziv;
                            partnerInput.dispatchEvent(new Event('change'));
                            partnerHiddenId.value = String(p.id);
                            removeDropdown();
                            selectedPartnerContainer.innerHTML = '';
                            selectedPartnerContainer.appendChild(tag(p.naziv, () => {
                                partnerInput.value = '';
                                partnerHiddenId.value = '';
                                selectedPartnerContainer.innerHTML = '';
                            }));
                        });
                        opt.addEventListener('mouseenter', function() { this.style.backgroundColor = '#f0f0f0'; });
                        opt.addEventListener('mouseleave', function() { this.style.backgroundColor = ''; });
                        dd.appendChild(opt);
                    });
                    partnerInput.parentElement.style.position = 'relative';
                    partnerInput.parentElement.appendChild(dd);
                });
        }, 250);
    });

    function removeDropdown() {
        const existing = partnerInput.parentElement.querySelector('.autocomplete-dropdown');
        if (existing) existing.remove();
    }

    document.addEventListener('click', function(e) {
        if (!e.target.closest('#poslovniPartnerSearchNew')) removeDropdown();
    });

    // On modal open, reset state
    modal.addEventListener('show.bs.modal', function() {
        partnerInput.value = '';
        partnerHiddenId.value = '';
        removeDropdown();
        selectedPartnerContainer.innerHTML = '';
        const form = modal.querySelector('form');
        if (form) form.reset();
    });
});
</script>