@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-5" style="background-color:whitesmoke; padding:20px; border-radius:10px;">
    <div class="d-flex justify-content-between align-items-center mb-4 flex-wrap gap-2">
        <div>
            <h2 class="fw-bold text-blue mb-1">Obaveštenja drugih</h2>
            <p class="text-muted mb-0">Poslata drugim korisnicima, i kad si i ti među primaocima. Otvaranje ovde ne menja tuđe pročitano.</p>
        </div>
        <a href="{{ route('notifications.index') }}" class="btn btn-outline-dark btn-sm">Moja obaveštenja</a>
    </div>

    @if($notifications->count() > 0)
    <div class="list-group shadow-sm rounded-3">
        @foreach($notifications as $notification)
        @php
            $notifBg = $notification->level === 'danger'
                ? 'notif-item-danger'
                : ($notification->level === 'info' ? 'notif-item-info' : 'bg-white');
        @endphp
        <div class="list-group-item {{ $notifBg }}">
            <div class="d-flex justify-content-between align-items-start gap-3">
                <div class="flex-grow-1">
                    <h6 class="mb-2 fw-semibold {{ $notification->level === 'danger' ? 'text-danger' : 'text-dark' }}">
                        {{ $notification->title }}
                    </h6>
                    @if($notification->message !== '')
                    <p class="mb-2 text-muted">{{ $notification->message }}</p>
                    @endif
                    @if(count($notification->izmene) > 0)
                    <ul class="small text-secondary mb-2 ps-3">
                        @foreach(array_slice($notification->izmene, 0, 8) as $izmena)
                        <li>
                            {{ $izmena['opis'] ?? '' }}
                            @if(!empty($izmena['izmena']))
                            — {{ $izmena['izmena'] }}
                            @endif
                        </li>
                        @endforeach
                    </ul>
                    @if(count($notification->izmene) > 8)
                    <small class="text-muted d-block mb-2">i još {{ count($notification->izmene) - 8 }} stavki</small>
                    @endif
                    @endif
                    <div class="small text-secondary">
                        {{ $notification->sent_at->format('d.m.Y H:i') }}
                        · {{ $notification->sent_at->diffForHumans() }}
                    </div>
                    <div class="mt-2">
                        <span class="small text-muted">Primaoci:</span>
                        @foreach($notification->recipients as $name)
                        <span class="badge bg-light text-dark border">{{ $name }}</span>
                        @endforeach
                        @if($notification->unread_count > 0)
                        <span class="small text-muted ms-1">Nepročitano kod {{ $notification->unread_count }} od {{ $notification->recipient_count }}</span>
                        @endif
                    </div>
                </div>
                @if(!empty($notification->url))
                <a href="{{ $notification->url }}" class="btn btn-outline-primary btn-sm">Otvori</a>
                @endif
            </div>
        </div>
        @endforeach
    </div>
    {!! $notifications->links('pagination.custom') !!}
    @else
    <div class="alert alert-info text-center shadow-sm rounded-3 mb-0">
        Nema obaveštenja poslatih drugim korisnicima.
    </div>
    @endif
</div>
@endsection
