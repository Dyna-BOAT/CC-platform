<div class="mb-2">
    <span class="badge bg-light text-dark border">
        Tender: <strong>{{ $tender->name }}</strong>
    </span>
</div>
<a href="{{ route('lista-upita-ponuda', $tender->id) }}" class="btn btn-light btn-outline-dark btn-sm mb-3">
    <small>Lista upita i ponuda za ovaj tender</small>
</a>

@include('ponuda.partials.upit-send-form-fields', [
    'tender' => $tender,
    'project' => $project,
    'documentsByFolder' => $documentsByFolder,
    'tenderDocAccessRecipients' => $tenderDocAccessRecipients ?? [],
    'formId' => 'globalUpitSendForm',
])
