<form action="{{ route('nabavke.placeni-materijali.import') }}"
      method="POST"
      enctype="multipart/form-data"
      class="d-flex gap-2 align-items-center flex-wrap {{ $formClass ?? '' }}">
    @csrf
    @if(!empty($projectId))
        <input type="hidden" name="project_id" value="{{ $projectId }}">
    @endif
    <input type="file"
           name="file"
           accept=".xlsx,.xls,.csv"
           required
           class="form-control form-control-sm"
           style="{{ $inputWidth ?? 'width: 240px;' }}">
    <button type="submit" class="btn btn-sm btn-primary">
        <i class="bi bi-upload"></i> {{ $buttonLabel ?? 'Uvezi Excel' }}
    </button>
</form>
