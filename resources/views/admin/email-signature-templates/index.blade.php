@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container py-3">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h3 class="mb-0">Šabloni potpisa za mejlove</h3>
        <div class="d-flex gap-2">
            <a href="{{ route('dashboard') }}" class="btn btn-sm btn-outline-secondary">
                <i class="bi bi-arrow-left"></i> Nazad
            </a>
            <a href="{{ route('admin.email-signatures.create') }}" class="btn btn-sm btn-success">
                <i class="bi bi-plus-circle"></i> Novi šablon
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success">{{ session('success') }}</div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger">{{ session('error') }}</div>
    @endif

    <div class="alert alert-info small">
        Aktivni šablon se automatski dodaje na kraj svakog mejla iz aplikacije
        (Komunikacija na projektu, slanje upita za ponudu). U jednom trenutku može biti aktivan samo jedan šablon.
    </div>

    @if($templates->isEmpty())
        <div class="alert alert-warning">Još uvek nema šablona. Klikni na <strong>Novi šablon</strong> da dodaš prvi.</div>
    @else
        <div class="row g-3">
            @foreach($templates as $t)
                @php
                    $headerUrl = $t->headerImageUrl();
                    $footerUrl = $t->footerImageUrl();
                @endphp
                <div class="col-12 col-lg-6">
                    <div class="card h-100 {{ $t->is_active ? 'border-success' : '' }}">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <div>
                                <strong>{{ $t->name }}</strong>
                                @if($t->is_active)
                                    <span class="badge bg-success ms-2">AKTIVAN</span>
                                @endif
                            </div>
                            <div class="d-flex gap-1">
                                @if(!$t->is_active)
                                    <form method="POST" action="{{ route('admin.email-signatures.activate', $t) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-sm btn-outline-success" title="Postavi kao aktivan">
                                            <i class="bi bi-check2-square"></i> Aktiviraj
                                        </button>
                                    </form>
                                @endif
                                <a href="{{ route('admin.email-signatures.edit', $t) }}" class="btn btn-sm btn-outline-dark" title="Izmeni">
                                    <i class="bi bi-pencil"></i>
                                </a>
                                <form method="POST" action="{{ route('admin.email-signatures.destroy', $t) }}" onsubmit="return confirm('Obrisati šablon? Ova akcija se ne može opozvati.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-sm btn-outline-danger" title="Obriši">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </form>
                            </div>
                        </div>
                        <div class="card-body">
                            @if($headerUrl)
                                <div class="mb-2 text-center">
                                    <img src="{{ $headerUrl }}" alt="header" style="max-width:100%;max-height:120px;object-fit:contain;border:1px solid #eee;padding:4px;">
                                </div>
                            @endif
                            @if($t->body_html)
                                <div class="mb-2 small text-muted" style="max-height:120px;overflow:auto;">
                                    {!! $t->body_html !!}
                                </div>
                            @endif
                            @if($t->learn_more_url)
                                <div class="mb-2 small">
                                    <strong>{{ $t->learn_more_text ?: 'Learn more' }}:</strong>
                                    <a href="{{ $t->learn_more_url }}" target="_blank" rel="noopener noreferrer">{{ $t->learn_more_url }}</a>
                                </div>
                            @endif
                            @if($footerUrl)
                                <div class="text-center">
                                    <img src="{{ $footerUrl }}" alt="footer" style="max-width:100%;max-height:120px;object-fit:contain;border:1px solid #eee;padding:4px;">
                                </div>
                            @endif
                        </div>
                        <div class="card-footer small text-muted d-flex justify-content-between flex-wrap gap-1">
                            <span>
                                @if($t->creator) Kreirao: {{ $t->creator->name }} @endif
                                @if($t->created_at) ({{ $t->created_at->format('d.m.Y H:i') }}) @endif
                            </span>
                            <span>
                                @if($t->editor && $t->editor->id !== optional($t->creator)->id) Izmenio: {{ $t->editor->name }} @endif
                                @if($t->updated_at) ({{ $t->updated_at->format('d.m.Y H:i') }}) @endif
                            </span>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        @if($templates->where('is_active', true)->count() > 0)
            <form method="POST" action="{{ route('admin.email-signatures.deactivateAll') }}" class="mt-3">
                @csrf
                <button type="submit" class="btn btn-sm btn-outline-secondary"
                    onclick="return confirm('Isključiti aktivni šablon? Mejlovi neće više sadržati globalni footer.');">
                    Isključi aktivni šablon
                </button>
            </form>
        @endif
    @endif
</div>
@endsection
