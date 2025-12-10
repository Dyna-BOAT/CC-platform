<template id="additionalRowTemplate">
    <tr class="card-row">
        <td colspan="2">
            <small>Napomene</small>
            <textarea name="items[__INDEX__][napomene]" class="form-control form-control-sm"></textarea>
        </td>
        <td colspan="5" class="text-center">
            <button type="button" class="btn btn-light btn-outline-secondary btn-sm openListModal" data-index="__INDEX__">Lista Ponuda i Upita</button>
            <button type="button" class="btn btn-secondary btn-outline-light btn-sm openInquiryModal" data-index="__INDEX__">Pošalji Upite</button>
            <button type="button" class="btn btn-secondary btn-outline-light btn-sm openAnalysisModal" data-index="__INDEX__">Analiza</button>
            <button type="button" class="btn btn-secondary btn-outline-light btn-sm openApprovedModal" data-index="__INDEX__">Odobrene Ponude</button>
            <button type="button" class="btn btn-danger btn-sm removeRow">Ukloni</button>
        </td>
    </tr>
    <tr class="brake"></tr>
</template>