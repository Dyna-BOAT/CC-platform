@extends('layouts.app')
@include('layouts.navigation')

@section('content')
<div class="container mt-5" style="background-color:whitesmoke; padding:20px; border-radius:10px;">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div class="d-flex align-items-center gap-3">
            <h2 class="fw-bold text-blue mb-0">📬 Obaveštenja {{ $notifications->count() ?? '' }} </h2>
            <a href="{{ route('uputstvo.obavestenja') }}" class="btn btn-outline-primary btn-sm" title="Uputstvo za obaveštenja">
                <i class="bi bi-question-circle"></i> Uputstvo
            </a>
            @if(Auth::user()?->hasAnyRole(['admin', 'superadmin']))
            <a href="{{ route('admin.notifications.overview') }}" class="btn btn-outline-dark btn-sm">Obaveštenja drugih</a>
            @endif
        </div>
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
        @php
            $notifType = $notification->data['type'] ?? '';
            $notifLevel = $notification->data['level']
                ?? ($notifType === 'dinamika_realizacija_kasnjenje' ? 'danger' : ($notifType === 'dinamika_pomerene_stavke' ? 'info' : null));
            $notifBg = $notifLevel === 'danger'
                ? 'notif-item-danger'
                : ($notifLevel === 'info'
                    ? 'notif-item-info'
                    : ($notification->read_at ? 'bg-light' : 'bg-white'));
        @endphp
        <div class="list-group-item {{ $notifBg }}">
            <div class="d-flex justify-content-between align-items-start">
                <a href="{{ $notification->data['url'] ?? ($notification->data['href'] ?? route('notifications.show', $notification->id)) }}" class="text-decoration-none text-dark flex-grow-1">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <h6 class="mb-0 fw-semibold {{ $notifLevel === 'danger' ? 'text-danger' : 'text-dark' }}">
                            {{ $notification->data['title'] ?? (!empty($notification->data['list']) ? 'Podsetnik ' . $notification->data['list'] : 'Nova notifikacija') }}
                        </h6>
                        @if(array_key_exists('iz_importa', $notification->data))
                            @if(!empty($notification->data['iz_importa']))
                            <span class="badge bg-primary" title="Verzija kreirana iz Excel importa">
                                <i class="bi bi-file-earmark-excel"></i> Import fajla
                                @if($notification->data['import_file_name'] ?? false)
                                <br><small>{{ $notification->data['import_file_name'] }}</small>
                                @endif
                            </span>
                            @else
                            <span class="badge bg-secondary" title="Verzija kreirana ručnim izmenama">
                                <i class="bi bi-pencil-square"></i> Ručne izmene
                            </span>
                            @endif
                        @endif
                    </div>
                    <p class="mb-2 text-muted">
                        {{ $notification->data['message'] ?? ($notification->data['opis'] ?? '') }}
                    </p>
                    @if(!empty($notification->data['action_label']))
                    <span class="btn btn-sm btn-outline-primary mb-2">
                        {{ $notification->data['action_label'] }}
                    </span>
                    @endif
                    
                    @if(!empty($notification->data['izmene']) && count($notification->data['izmene']) > 0)
                    <div class="mt-2 p-3 rounded {{ $notifLevel === 'danger' ? 'bg-danger bg-opacity-10' : ($notifLevel === 'info' ? 'bg-white bg-opacity-50' : 'bg-light') }}">
                        <small class="{{ $notifLevel === 'danger' ? 'text-danger' : 'text-primary' }} d-block mb-2"><strong>📋 Izmene ({{ $notification->data['izmene_count'] ?? count($notification->data['izmene']) }}):</strong></small>
                        @if(count($notification->data['izmene']) > 1)
                        <div class="table-responsive">
                            <table class="table table-sm table-bordered table-hover small mb-0 bg-white">
                                <thead class="{{ $notifLevel === 'danger' ? 'table-danger' : 'table-primary' }}">
                                    <tr>
                                        <th style="width: 5%;">Tip</th>
                                        <th style="width: 35%;">Stavka</th>
                                        <th>Detalji izmene</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach(array_slice($notification->data['izmene'], 0, 10) as $izmena)
                                    <tr>
                                        <td class="text-center">
                                            @if(($izmena['tip'] ?? '') == 'nova')
                                            <span class="badge bg-success" title="Nova stavka">N</span>
                                            @elseif(($izmena['tip'] ?? '') !== '')
                                            <span class="badge bg-warning text-dark" title="Izmenjena stavka">I</span>
                                            @endif
                                        </td>
                                        <td class="fw-semibold">{{ $izmena['opis'] ?? '' }}</td>
                                        <td class="text-secondary">{{ $izmena['izmena'] ?? '' }}</td>
                                    </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        @if(count($notification->data['izmene']) > 10)
                        <small class="text-muted fst-italic d-block mt-2 text-center">... i još {{ count($notification->data['izmene']) - 10 }} izmena</small>
                        @endif
                        @else
                        <div class="alert alert-white border small mb-0 p-2">
                            @if(($notification->data['izmene'][0]['tip'] ?? '') == 'nova')
                            <span class="badge bg-success me-2">Nova</span>
                            @elseif(($notification->data['izmene'][0]['tip'] ?? '') !== '')
                            <span class="badge bg-warning text-dark me-2">Izmenjena</span>
                            @endif
                            <strong>{{ $notification->data['izmene'][0]['opis'] ?? '' }}</strong><br>
                            <span class="text-secondary small mt-1 d-block">{{ $notification->data['izmene'][0]['izmena'] ?? '' }}</span>
                        </div>
                        @endif
                    </div>
                    @endif
                    
                    <small class="text-secondary mt-2 d-block">
                        📅 {{ $notification->created_at->diffForHumans() }}
                        @if($notification->data['potvrdio_user_name'] ?? false)
                        • 👤 {{ $notification->data['potvrdio_user_name'] }}
                        @endif
                    </small>
                </a>

                <div class="d-flex flex-column align-items-center gap-2 ms-3">
                    @if(!$notification->read_at)
                    <span class="badge bg-danger rounded-pill mb-2">Novo</span>
                    <form method="POST" action="{{ route('notifications.markAsRead', $notification->id) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-warning btn-sm" title="Označi kao pročitano">
                            <i class="bi bi-check2-circle"></i> Pročitano
                        </button>
                    </form>
                    @else
                    <form method="POST" action="{{ route('notifications.markAsUnread', $notification->id) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-dark btn-sm" title="Označi kao nepročitano">
                            <i class="bi bi-envelope"></i> Nepročitano
                        </button>
                    </form>
                    @endif
                </div>
            </div>
        </div>
        @endforeach

    </div>

    {!! $notifications->links('pagination.custom') !!}


    @else
    <div class="alert alert-info text-center shadow-sm rounded-3">
        Nema obaveštenja.
    </div>
    @endif
</div>
@endsection