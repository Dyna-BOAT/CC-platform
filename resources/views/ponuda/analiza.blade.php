@if($grupa)
<div class="card-body">
    <h5>Upload analiza za: {{ $grupa->sifra }} - {{ $grupa->naziv }}</h5>

    <form action="{{ route('analiza.upload', [$tender->id, $grupa->id]) }}" method="POST" enctype="multipart/form-data">
        @csrf

        <div class="mb-3">
            <label class="form-label">Odaberi fajlove (min 2)</label>
            <input type="file" name="analiza_files[]" multiple required class="form-control">
        </div>

        @foreach($grupaPonude as $ponuda)
            <h6>{{ $ponuda->poslovniPartner?->naziv }} ({{ $ponuda->created_at->format('d.m.Y') }})</h6>

            @if($ponuda->documents->count())
            <ul class="list-group mb-3">
                @foreach($ponuda->documents as $doc)
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <div>
                            <input type="checkbox" name="ponuda_files[{{ $ponuda->id }}][]" value="{{ $doc->id }}"
                                @if(optional($ponuda->analizaFiles->pluck('id'))->contains($doc->id)) checked @endif>
                            {{ $doc->filename }}
                        </div>

                        <!-- Checkbox za odobrenu ponudu -->
                        <div>
                            <input type="checkbox" name="odobrene_ponude[]" value="{{ $ponuda->id }}"
                                @if($ponuda->finalna === 'da') checked @endif>
                            Odobrena
                        </div>
                    </li>
                @endforeach
            </ul>
            @else
                <span class="text-muted">Nema fajlova za ovu ponudu</span>
            @endif
        @endforeach

        <button type="submit" class="btn btn-success">Upload i poveži fajlove sa ponudama</button>
    </form>
</div>
@endif
