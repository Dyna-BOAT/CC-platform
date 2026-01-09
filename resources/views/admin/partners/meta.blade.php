@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container">
    <h5>Administracija: Meta opcije za Poslovne Partnere</h5>

    @if(session('status'))
        <div class="alert alert-success">{{ session('status') }}</div>
    @endif

    <div class="card mb-3">
        <div class="card-body">
            <form method="POST" action="{{ route('admin.partners.meta.store') }}">
                @csrf
                <div class="row g-2">
                    <div class="col-md-3">
                        <label class="form-label">Lista</label>
                        <select name="type" class="form-control" required>
                            <option value="">Izaberi</option>
                            <option value="kadrovski">Kadrovski potencijal</option>
                            <option value="inostranstvo">Inostranstvo</option>
                            <option value="fleksibilnost">Fleksibilnost u plaćanju</option>
                            <option value="subcategory">Potkategorije partnera</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Naziv</label>
                        <input type="text" class="form-control" name="naziv" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Opis (opciono)</label>
                        <input type="text" class="form-control" name="opis">
                    </div>
                    <div class="col-md-1 d-flex align-items-end">
                        <button class="btn btn-outline-dark w-100" type="submit">Dodaj</button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <div class="row">
        <div class="col-md-3">
            <h6>Kadrovski potencijal</h6>
            <ul class="list-group">
                @forelse($kadrovski as $item)
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span>{{ $item->naziv }}</span>
                        <form method="POST" action="{{ route('admin.partners.meta.destroy') }}">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="type" value="kadrovski">
                            <input type="hidden" name="id" value="{{ $item->id }}">
                            <button class="btn btn-sm btn-outline-danger" type="submit">Obriši</button>
                        </form>
                    </li>
                @empty
                    <li class="list-group-item">Nema unosa.</li>
                @endforelse
            </ul>
        </div>
        <div class="col-md-3">
            <h6>Inostranstvo</h6>
            <ul class="list-group">
                @forelse($inostranstvo as $item)
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span>{{ $item->naziv }}</span>
                        <form method="POST" action="{{ route('admin.partners.meta.destroy') }}">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="type" value="inostranstvo">
                            <input type="hidden" name="id" value="{{ $item->id }}">
                            <button class="btn btn-sm btn-outline-danger" type="submit">Obriši</button>
                        </form>
                    </li>
                @empty
                    <li class="list-group-item">Nema unosa.</li>
                @endforelse
            </ul>
        </div>
        <div class="col-md-3">
            <h6>Fleksibilnost u plaćanju</h6>
            <ul class="list-group">
                @forelse($fleksibilnost as $item)
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span>{{ $item->naziv }}</span>
                        <form method="POST" action="{{ route('admin.partners.meta.destroy') }}">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="type" value="fleksibilnost">
                            <input type="hidden" name="id" value="{{ $item->id }}">
                            <button class="btn btn-sm btn-outline-danger" type="submit">Obriši</button>
                        </form>
                    </li>
                @empty
                    <li class="list-group-item">Nema unosa.</li>
                @endforelse
            </ul>
        </div>
        <div class="col-md-3">
            <h6>Potkategorije</h6>
            <ul class="list-group">
                @forelse($subcategories as $item)
                    <li class="list-group-item d-flex justify-content-between align-items-center">
                        <span>{{ $item->naziv }}</span>
                        <form method="POST" action="{{ route('admin.partners.meta.destroy') }}">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="type" value="subcategory">
                            <input type="hidden" name="id" value="{{ $item->id }}">
                            <button class="btn btn-sm btn-outline-danger" type="submit">Obriši</button>
                        </form>
                    </li>
                @empty
                    <li class="list-group-item">Nema unosa.</li>
                @endforelse
            </ul>
        </div>
    </div>
</div>
@endsection
