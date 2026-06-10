@extends('layouts.app')
@include('layouts.navigation')
@section('content')
<div class="container-lg">
    <h3 class="mb-3">Pretraga naloga</h3>

    <form method="GET" action="{{ route('nabavke.nalozi') }}" class="row g-2 mb-3">
        <div class="col-md-4">
            <input type="search" name="q" value="{{ old('q', $q ?? '') }}" class="form-control" placeholder="Pretraga po nalogu, dokumentu, partneru...">
        </div>
        <div class="col-md-2">
            <input type="date" name="from" value="{{ $from ?? '' }}" class="form-control" placeholder="Od">
        </div>
        <div class="col-md-2">
            <input type="date" name="to" value="{{ $to ?? '' }}" class="form-control" placeholder="Do">
        </div>
        <div class="col-md-2">
            <button class="btn btn-primary">Traži</button>
            <a href="{{ route('nabavke.nalozi') }}" class="btn btn-secondary ms-1">Očisti pretragu</a>
        </div>
    </form>

    <div class="table-responsive">
        <table class="table table-striped table-sm">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Nalog</th>
                    <th>Projekat</th>
                    <th>Datum naloga</th>
                    <th>Dokument</th>
                    <th>Opis</th>
                    <th>Naziv konta</th>
                    <th>Status</th>
                    <th>Kreirao</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @forelse($results as $row)
                <tr>
                    <td>{{ $loop->iteration + (($results->currentPage()-1) * $results->perPage()) }}</td>
                    <td>{{ $row->nalog }}</td>
                    <td>{{ $row->project?->name ?? $row->project?->naziv ?? $row->projekat ?? '-' }}</td>
                    <td>{{ optional($row->datum_naloga)->format('d.m.Y') }}</td>
                    <td>
                        <div>{{ $row->dokument }}</div>

                        @if(($row->racuni?->count() ?? 0) > 0)
                            <div class="mt-2 small text-muted">
                                Računi: {{ $row->racuni->count() }}
                            </div>
                        @endif

                        @if(($row->otpremnice?->count() ?? 0) > 0)
                            <div class="mt-2 small">
                                <div class="fw-semibold">Otpremnice</div>
                                <ul class="mb-0 ps-3">
                                    @foreach($row->otpremnice as $otp)
                                        <li>
                                            <span class="text-muted">{{ $otp->broj_otpremnice ?? '—' }}</span>
                                            @if($otp->datum_otpremnice) — {{ optional($otp->datum_otpremnice)->format('d.m.Y') }} @endif
                                            @if(!empty($otp->dobavljac)) — {{ $otp->dobavljac }} @endif
                                            @if(!empty($otp->google_file_id))
                                                — <a href="https://drive.google.com/file/d/{{ $otp->google_file_id }}/view" target="_blank">{{ $otp->filename ?? 'fajl' }}</a>
                                            @elseif(!empty($otp->filename))
                                                — {{ $otp->filename }}
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </td>
                    <td style="min-width: 320px;">
                        @php
                            $itemsRel = $row->items ?? collect();

                            $opisRaw = $row->opis ?? '';
                            $stavkeJson = null;
                            if ((!$itemsRel || $itemsRel->isEmpty()) && is_string($opisRaw) && $opisRaw !== '') {
                                $decoded = json_decode($opisRaw, true);
                                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                                    $stavkeJson = isset($decoded['items']) && is_array($decoded['items']) ? $decoded['items'] : $decoded;
                                    if (!is_array($stavkeJson)) $stavkeJson = null;
                                }
                            }
                        @endphp

                        @if($itemsRel && $itemsRel->count())
                            <div class="small">
                                @foreach($itemsRel->take(4) as $it)
                                    @php
                                        $line = trim((string)($it->naziv ?? ''));
                                        $qtyPart = trim(((string)($it->kolicina ?? '')) . (($it->jedinica ?? '') !== '' ? ' ' . $it->jedinica : ''));
                                        $nap = trim((string)($it->napomena ?? ''));
                                        $napO = trim((string)($it->napomena_obrade ?? ''));
                                    @endphp
                                    @if($line !== '')
                                        <div class="d-flex align-items-start gap-2 mb-2">
                                            <form method="POST" action="{{ route('nabavke.nalog-item.update', $it->id) }}" class="d-inline">
                                                @csrf
                                                @method('PATCH')
                                                <input type="hidden" name="obradjena" value="0">
                                                <input type="checkbox"
                                                    class="form-check-input nalog-item-obradjena"
                                                    name="obradjena"
                                                    value="1"
                                                    {{ $it->obradjena ? 'checked' : '' }}
                                                    title="Obrađena">
                                            </form>
                                            <div>
                                                <div>
                                                    <span class="fw-semibold">{{ $line }}</span>
                                                    @if($qtyPart !== '')
                                                        <span class="text-muted">— {{ $qtyPart }}</span>
                                                    @endif
                                                </div>
                                                @if($nap !== '')
                                                    <div class="text-muted">{{ \Illuminate\Support\Str::limit($nap, 60) }}</div>
                                                @endif
                                                @if($napO !== '')
                                                    <div class="text-success">Napomena: {{ \Illuminate\Support\Str::limit($napO, 60) }}</div>
                                                @endif
                                                <button type="button"
                                                    class="btn btn-xs btn-outline-secondary mt-1 nalog-item-note-btn"
                                                    data-item-id="{{ $it->id }}"
                                                    data-note="{{ e($napO) }}">
                                                    Napomena
                                                </button>
                                            </div>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                            @if($itemsRel->count() > 4)
                                <div class="small text-muted mt-1">+ još {{ $itemsRel->count() - 4 }} stavki…</div>
                            @endif
                        @elseif(is_array($stavkeJson) && count($stavkeJson))
                            <div class="small">
                                @foreach(array_slice($stavkeJson, 0, 4) as $it)
                                    @php
                                        $naziv = is_array($it) ? ($it['naziv'] ?? $it['name'] ?? '') : '';
                                        $jm = is_array($it) ? ($it['jedinica'] ?? $it['jm'] ?? '') : '';
                                        $kol = is_array($it) ? ($it['kolicina'] ?? $it['qty'] ?? '') : '';
                                        $nap = is_array($it) ? ($it['napomena'] ?? $it['note'] ?? '') : '';
                                        $line = trim($naziv);
                                        $qtyPart = trim(($kol !== '' ? $kol : '') . ($jm !== '' ? ' ' . $jm : ''));
                                    @endphp
                                    @if($line !== '')
                                        <div class="mb-2">
                                            <div>
                                                <span class="fw-semibold">{{ $line }}</span>
                                                @if($qtyPart !== '')
                                                    <span class="text-muted">— {{ $qtyPart }}</span>
                                                @endif
                                            </div>
                                            @if(is_string($nap) && trim($nap) !== '')
                                                <div class="text-muted">{{ \Illuminate\Support\Str::limit(trim($nap), 60) }}</div>
                                            @endif
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                            @if(count($stavkeJson) > 4)
                                <div class="small text-muted mt-1">+ još {{ count($stavkeJson) - 4 }} stavki…</div>
                            @endif
                        @else
                            {{ \Illuminate\Support\Str::limit($opisRaw, 120) }}
                        @endif
                    </td>
                    <td>{{ $row->naziv_konta }}</td>
                    <td>{{ $row->status }}</td>
                    <td>{{ $row->creator?->name ?? '-' }}</td>
                    <td class="d-flex gap-2">
                        @if($row->signed_google_file_id)
                            <a class="btn btn-sm btn-warning btn-outline-dark"
                               href="https://drive.google.com/file/d/{{ $row->signed_google_file_id }}/view"
                               target="_blank">
                                Potpisani nalog
                            </a>
                        @endif
                        <button class="btn btn-sm btn-warning btn-outline-dark" data-bs-toggle="modal" data-bs-target="#signedNalogModal{{ $row->id }}">Dodaj dokument</button>
                        <button class="btn btn-sm btn-warning btn-outline-dark" data-bs-toggle="modal" data-bs-target="#racunModal{{ $row->id }}">Dodaj račun</button>
                        <button class="btn btn-sm btn-warning btn-outline-dark" data-bs-toggle="modal" data-bs-target="#otpremnicaModal{{ $row->id }}">Otpremnica</button>
                        <button class="btn btn-sm btn-warning btn-outline-dark" data-bs-toggle="modal" data-bs-target="#statusModal{{ $row->id }}">Promeni status</button>
                        @if($row->created_by === auth()->id() || auth()->user()->hasAnyRole(['superadmin', 'admin']))
                        <form method="POST" action="{{ route('nabavke.nalog.destroy', $row->id) }}" onsubmit="return confirm('Obrisati nalog {{ $row->nalog }}?')" class="d-inline">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger">Obriši</button>
                        </form>
                        @endif
                    </td>
                </tr>
                @push('modals')
                <!-- Potpisani nalog modal -->
                <div class="modal fade" id="signedNalogModal{{ $row->id }}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">Upload potpisanog naloga {{ $row->nalog }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <form method="POST" action="{{ route('nabavke.nalog.signed.store', $row->id) }}" enctype="multipart/form-data">
                                @csrf
                                <div class="modal-body">
                                    <div class="mb-2">
                                        <label class="form-label">Fajl (PDF/JPG/PNG)</label>
                                        <input type="file" name="fajl" class="form-control" required>
                                        @if($row->signed_uploaded_at)
                                            <div class="form-text">Poslednji upload: {{ optional($row->signed_uploaded_at)->format('d.m.Y H:i') }}</div>
                                        @endif
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                    <button type="submit" class="btn btn-primary">Upload</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                <!-- Racun modal -->
                <div class="modal fade" id="racunModal{{ $row->id }}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-xl">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">Dodaj račun za nalog {{ $row->nalog }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <form method="POST" action="{{ route('nabavke.nalog.racun.store', $row->id) }}">
                                @csrf
                                <div class="modal-body">
                                    <div class="mb-2">
                                        <label class="form-label">Broj računa</label>
                                        <input type="text" name="broj_racuna" class="form-control" required>
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Datum računa</label>
                                        <input type="date" name="datum_racuna" class="form-control">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Iznos</label>
                                        <input type="number" step="0.01" name="iznos" class="form-control">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Dobavljač</label>
                                        <input type="text" name="dobavljac" class="form-control">
                                    </div>
                                    <div class="mb-2">
                                        <label class="form-label">Status</label>
                                        <select name="status" class="form-select">
                                            <option value="U pripremi">U pripremi</option>
                                            <option value="Poruceno">Poručeno</option>
                                            <option value="U toku">U toku</option>
                                            <option value="Isporuceno">Isporučeno</option>
                                            <option value="Otkazano">Otkazano</option>
                                        </select>
                                    </div>

                                    @if(($row->racuni?->count() ?? 0) > 0)
                                        <hr class="my-3">
                                        <h6 class="mb-2">Postojeći računi</h6>
                                        <div class="table-responsive">
                                            <table class="table table-sm table-bordered mb-0">
                                                <thead>
                                                    <tr>
                                                        <th style="width: 180px;">Broj</th>
                                                        <th style="width: 120px;">Datum</th>
                                                        <th style="width: 140px;">Iznos</th>
                                                        <th>Dobavljač</th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    @foreach($row->racuni as $rac)
                                                        <tr>
                                                            <td>{{ $rac->broj_racuna ?? '-' }}</td>
                                                            <td>{{ $rac->datum_racuna ? optional($rac->datum_racuna)->format('d.m.Y') : '-' }}</td>
                                                            <td>
                                                                {{ $rac->iznos !== null ? number_format((float)$rac->iznos, 2, ',', '.') : '-' }}
                                                            </td>
                                                            <td>{{ $rac->dobavljac ?? '-' }}</td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    @endif
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                    <button type="submit" class="btn btn-primary">Sačuvaj račun</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Otpremnica modal -->
                <div class="modal fade" id="otpremnicaModal{{ $row->id }}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog modal-xl">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">Otpremnica za nalog {{ $row->nalog }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                @if($row->otpremnice->count())
                                <h6 class="mb-2">Postojeće otpremnice</h6>
                                <table class="table table-sm table-bordered mb-3">
                                    <thead>
                                        <tr>
                                            <th>Br. otpremnice</th>
                                            <th>Datum</th>
                                            <th>Dobavljač</th>
                                            <th>Fajl</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    @foreach($row->otpremnice as $otp)
                                        <tr>
                                            <td>{{ $otp->broj_otpremnice ?? '-' }}</td>
                                            <td>{{ optional($otp->datum_otpremnice)->format('d.m.Y') ?? '-' }}</td>
                                            <td>{{ $otp->dobavljac ?? '-' }}</td>
                                            <td>
                                                @if($otp->google_file_id)
                                                    <a href="https://drive.google.com/file/d/{{ $otp->google_file_id }}/view" target="_blank">{{ $otp->filename }}</a>
                                                @else
                                                    {{ $otp->filename ?? '-' }}
                                                @endif
                                            </td>
                                            <td>
                                                <div class="d-flex gap-1">
                                                    <form method="POST" action="{{ route('nabavke.otpremnica.replace', $otp->id) }}" enctype="multipart/form-data" class="d-inline">
                                                        @csrf
                                                        <div class="input-group input-group-sm">
                                                            <input type="file" name="fajl" class="form-control form-control-sm" required>
                                                            <button type="submit" class="btn btn-sm btn-outline-secondary">Zameni</button>
                                                        </div>
                                                    </form>
                                                    <form method="POST" action="{{ route('nabavke.otpremnica.destroy', $otp->id) }}" onsubmit="return confirm('Obrisati otpremnicu?')" class="d-inline">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-sm btn-outline-danger">X</button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                                @endif

                                <h6>Dodaj novu otpremnicu</h6>
                                <form method="POST" action="{{ route('nabavke.nalog.otpremnica.store', $row->id) }}" enctype="multipart/form-data">
                                    @csrf
                                    <div class="row g-2">
                                        <div class="col-md-4">
                                            <label class="form-label">Br. otpremnice</label>
                                            <input type="text" name="broj_otpremnice" class="form-control">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Datum</label>
                                            <input type="date" name="datum_otpremnice" class="form-control">
                                        </div>
                                        <div class="col-md-4">
                                            <label class="form-label">Dobavljač</label>
                                            <input type="text" name="dobavljac" class="form-control">
                                        </div>
                                    </div>
                                    <div class="row g-2 mt-1">
                                        <div class="col-md-6">
                                            <label class="form-label">Napomena</label>
                                            <input type="text" name="napomena" class="form-control">
                                        </div>
                                        <div class="col-md-6">
                                            <label class="form-label">Fajl (obavezno)</label>
                                            <input type="file" name="fajl" class="form-control" required>
                                        </div>
                                    </div>
                                    <div class="mt-3 text-end">
                                        <button type="submit" class="btn btn-primary">Sačuvaj otpremnicu</button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Status modal -->
                <div class="modal fade" id="statusModal{{ $row->id }}" tabindex="-1" aria-hidden="true">
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <div class="modal-header">
                                <h5 class="modal-title">Promeni status za nalog {{ $row->nalog }}</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <form method="POST" action="{{ route('nabavke.nalog.status.update', $row->id) }}">
                                @csrf
                                @method('PATCH')
                                <div class="modal-body">
                                    <div class="mb-2">
                                        <label class="form-label">Status</label>
                                        <select name="status" class="form-select">
                                            <option value="U pripremi" {{ $row->status == 'U pripremi' ? 'selected' : '' }}>U pripremi</option>
                                            <option value="Poruceno" {{ $row->status == 'Poruceno' ? 'selected' : '' }}>Poručeno</option>
                                            <option value="U toku" {{ $row->status == 'U toku' ? 'selected' : '' }}>U toku</option>
                                            <option value="Isporuceno" {{ $row->status == 'Isporuceno' ? 'selected' : '' }}>Isporučeno</option>
                                            <option value="Otkazano" {{ $row->status == 'Otkazano' ? 'selected' : '' }}>Otkažano</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                                    <button type="submit" class="btn btn-primary">Sačuvaj status</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                @endpush
                @empty
                <tr><td colspan="9">Nema rezultata.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @stack('modals')

    <!-- Modal: Napomena stavke -->
    <div class="modal fade" id="nalogItemNoteModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" action="" class="modal-content" id="nalogItemNoteForm">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title">Napomena stavke</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <textarea class="form-control" rows="4" name="napomena_obrade" id="nalogItemNoteTextarea" placeholder="Unesi napomenu..."></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Zatvori</button>
                    <button type="submit" class="btn btn-primary">Sačuvaj</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // auto-submit when checkbox toggled
            document.querySelectorAll('.nalog-item-obradjena').forEach(function(cb) {
                cb.addEventListener('change', function() {
                    const form = this.closest('form');
                    if (form) form.submit();
                });
            });

            const modalEl = document.getElementById('nalogItemNoteModal');
            const formEl = document.getElementById('nalogItemNoteForm');
            const textarea = document.getElementById('nalogItemNoteTextarea');

            document.querySelectorAll('.nalog-item-note-btn').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    const itemId = this.getAttribute('data-item-id');
                    const note = this.getAttribute('data-note') || '';
                    formEl.action = `{{ url('nabavke/nalog-item') }}/${itemId}/note`;
                    textarea.value = note;
                    const modal = new bootstrap.Modal(modalEl);
                    modal.show();
                });
            });
        });
    </script>

    <div class="d-flex justify-content-center">
        {{ $results->links() }}
    </div>
</div>
@endsection
