<div class="container mt-4">
    <table class="table table-striped table-bordered align-middle">
        <thead class="table-dark">
            <tr>
                <th>Naziv ponuđača</th>
                <th>Datum slanja</th>
                <th>Status</th>
                <th>Fajlovi (za analizu)</th>
                <th>Odobrena ponuda</th>
            </tr>
        </thead>
        <tbody>
            @foreach($ponude as $ponuda)
            <tr>
                <td>{{ $ponuda->poslovniPartner?->naziv ?? '-' }}</td>
                <td>{{ $ponuda->created_at->format('d-m-Y') ?? '-' }}</td>
                <td>
                    @if($ponuda->ponuda_odbijena == 'da')
                        <span class="badge bg-danger">Odbijena</span>
                    @elseif($ponuda->ponuda_odbijena == 'ne')
                        <span class="badge bg-success">Razmatra se</span>
                    @else
                        <span class="badge bg-secondary">N/A</span>
                    @endif
                </td>

                <!-- Checkboxovi za povezivanje fajlova sa analizom -->
                <td>
                    @if($ponuda->documents->count())
                    <form action="{{ route('link.analiza.ponuda', [$tender->id, $ponuda->grupaRadova?->id]) }}" method="POST">
                        @csrf
                        @foreach($ponuda->documents as $doc)
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox"
                                   name="ponuda_files[{{ $ponuda->id }}][]"
                                   value="{{ $doc->id }}"
                                   @if(collect($ponuda->analizaFiles ?? [])->pluck('id')->contains($doc->id)) checked @endif>
                            <label class="form-check-label">
                                {{ $doc->filename }}
                            </label>
                        </div>
                        @endforeach
                        <button type="submit" class="btn btn-success btn-sm mt-1">Poveži sa analizom</button>
                    </form>
                    @else
                        <span class="text-muted">Nema fajlova</span>
                    @endif
                </td>

                <!-- Checkbox za odobravanje ponude -->
                <td>
                    <form action="{{ route('ponude.odobri', [$tender->id, $ponuda->grupaRadova?->id]) }}" method="POST">
                        @csrf
                        <div class="form-check d-flex align-items-center gap-1">
                            <input class="form-check-input" type="checkbox"
                                   name="odobrene_ponude[]"
                                   value="{{ $ponuda->id }}"
                                   @if($ponuda->finalna === 'da') checked @endif>
                            <label class="form-check-label">Odobrena</label>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm mt-1">Sačuvaj</button>
                    </form>
                </td>
            </tr>
            @endforeach
        </tbody>
    </table>
</div>
