@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">

    <h3 class="mb-3">
        Situacije – projekat: <strong>{{ $project->name }}</strong>
    </h3>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif

    {{-- Forma --}}
    <form method="POST"
          action="{{ route('situacija.ulazna.store', $project) }}"
          enctype="multipart/form-data"
          class="card card-body mb-4">
        @csrf

        <div class="row">
            <div class="col-md-3">
                <input name="naziv" class="form-control mb-2" placeholder="Naziv" required>
                <input name="bar" class="form-control mb-2" placeholder="BAR">
            </div>

            <div class="col-md-3">
                <textarea name="opis" class="form-control mb-2" placeholder="Opis"></textarea>
            </div>

            <div class="col-md-3">
                <select name="grupa_radova_id" class="form-control mb-2">
                    <option value="">Grupa radova</option>
                    @foreach($planUgovaranja as $p)
                        @if($p->grupaRadova)
                            <option value="{{ $p->grupaRadova->id }}">
                                {{ $p->grupaRadova->naziv }}
                            </option>
                        @endif
                    @endforeach
                </select>

                <select name="vrsta_radova_id" class="form-control mb-2">
                    <option value="">Vrsta radova</option>
                    @foreach($planUgovaranja as $p)
                        @if($p->vrstaRadova)
                            <option value="{{ $p->vrstaRadova->id }}">
                                {{ $p->vrstaRadova->naziv }}
                            </option>
                        @endif
                    @endforeach
                </select>

                <select name="pozicija_radova_id" class="form-control mb-2">
                    <option value="">Pozicija</option>
                    @foreach($planUgovaranja as $p)
                        @if($p->pozicijaRadova)
                            <option value="{{ $p->pozicijaRadova->id }}">
                                {{ $p->pozicijaRadova->opis }}
                            </option>
                        @endif
                    @endforeach
                </select>
            </div>

            <div class="col-md-3">
                <input type="file" name="file" class="form-control mb-2">
                <button class="btn btn-warning w-100">Dodaj situaciju</button>
            </div>
        </div>
    </form>

    {{-- Lista --}}
    <table class="table table-bordered">
        <thead>
            <tr>
                <th>Naziv</th>
                <th>BAR</th>
                <th>Grupa</th>
                <th>Vrsta</th>
                <th>Pozicija</th>
                <th>Dokument</th>
            </tr>
        </thead>
        <tbody>
        @foreach($situacije as $s)
            <tr>
                <td>{{ $s->naziv }}</td>
                <td>{{ $s->bar }}</td>
                <td>{{ $s->grupaRadova->naziv ?? '-' }}</td>
                <td>{{ $s->vrstaRadova->naziv ?? '-' }}</td>
                <td>{{ $s->pozicijaRadova->opis ?? '-' }}</td>
                <td>
                    @if($s->file_path)
                        <a href="{{ asset('storage/'.$s->file_path) }}" target="_blank">
                            dokument
                        </a>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>

</div>
@endsection
