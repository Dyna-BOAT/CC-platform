@extends('layouts.app')
@include('layouts.navigation')
@section('content')

<div class="container">
    <div class="row">
        <h4 class="mb-4">
        Lista i unos izlaznih situacija – projekat {{ $project->name }}
    </h4>

    {{-- ================== FILTER ================== --}}
    <div class="card mb-4">
    <div class="card-body">
        <h6 class="mb-3">Filter situacija</h6>
        <form method="GET">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label mb-1"><small>Broj projekta</small></label>
                    <input type="text" name="broj_projekta" value="{{ request('broj_projekta') }}" class="form-control" placeholder="Broj projekta">
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Od datuma</small></label>
                    <input type="date" name="datum_od" value="{{ request('datum_od') }}" class="form-control">
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Do datuma</small></label>
                    <input type="date" name="datum_do" value="{{ request('datum_do') }}" class="form-control">
                </div>

                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary btn-sm w-100" style="margin-top: 24px;">Filtriraj</button>
                </div>
                <div class="col-md-3">
                <a href="{{ route('lista-situacija-izlazna', $project) }}" class="btn btn-outline-secondary btn-sm w-100" style="margin-top: 24px;">Reset</a>
                </div>
            </div>
        </form>
    </div>
    </div>

    {{-- ================== NOVA SITUACIJA ================== --}}
    <div class="card mb-4">
    <div class="card-body">
        <h5 class="mb-3">Nova izlazna situacija</h5>

        <form method="POST" action="{{ route('situacija-izlazna.store', $project) }}" enctype="multipart/form-data">
            @csrf
            <div class="row g-3">

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Naziv situacije</small></label>
                    <input type="text" name="naziv" class="form-control" placeholder="Naziv situacije" required>
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>BAR</small></label>
                    <input type="text" name="bar" class="form-control" placeholder="BAR / broj">
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Broj projekta</small></label>
                    <input type="text" name="broj_projekta" value="{{ $project->zavodni_broj }}" class="form-control" readonly>
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Datum situacije</small></label>
                    <input type="date" name="datum" class="form-control">
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Datum izdavanja</small></label>
                    <input type="date" name="datum_izdavanja" class="form-control">
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Datum naplate</small></label>
                    <input type="date" name="datum_naplate" class="form-control">
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>Valuta plaćanja</small></label>
                    <select name="valuta" class="form-control">
                        <option value="RSD">RSD</option>
                        <option value="EUR">EUR</option>
                        <option value="USD">USD</option>
                    </select>
                </div>

                <div class="col-md-2">
                    <label class="form-label mb-1"><small>% izvedenih radova</small></label>
                    <input type="number" step="0.01" name="procenat_izvedenih_radova" class="form-control" placeholder="0.00" min="0" max="100">
                </div>

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Investitor (sa ugovora)</small></label>
                    <input type="text" class="form-control" value="{{ $investitor ? $investitor->naziv : 'Nije određen investitor' }}" readonly style="background-color: #e9ecef;">
                    @if(!$investitor)
                        <small class="text-danger">Projekat nema povezan ugovor investitora</small>
                    @endif
                </div>

                <!-- <div class="col-md-4">
                    <label class="form-label mb-1"><small>Grupa radova</small></label>
                    <select name="grupa_radova_id" class="form-control">
                        <option value="">Grupa radova</option>
                        @foreach($grupe as $g)
                        <option value="{{ $g->id }}">{{ $g->naziv }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Vrsta radova</small></label>
                    <select name="vrsta_radova_id" class="form-control">
                        <option value="">Vrsta radova</option>
                        @foreach($vrste as $v)
                        <option value="{{ $v->id }}">{{ $v->naziv }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Pozicija radova</small></label>
                    <select name="pozicija_radova_id" class="form-control">
                        <option value="">Pozicija radova</option>
                        @foreach($pozicije as $p)
                        <option value="{{ $p->id }}">{{ $p->naziv }}</option>
                        @endforeach
                    </select>
                </div> -->

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Poveži stavke dinamike (višestruko)</small></label>
                    <select name="dinamika_items[]" class="form-control" multiple size="6">
                        @foreach($dinamikaItems as $d)
                        <option value="{{ $d->id }}">{{ $d->sifra }}-{{ $d->opis_radova }}</option>
                        @endforeach
                    </select>
                    <small class="text-muted">Odaberite jednu ili više stavki iz poslednje dinamike izvođenja.</small>
                </div>

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Napomena/Opis</small></label>
                    <textarea name="opis" rows="2" class="form-control" placeholder="Napomena"></textarea>
                </div>

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Datoteka</small></label>
                    <input type="file" name="file" class="form-control">
                </div>

                <div class="col-md-4">
                    <label class="form-label mb-1"><small>Vrednost (RSD)</small></label>
                    <input type="number" step="0.01" name="vrednost" class="form-control" placeholder="0.00">
                </div>

                <div class="col-md-12 text-end">
                    <button class="btn btn-success">Sačuvaj situaciju</button>
                </div>
            </div>
        </form>
    </div>
    </div>

    {{-- ================== LISTA SITUACIJA ================== --}}
    <h5 class="mb-3">Postojeće izlazne situacije</h5>
    <table class="table table-sm table-bordered">
        <thead class="table-light">
            <tr>
                <th>Datum</th>
                <th>Naziv</th>
                <th>Broj projekta</th>
                <th>Investitor</th>
                <th>% Radova</th>
                <th>Datum naplate</th>
                <th>Valuta</th>
                <th>Vrednost</th>
                <th>Kategorija</th>
                <th>Dokument</th>
                <th>Akcije</th>
            </tr>
        </thead>
        <tbody>
            @forelse($situacije as $s)
            <tr>
                <td>{{ $s->datum?->format('d.m.Y') ?? 'N/A' }}</td>
                <td>{{ $s->naziv }}</td>
                <td>{{ $p->broj_projekta ?? '-' }}</td>
                <td>{{ $s->investitor?->naziv ?? 'N/A' }}</td>
                <td>{{ $s->procenat_izvedenih_radova ? $s->procenat_izvedenih_radova . '%' : 'N/A' }}</td>
                <td>{{ $s->datum_naplate?->format('d.m.Y') ?? 'N/A' }}</td>
                <td>{{ $s->valuta ?? 'RSD' }}</td>
                <td>{{ $s->vrednost ? number_format($s->vrednost, 2, ',', '.') : 'N/A' }}</td>
                <td>
                    {{ $s->grupaRadova?->naziv ?? '' }}
                    / {{ $s->vrstaRadova?->naziv ?? '' }}
                    / {{ $s->pozicijaRadova?->opis ?? '' }}
                </td>
                <td>
                    @if($s->file_path)
                    <a href="{{ Storage::url($s->file_path) }}" target="_blank" class="btn btn-sm btn-outline-primary">
                        Preuzmi
                    </a>
                    @else
                    <span class="text-muted">-</span>
                    @endif
                </td>
                <td>
                    <button type="button" class="btn btn-sm btn-primary generate-invoice-btn"
                        data-id="{{ $s->id }}"
                        data-naziv="{{ htmlspecialchars($s->naziv, ENT_QUOTES) }}"
                        data-bar="{{ $s->bar ?? '' }}"
                        data-broj="{{ $s->broj_projekta ?? $project->zavodni_broj ?? '' }}"
                        data-projectname="{{ htmlspecialchars($project->name, ENT_QUOTES) }}"
                        data-vrednost="{{ $s->vrednost ?? 0 }}"
                    >
                        Generiši fakturu
                    </button>
                </td>
            </tr>
            @empty
            <tr>
                <td colspan="10" class="text-center text-muted">Nema situacija</td>
            </tr>
            @endforelse
        </tbody>
    </table>
    </div>
</div>

@endsection
