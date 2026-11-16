@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container my-3">
    <h5>Tender: {{ $tender->name }}</h5>
</div>

<div class="container">
    <!-- Forma za upload ponude -->
    <div class="col-12">
        <form action="{{ route('tender-ponuda.upload') }}" method="POST" enctype="multipart/form-data">
            @csrf
            <input type="hidden" name="tender_id" value="{{ $tender->id }}">

            <div class="mb-3">
                <label class="form-label small">Upload ponude (PDF, Word, Excel...)</label>
                @if(! empty($stagedZip))
                    <div class="border rounded px-2 py-2 mb-2 bg-success-subtle small">
                        Priložen ZIP varijante v{{ $stagedZip['version'] }}: <strong>{{ $stagedZip['name'] }}</strong>
                        @if(! empty($stagedZip['files']))
                            <div class="mt-2">Dokumenti u ZIP-u:</div>
                            <ul class="mb-0 mt-1">
                                @foreach($stagedZip['files'] as $zipFile)
                                    <li>{{ $zipFile }}</li>
                                @endforeach
                            </ul>
                        @endif
                        @if(! empty($stagedZip['reopen']))
                            <div class="mt-2">Isti pripremljeni izlaz. Čuvanje pravi novu verziju ponude.</div>
                        @endif
                    </div>
                    <input type="hidden" name="varijanta_draft_id" value="{{ $stagedZip['draft_id'] }}">
                @endif
                <input type="file" name="files[]" multiple class="form-control form-control-sm">
                @if(! empty($stagedZip))
                    <small class="text-muted">ZIP je već priložen. Ovde možete dodati još fajlova.</small>
                @endif
            </div>

            <div class="row mb-3">
                <div class="col-md-8">
                    <label class="form-label small">Vrednost ponude</label>
                    <input type="text" name="vrednost" id="vrednost" class="form-control form-control-sm" placeholder="Npr: 1234567,89"
                           value="{{ old('vrednost', (! empty($stagedZip) && $stagedZip['total'] !== null) ? number_format((float) $stagedZip['total'], 2, ',', '.') : '') }}">
                    <small class="text-muted">Koristite zarez za decimale (npr. 1234,56)</small>
                </div>
                <div class="col-md-4">
                    <label class="form-label small">Valuta</label>
                    <select name="valuta" class="form-control form-control-sm">
                        <option value="RSD" selected>RSD</option>
                        <option value="EUR">EUR</option>
                    </select>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label small">Početak rada na izradi ponude</label>
                <input type="date" name="pocetak_radova" class="form-control form-control-sm">
            </div>

            <div class="mb-3">
                <label class="form-label small">Datum predavanja</label>
                <input type="date" name="datum_predavanja" class="form-control form-control-sm">
            </div>

            <div class="mb-3">
                <label class="form-label small">Zapisnik sastanka</label>
                <input type="file" name="zapisnik_sastanka" class="form-control form-control-sm">
            </div>

            <div class="border rounded p-2 mb-3">
                <div class="small fw-semibold mb-2">Mejl uz ponudu</div>
                <div class="mb-2">
                    <label class="form-label small" for="mail_za">Primaoc</label>
                    <input type="email" name="mail_za" id="mail_za" class="form-control form-control-sm" value="{{ old('mail_za', $stagedZip['mail_za'] ?? '') }}" placeholder="ime@firma.rs">
                </div>
                <div class="mb-2">
                    <label class="form-label small" for="mail_naslov">Naslov</label>
                    <input type="text" name="mail_naslov" id="mail_naslov" class="form-control form-control-sm" maxlength="200" value="{{ old('mail_naslov', $stagedZip['mail_naslov'] ?? (! empty($stagedZip) ? 'Izlazna ponuda — '.$tender->name : '')) }}">
                </div>
                <div class="mb-0">
                    <label class="form-label small" for="mail_poruka">Poruka</label>
                    <textarea name="mail_poruka" id="mail_poruka" class="form-control form-control-sm" rows="3" maxlength="5000">{{ old('mail_poruka') }}</textarea>
                </div>
            </div>

            <div class="d-flex flex-column gap-2">
                <button type="submit" name="akcija" value="sacuvaj" class="btn btn-sm btn-warning w-100">Sačuvaj ponudu</button>
                <button type="submit" name="akcija" value="sacuvaj_i_posalji" class="btn btn-sm btn-success w-100">Sačuvaj i pošalji mejl</button>
            </div>
        </form>
    </div>

    <!-- Tabela ponuda -->
    <div class="col-12">
        <table class="table table-sm table-hover align-middle">
            <thead class="table-light">
                <tr>
                    <th>Verzija</th>
                    <th>Vrednost</th>
                    <th>Početak radova</th>
                    <th>Datum predavanja</th>
                    <th>Zapisnik</th>
                    <th>Fajlovi ponude</th>
                    <th>Mejl</th>
                    <th>Odobrena</th>
                    <th>Akcije</th>
                </tr>
            </thead>
            <tbody>
                @forelse($tender->ponuda as $p)
                <tr>
                    <td>{{ $p->verzija_br }}</td>
                    <td>{{ number_format($p->vrednost, 2, ',', '.') }} {{ $p->valuta ?? 'RSD' }}</td>
                    <td>{{ $p->pocetak_radova ? \Carbon\Carbon::parse($p->pocetak_radova)->format('d.m.Y') : '-' }}</td>
                    <td>{{ $p->datum_predavanja ? \Carbon\Carbon::parse($p->datum_predavanja)->format('d.m.Y') : '-' }}</td>

                    <!-- Zapisnik -->
                    <td>
                        @if($p->zapisnik_sastanka_google_id)
                        <a href="https://drive.google.com/file/d/{{ $p->zapisnik_sastanka_google_id }}/view"
                           target="_blank" class="btn btn-sm btn-outline-secondary">Otvori</a>
                        @else
                        -
                        @endif
                    </td>

                    <!-- Fajlovi ponude -->
                    <td>
                        @if($p->documents && $p->documents->count())
                            <ul class="list-unstyled mb-0">
                                @foreach($p->documents as $doc)
                                    <li>
                                        <a href="{{ $doc->link }}" target="_blank" class="small text-decoration-none">
                                            📄 {{ $doc->name }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            -
                        @endif
                    </td>
                    <td class="small">
                        @php
                            $mail = $mailByPonuda[$p->id] ?? null;
                            $prepared = $preparedByPonuda[$p->id] ?? null;
                        @endphp
                        @if(filled($p->mail_za))
                            <div>Poslato: <strong>{{ $p->mail_za }}</strong></div>
                            @if($p->mail_poslat_at)
                                <div class="text-muted">{{ $p->mail_poslat_at->format('d.m.Y H:i') }}</div>
                            @endif
                            @if(($mail['state'] ?? null) === 'reply' && ! empty($mail['reply']))
                                <div class="mt-1">Odgovor: {{ $mail['reply']['from'] ?? '' }}</div>
                                @if(! empty($mail['reply']['date']))
                                    <div class="text-muted">{{ $mail['reply']['date'] }}</div>
                                @endif
                                @if(! empty($mail['reply']['body']))
                                    <div class="mt-1" style="white-space: pre-wrap;">{{ \Illuminate\Support\Str::limit($mail['reply']['body'], 280) }}</div>
                                @endif
                                @if(! empty($mail['reply']['gmail_url']))
                                    <a href="{{ $mail['reply']['gmail_url'] }}" target="_blank" rel="noopener" class="small">Otvori u Gmailu</a>
                                @endif
                            @elseif(($mail['state'] ?? null) === 'unavailable')
                                <div class="text-muted mt-1">Odgovor nije učitan. Gmail pošiljaoca nije dostupan.</div>
                            @else
                                <div class="text-muted mt-1">Nema odgovora.</div>
                            @endif
                        @else
                            <span class="text-muted">Nije poslato</span>
                        @endif
                    </td>
                    <td>
                        @if($p->prihvacena === 'da')
                            <span class="badge bg-success">Odobreno</span>
                        @else
                            <button class="btn btn-sm btn-outline-success approve-btn"
                                    data-id="{{ $p->id }}">
                                Odobri
                            </button>
                        @endif
                    </td>
                    <td>
                        <button class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#editPonudaModal{{ $p->id }}">
                            <i class="bi bi-pencil"></i> Izmeni
                        </button>
                        @if($prepared)
                            <a href="{{ route('tender-ponuda', ['tenderId' => $tender->id, 'varijanta' => $prepared['draft_id'], 'ponovo' => 1, 'iz' => $p->id]) }}"
                               class="btn btn-sm btn-outline-success ms-1">
                                Ponovo sa ovim izlazom
                            </a>
                        @endif

                        @if(auth()->user() && auth()->user()->hasRole('admin'))
                        <form action="{{ route('ponude.delete', $p->id) }}" method="POST" class="d-inline ms-1" onsubmit="return confirm('Da li ste sigurni da želite obrisati ovu ponudu?');">
                            @csrf
                            <button class="btn btn-sm btn-danger" type="submit"><i class="bi bi-trash"></i> Obriši</button>
                        </form>
                        @endif
                    </td>
                </tr>

                <!-- Modal za izmenu ponude -->
                <div class="modal fade" id="editPonudaModal{{ $p->id }}" tabindex="-1">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">Izmeni ponudu - Verzija {{ $p->verzija_br }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <form action="{{ route('tender-ponuda.update', $p->id) }}" method="POST">
                                @csrf
                                @method('PUT')
                                <div class="modal-body">
                                    <div class="row mb-3">
                                        <div class="col-md-8">
                                            <label class="form-label small">Vrednost ponude</label>
                                            <input type="text" name="vrednost" class="form-control form-control-sm vrednost-input" 
                                                   value="{{ number_format($p->vrednost, 2, ',', '.') }}">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label small">Valuta</label>
                                            <select name="valuta" class="form-control form-control-sm">
                                                <option value="RSD" {{ ($p->valuta ?? 'RSD') === 'RSD' ? 'selected' : '' }}>RSD</option>
                                                <option value="EUR" {{ ($p->valuta ?? 'RSD') === 'EUR' ? 'selected' : '' }}>EUR</option>
                                            </select>
                                        </div>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label small">Početak rada na izradi ponude</label>
                                        <input type="date" name="pocetak_radova" class="form-control form-control-sm" 
                                               value="{{ $p->pocetak_radova }}">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label small">Datum predavanja</label>
                                        <input type="date" name="datum_predavanja" class="form-control form-control-sm" 
                                               value="{{ $p->datum_predavanja }}">
                                    </div>
                                    <div class="mb-3 form-check">
                                        <input type="hidden" name="prihvacena" value="ne">
                                        <input type="checkbox" name="prihvacena" value="da" class="form-check-input" id="prihvacena{{ $p->id }}" {{ $p->prihvacena === 'da' ? 'checked' : '' }}>
                                        <label class="form-check-label small" for="prihvacena{{ $p->id }}">Označi kao odobrena ponuda</label>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Otkaži</button>
                                    <button type="submit" class="btn btn-primary">Sačuvaj izmene</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                @empty
                <tr>
                    <td colspan="9" class="text-center text-muted py-3">
                        Nema unetih ponuda za ovaj tender.
                    </td>
                </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</div>
<script>
$(document).ready(function() {
    // Konverzija zareza u tačku pre slanja forme (za novu ponudu)
    $('form').on('submit', function(e) {
        const form = $(this);
        form.find('input[name="vrednost"], .vrednost-input').each(function() {
            const input = $(this);
            if (input.val()) {
                // Ukloni sve tačke (hiljade separator) i zameni zarez sa tačkom
                const vrednost = input.val()
                    .replace(/\./g, '')  // Ukloni sve tačke
                    .replace(',', '.');  // Zameni zarez sa tačkom
                input.val(vrednost);
            }
        });
    });

    $('.approve-btn').click(function() {
        const btn = $(this);
        const ponudaId = btn.data('id');

        $.ajax({
            url: "{{ route('tender-ponuda.update-status') }}",
            method: "POST",
            data: {
                _token: "{{ csrf_token() }}",
                ponuda_id: ponudaId,
                tender_id: "{{ $tender->id }}",
                status: 'da'
            },
            success: function(response) {
                if(response.success) {
                    btn.replaceWith('<span class="badge bg-success">Odobreno</span>');
                } else {
                    alert(response.message);
                }
            },
            error: function(xhr) {
                alert('Greška pri ažuriranju statusa.');
            }
        });
    });
});
</script>

@endsection
