@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-5" style="background-color:whitesmoke; padding:20px; border-radius:10px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2 class="fw-bold text-blue">📬 Obaveštenja {{ $notifications->count() ?? '' }} </h2>
        <form method="POST" action="{{ route('notifications.markAllRead') }}">
            @csrf
            <button type="submit" class="btn btn-white btn-outline-dark btn-sm">
                Označi sve kao pročitano
            </button>
        </form>
    </div>

    @if($notifications->count() > 0)
    <div class="list-group shadow-sm rounded-3">
        @foreach($notifications as $notification)
        <div class="list-group-item {{ $notification->read_at ? 'bg-light' : 'bg-white' }}"
            style="cursor:pointer;">
            <div class="d-flex justify-content-between align-items-start">
                <a href="{{ $notification->data['url'] ?? route('notifications.show', $notification->id) }}" class="text-decoration-none text-dark flex-grow-1">
                    <h6 class="mb-1 text-dark fw-semibold">
                        {{ $notification->data['title'] ?? 'Nova notifikacija' }}
                    </h6>
                    <p class="mb-2 text-muted">
                        {{ $notification->data['message'] ?? '' }}
                    </p>
                    
                    @if(!empty($notification->data['izmene']) && count($notification->data['izmene']) > 0)
                    <div class="mt-2 p-2 bg-light rounded">
                        <small class="text-info d-block mb-2"><strong>📋 Izmene ({{ $notification->data['izmene_count'] ?? count($notification->data['izmene']) }}):</strong></small>
                        <ul class="mb-0 ps-3 small">
                            @foreach(array_slice($notification->data['izmene'], 0, 5) as $izmena)
                            <li class="mb-1">
                                <strong class="text-dark">{{ $izmena['opis'] ?? '' }}</strong>
                                @if($izmena['tip'] == 'nova')
                                <span class="badge bg-success ms-1">Nova</span>
                                @else
                                <span class="badge bg-info ms-1">Izmenjena</span>
                                @endif
                                <br>
                                <span class="text-secondary small">{{ $izmena['izmena'] ?? '' }}</span>
                            </li>
                            @endforeach
                            @if(count($notification->data['izmene']) > 5)
                            <li class="text-muted fst-italic">... i još {{ count($notification->data['izmene']) - 5 }} izmena</li>
                            @endif
                        </ul>
                    </div>
                    @endif
                    
                    <small class="text-secondary mt-2 d-block">
                        📅 {{ $notification->created_at->diffForHumans() }}
                        @if($notification->data['potvrdio_user_name'] ?? false)
                        • 👤 {{ $notification->data['potvrdio_user_name'] }}
                        @endif
                    </small>
                </a>

                <div class="d-flex align-items-center gap-2 ms-3">
                    @if(!$notification->read_at)
                    <span class="badge bg-danger rounded-pill">Novo</span>
                    @else
                    <form method="POST" action="{{ route('notifications.markAsUnread', $notification->id) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-danger btn-sm">
                            Označi kao nepročitano
                        </button>
                    </form>
                    @endif
                </div>
            </div>
        </div>
        @endforeach

    </div>

    {{ $notifications->links('pagination.custom') }}


    @else
    <div class="alert alert-info text-center shadow-sm rounded-3">
        Nema obaveštenja.
    </div>
    @endif
</div>
@endsection