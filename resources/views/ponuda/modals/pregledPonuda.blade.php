')
<div class="modal fade" id="finalnaPonudaModal" tabindex="-1" aria-labelledby="finalnaPonudaModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <form action="{{ route('ponude.setFinal') }}" method="POST" class="modal-content">
            @csrf
            <input type="hidden" name="finalna_ponuda_id" id="finalnaPonudaId">
            <div class="modal-header">
                <h5 class="modal-title" id="finalnaPonudaModalLabel">Vidi ponude od:<br /> {{ $ponuda->poslovniPartner?->naziv}}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="finalnaPonudaBody">
                <!-- Dinamički sadržaj će biti ovde -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-dark btn-sm" data-bs-dismiss="modal">Zatvori</button>
            </div>
        </form>
    </div>
</div>