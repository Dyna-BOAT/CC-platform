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
            <div class="d-flex justify-content-between align-items-center">
                <a href="{{ route('notifications.show', $notification->id) }}" class="text-decoration-none text-dark w-100">
                    <h6 class="mb-1 text-dark fw-semibold">
                        {{ $notification->data['project'] ?? 'Nepoznati projekat' }}
                    </h6>
                    <p class="mb-1 text-muted">
                        {{ $notification->data['opis'] ?? 'Nova notifikacija' }}
                    </p>
                    <small class="text-secondary">
                        📅 {{ $notification->created_at->diffForHumans() }}
                    </small>
                </a>

                <div class="d-flex align-items-center gap-2">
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